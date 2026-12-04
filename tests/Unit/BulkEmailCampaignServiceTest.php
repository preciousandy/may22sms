<?php

namespace Tests\Unit;

use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\EmailDeliveryEvent;
use App\Models\EmailSetting;
use App\Models\EmailSuppression;
use App\Models\User;
use App\Services\BulkEmailCampaignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BulkEmailCampaignServiceTest extends TestCase
{
    use RefreshDatabase;

    protected BulkEmailCampaignService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(BulkEmailCampaignService::class);
        config()->set('services.resend.key', 're_test_key_123');
        config()->set('mail.from.address', 'info@may22sim.com');
        config()->set('mail.from.name', 'May22SMS');
        $this->service->ensureDefaultsSeeded();
    }

    public function test_daily_batch_limit_enforces_quota_and_preserves_remaining_recipients(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            User::factory()->create([
                'name' => "User {$i}",
                'email' => "user{$i}@example.com",
            ]);
        }

        // Configure daily limit of 2 emails
        $this->service->saveSettings([
            'daily_limit' => 2,
            'monthly_limit' => 3000,
            'max_batch_size' => 10,
            'sending_interval_ms' => 200,
            'sending_start_hour' => 0,
            'sending_end_hour' => 23,
            'auto_sending_enabled' => true,
            'pause_all_campaigns' => false,
        ]);

        $campaign = $this->service->createCampaign([
            'name' => 'May22SMS Big Update',
            'subject' => 'Hello {{name}}!',
            'body_html' => '<p>Hello {{name}}, welcome to MAY22SMS.</p>',
            'audience_type' => 'all_eligible',
            'is_marketing' => true,
        ]);

        $this->assertSame(5, $campaign->total_recipients);
        $this->assertSame(5, $campaign->pending_count);

        $counter = 0;
        Http::fake([
            'https://api.resend.com/emails' => function () use (&$counter) {
                $counter++;
                return Http::response(['id' => "re_msg_{$counter}"], 200);
            },
        ]);

        // First run today -> should send strictly 2 and leave 3 pending
        $res1 = $this->service->processNextBatch();
        $this->assertSame(2, $res1['sent']);
        $this->assertFalse($res1['quota_exhausted']);

        $campaign->refresh();
        $this->assertSame(2, $campaign->sent_count);
        $this->assertSame(3, $campaign->pending_count);
        $this->assertSame('sending', $campaign->status);

        // Second run same day -> daily limit reached, sends 0
        $res2 = $this->service->processNextBatch();
        $this->assertSame(0, $res2['sent']);
        $this->assertTrue($res2['quota_exhausted']);

        // Simulate next day by backdating sent_at of the first 2 recipients
        EmailCampaignRecipient::whereNotNull('sent_at')->update(['sent_at' => now()->subDay()]);

        // Day 2 -> sends next 2, leaves 1 pending
        $res3 = $this->service->processNextBatch();
        $this->assertSame(2, $res3['sent']);
        $campaign->refresh();
        $this->assertSame(4, $campaign->sent_count);
        $this->assertSame(1, $campaign->pending_count);

        // Day 3 -> sends final 1 and marks campaign completed
        EmailCampaignRecipient::whereNotNull('sent_at')->update(['sent_at' => now()->subDay()]);
        $res4 = $this->service->processNextBatch();
        $this->assertSame(1, $res4['sent']);
        $campaign->refresh();
        $this->assertSame(5, $campaign->sent_count);
        $this->assertSame(0, $campaign->pending_count);
        $this->assertSame('completed', $campaign->status);
    }

    public function test_provider_daily_quota_429_pauses_sending_and_never_marks_sent(): void
    {
        User::factory()->create(['name' => 'Quota User', 'email' => 'quota@example.com']);

        $campaign = $this->service->createCampaign([
            'name' => 'Quota Exhaustion Test',
            'subject' => 'Promo',
            'body_html' => '<p>Promo content</p>',
            'audience_type' => 'all_eligible',
        ]);

        Http::fake([
            'https://api.resend.com/emails' => Http::response([
                'statusCode' => 429,
                'message' => 'You have reached your daily email sending quota.',
            ], 429),
        ]);

        $res = $this->service->processNextBatch();
        $this->assertTrue($res['quota_exhausted']);
        $this->assertSame(0, $res['sent']);

        $recipient = EmailCampaignRecipient::where('email', 'quota@example.com')->first();
        $this->assertSame('pending', $recipient->status);
        $this->assertNull($recipient->sent_at);

        $campaign->refresh();
        $this->assertSame('quota_paused', $campaign->status);
        $this->assertNotEmpty(EmailSetting::getVal('quota_paused_until'));
    }

    public function test_webhooks_update_delivery_status_deduplicate_events_and_suppress_bounces(): void
    {
        User::factory()->create(['name' => 'Delivered User', 'email' => 'delivered@example.com']);
        User::factory()->create(['name' => 'Bounced User', 'email' => 'bounced@example.com']);

        $campaign = $this->service->createCampaign([
            'name' => 'Webhook Tracking Test',
            'subject' => 'Hello',
            'body_html' => '<p>Hi</p>',
            'audience_type' => 'all_eligible',
        ]);

        $ids = ['re_deliv_1', 're_bounce_2'];
        $idx = 0;
        Http::fake([
            'https://api.resend.com/emails' => function () use ($ids, &$idx) {
                return Http::response(['id' => $ids[$idx++]], 200);
            },
        ]);

        $this->service->processNextBatch();

        // Delivered webhook
        $delivPayload = [
            'type' => 'email.delivered',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'email_id' => 're_deliv_1',
                'to' => ['delivered@example.com'],
            ],
        ];
        $r1 = $this->service->handleResendWebhook($delivPayload, 'svix_evt_001');
        $this->assertSame('processed', $r1['status']);

        // Duplicate webhook event with same svix ID is ignored
        $rDup = $this->service->handleResendWebhook($delivPayload, 'svix_evt_001');
        $this->assertSame('duplicate', $rDup['status']);
        $this->assertSame(1, EmailDeliveryEvent::where('resend_event_id', 'svix_evt_001')->count());

        // Bounced webhook auto-suppresses email
        $bouncePayload = [
            'type' => 'email.bounced',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'email_id' => 're_bounce_2',
                'to' => ['bounced@example.com'],
                'bounce' => ['message' => 'Mailbox does not exist'],
            ],
        ];
        $this->service->handleResendWebhook($bouncePayload, 'svix_evt_002');

        $campaign->refresh();
        $this->assertSame(1, $campaign->delivered_count);
        $this->assertSame(1, $campaign->bounced_count);
        $this->assertTrue(EmailSuppression::where('email', 'bounced@example.com')->where('reason', 'bounced')->exists());

        // Creating a subsequent campaign automatically skips the bounced address
        $campaign2 = $this->service->createCampaign([
            'name' => 'Follow-up Campaign',
            'subject' => 'Follow-up',
            'body_html' => '<p>Hello again</p>',
            'audience_type' => 'all_eligible',
        ]);
        $this->assertSame(1, $campaign2->pending_count);
        $this->assertSame(1, $campaign2->skipped_count);
    }

    public function test_signed_unsubscribe_token_verifies_and_rejects_tampering(): void
    {
        $token = $this->service->generateUnsubscribeToken('TestUser@Example.com');
        $this->assertSame('testuser@example.com', $this->service->verifyUnsubscribeToken($token));
        $this->assertNull($this->service->verifyUnsubscribeToken($token . 'tampered'));
    }

    public function test_html_sanitizer_strips_unsafe_scripts_and_event_handlers(): void
    {
        $dirty = '<p onclick="alert(1)">Hello</p><script>steal()</script><a href="javascript:alert(2)">Click</a>';
        $clean = $this->service->sanitizeHtml($dirty);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('Hello', $clean);
    }

    public function test_admin_campaign_pages_render_without_errors(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'account_status' => 'active',
        ]);

        Http::fake([
            'https://api.resend.com/domains' => Http::response(['data' => [['name' => 'may22sim.com', 'status' => 'verified']]], 200),
        ]);

        $campaign = $this->service->createCampaign([
            'name' => 'Render Verification Campaign',
            'subject' => 'Hello {{name}}',
            'body_html' => '<p>Body text</p>',
            'audience_type' => 'all_eligible',
        ], $admin->id);

        $this->actingAs($admin)->get('/admin/mail/campaigns')->assertOk()->assertSee('Render Verification Campaign');
        $this->actingAs($admin)->get("/admin/mail/campaigns/{$campaign->id}")->assertOk()->assertSee('Render Verification Campaign');
        $this->actingAs($admin)->get("/admin/mail/campaigns/{$campaign->id}/stats")->assertOk()->assertJsonPath('status', 'sending');
    }
}

