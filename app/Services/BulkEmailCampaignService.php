<?php

namespace App\Services;

use App\Jobs\SendCampaignEmailJob;
use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\EmailDeliveryEvent;
use App\Models\EmailLog;
use App\Models\EmailQueueLog;
use App\Models\EmailSetting;
use App\Models\EmailSuppression;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BulkEmailCampaignService
{
    public const DEFAULT_SETTINGS = [
        'daily_limit' => '100',
        'monthly_limit' => '3000',
        'external_sent_today' => '0',
        'external_sent_date' => '',
        'max_batch_size' => '25',
        'sending_interval_ms' => '650',
        'sending_start_hour' => '0',
        'sending_end_hour' => '23',
        'auto_sending_enabled' => '1',
        'pause_all_campaigns' => '0',
        'quota_paused_until' => '',
        'resend_webhook_secret' => '',
    ];

    /**
     * Seed default settings & reusable branded MAY22SMS email templates.
     */
    public function ensureDefaultsSeeded(): void
    {
        if (Schema::hasTable('email_settings')) {
            foreach (self::DEFAULT_SETTINGS as $key => $val) {
                if (! EmailSetting::where('key', $key)->exists()) {
                    EmailSetting::create(['key' => $key, 'value' => $val]);
                }
            }
        }

        if (Schema::hasTable('email_templates') && EmailTemplate::count() === 0) {
            $templates = [
                [
                    'name' => 'MAY22SMS Official Announcement',
                    'slug' => 'may22sms-official-announcement',
                    'category' => 'announcement',
                    'badge_text' => '📢 Official Announcement',
                    'subject' => 'Important Update from MAY22SMS 🚀',
                    'body_html' => "<p>Hello <strong>{{name}}</strong>,</p>\n<p>We have an exciting update for you at <strong>MAY22SMS</strong>! We have upgraded our platform infrastructure for even faster SMS verifications, instant social boosting, and seamless utility bill payments.</p>\n<p>Log in to your dashboard today to explore the newest improvements and enjoy instant 24/7 automated service delivery.</p>\n<p>Warm regards,<br><strong>The MAY22SMS Team</strong></p>",
                    'cta_text' => 'Open My Dashboard →',
                    'cta_url' => 'https://may22sim.com/dashboard',
                ],
                [
                    'name' => 'Christmas Celebration Greeting',
                    'slug' => 'christmas-celebration-greeting',
                    'category' => 'seasonal',
                    'badge_text' => '🎄 Season’s Greetings',
                    'subject' => 'Merry Christmas from MAY22SMS! 🎄🎁',
                    'body_html' => "<p>Hello <strong>{{name}}</strong>,</p>\n<p>Wishing you and your loved ones a joyful Christmas filled with peace, happiness, and success! 🎄✨</p>\n<p>To celebrate with you, we have launched our <strong>Interactive Christmas Wonderland Hub</strong> featuring our 25-Day Advent Calendar, festive gift boxes, and holiday rewards waiting inside your dashboard.</p>\n<p>Happy Holidays,<br><strong>The MAY22SMS Team</strong></p>",
                    'cta_text' => 'Open Christmas Wonderland 🎄',
                    'cta_url' => 'https://may22sim.com/christmas-wonderland',
                ],
                [
                    'name' => 'Special Promotional Campaign',
                    'slug' => 'special-promotional-campaign',
                    'category' => 'promotion',
                    'badge_text' => '🔥 Limited-Time Promo',
                    'subject' => 'Special Discount & Bonus Offer Just for You, {{name}}! ⚡',
                    'body_html' => "<p>Hi <strong>{{name}}</strong>,</p>\n<p>For a limited time, enjoy unbeatable rates on USA &amp; Global SMS Verification numbers, high-retention Social Media Boosting, and Digital Account Logs on <strong>MAY22SMS</strong>.</p>\n<p>Fund your wallet seamlessly and place your orders in seconds — our automated servers are ready 24/7!</p>\n<p>Best regards,<br><strong>MAY22SMS Promotions</strong></p>",
                    'cta_text' => 'Claim Promo on Dashboard →',
                    'cta_url' => 'https://may22sim.com/sms-verify',
                ],
                [
                    'name' => 'New Service Launch Announcement',
                    'slug' => 'new-service-launch-announcement',
                    'category' => 'new_service',
                    'badge_text' => '✨ New Feature Live',
                    'subject' => 'New Services Now Live on MAY22SMS! 🎉',
                    'body_html' => "<p>Hello <strong>{{name}}</strong>,</p>\n<p>We are thrilled to announce that brand-new automated services are now live on your <strong>MAY22SMS</strong> account — including instant Airtime, Mobile Data Bundles, Electricity Bills, Save Small Small, and Crypto-to-Naira Off-Ramp!</p>\n<p>Everything you need in one fast, reliable digital hub.</p>\n<p>Cheers,<br><strong>MAY22SMS Product Team</strong></p>",
                    'cta_text' => 'Explore New Services →',
                    'cta_url' => 'https://may22sim.com/services',
                ],
                [
                    'name' => 'Important Account Update',
                    'slug' => 'important-account-update',
                    'category' => 'account_update',
                    'badge_text' => '🛡️ Account Notice',
                    'subject' => 'Important Update Regarding Your MAY22SMS Account',
                    'body_html' => "<p>Hello <strong>{{name}}</strong>,</p>\n<p>We are writing to share an important update regarding your <strong>MAY22SMS</strong> account ({{email}}). Please take a moment to review your security settings and keep your phone number and 2FA protection up to date.</p>\n<p>If you need any assistance, our support desk is available directly inside your dashboard.</p>\n<p>Stay secure,<br><strong>MAY22SMS Security Team</strong></p>",
                    'cta_text' => 'Review Account Settings →',
                    'cta_url' => 'https://may22sim.com/profile',
                ],
                [
                    'name' => 'Customer Appreciation Email',
                    'slug' => 'customer-appreciation-email',
                    'category' => 'appreciation',
                    'badge_text' => '💛 Thank You',
                    'subject' => 'Thank You for Being Part of MAY22SMS, {{name}}! 💛',
                    'body_html' => "<p>Dear <strong>{{name}}</strong>,</p>\n<p>Thank you for trusting <strong>MAY22SMS</strong> as your go-to platform for virtual SMS verifications, digital logs, social boosting, and utility bills.</p>\n<p>Your loyalty inspires us to keep delivering faster codes, better pricing, and dependable support every single day. We appreciate having you in our community!</p>\n<p>With gratitude,<br><strong>The Entire MAY22SMS Team</strong></p>",
                    'cta_text' => 'Visit MAY22SMS →',
                    'cta_url' => 'https://may22sim.com/dashboard',
                ],
            ];

            foreach ($templates as $tpl) {
                EmailTemplate::create(array_merge($tpl, ['is_system_default' => true]));
            }
        }
    }

    /**
     * Load all email limit & scheduler settings with defaults.
     */
    public function getSettings(): array
    {
        $out = self::DEFAULT_SETTINGS;
        if (Schema::hasTable('email_settings')) {
            $rows = EmailSetting::pluck('value', 'key')->toArray();
            foreach ($out as $k => $def) {
                if (isset($rows[$k]) && $rows[$k] !== null) {
                    $out[$k] = (string) $rows[$k];
                }
            }
        }

        // Auto-reset external_sent_today if date rolled over
        $today = now()->toDateString();
        if (($out['external_sent_date'] ?? '') !== $today) {
            $out['external_sent_today'] = '0';
        }

        return [
            'daily_limit' => max(1, (int) ($out['daily_limit'] ?: 100)),
            'monthly_limit' => max(1, (int) ($out['monthly_limit'] ?: 3000)),
            'external_sent_today' => max(0, (int) ($out['external_sent_today'] ?: 0)),
            'external_sent_date' => $today,
            'max_batch_size' => max(1, min(100, (int) ($out['max_batch_size'] ?: 25))),
            'sending_interval_ms' => max(200, min(5000, (int) ($out['sending_interval_ms'] ?: 650))),
            'sending_start_hour' => max(0, min(23, (int) ($out['sending_start_hour'] ?? 0))),
            'sending_end_hour' => max(0, min(23, (int) ($out['sending_end_hour'] ?? 23))),
            'auto_sending_enabled' => ((string) ($out['auto_sending_enabled'] ?? '1')) === '1',
            'pause_all_campaigns' => ((string) ($out['pause_all_campaigns'] ?? '0')) === '1',
            'quota_paused_until' => (string) ($out['quota_paused_until'] ?? ''),
            'resend_webhook_secret' => (string) ($out['resend_webhook_secret'] ?? ''),
        ];
    }

    /**
     * Save admin email limit & scheduler settings.
     */
    public function saveSettings(array $data): void
    {
        $today = now()->toDateString();
        $map = [
            'daily_limit' => (string) max(1, (int) ($data['daily_limit'] ?? 100)),
            'monthly_limit' => (string) max(1, (int) ($data['monthly_limit'] ?? 3000)),
            'external_sent_today' => (string) max(0, (int) ($data['external_sent_today'] ?? 0)),
            'external_sent_date' => $today,
            'max_batch_size' => (string) max(1, min(100, (int) ($data['max_batch_size'] ?? 25))),
            'sending_interval_ms' => (string) max(200, min(5000, (int) ($data['sending_interval_ms'] ?? 650))),
            'sending_start_hour' => (string) max(0, min(23, (int) ($data['sending_start_hour'] ?? 0))),
            'sending_end_hour' => (string) max(0, min(23, (int) ($data['sending_end_hour'] ?? 23))),
            'auto_sending_enabled' => ! empty($data['auto_sending_enabled']) ? '1' : '0',
            'pause_all_campaigns' => ! empty($data['pause_all_campaigns']) ? '1' : '0',
        ];

        if (array_key_exists('resend_webhook_secret', $data)) {
            $map['resend_webhook_secret'] = trim((string) $data['resend_webhook_secret']);
        }
        if (! empty($data['clear_quota_pause'])) {
            $map['quota_paused_until'] = '';
        }

        foreach ($map as $k => $v) {
            EmailSetting::setVal($k, $v);
        }
    }

    /**
     * Calculate exact daily & monthly Resend quota usage and remaining allowance.
     */
    public function getQuotaStatus(): array
    {
        $settings = $this->getSettings();
        $today = Carbon::today();
        $monthStart = Carbon::now()->startOfMonth();

        $campaignSentToday = Schema::hasTable('email_campaign_recipients')
            ? (int) EmailCampaignRecipient::whereNotNull('sent_at')
                ->where('sent_at', '>=', $today)
                ->whereIn('status', ['sent', 'delivered', 'bounced', 'complained'])
                ->count()
            : 0;

        $campaignSentMonth = Schema::hasTable('email_campaign_recipients')
            ? (int) EmailCampaignRecipient::whereNotNull('sent_at')
                ->where('sent_at', '>=', $monthStart)
                ->whereIn('status', ['sent', 'delivered', 'bounced', 'complained'])
                ->count()
            : 0;

        // Include single/admin mails logged in email_logs today so we never exceed provider daily cap
        $otherAdminSentToday = 0;
        $otherAdminSentMonth = 0;
        if (Schema::hasTable('email_logs')) {
            $logsToday = EmailLog::where('created_at', '>=', $today)->whereIn('status', ['sent', 'partial'])->get(['recipients']);
            foreach ($logsToday as $lt) {
                $otherAdminSentToday += is_array($lt->recipients) ? count($lt->recipients) : 1;
            }
            $logsMonth = EmailLog::where('created_at', '>=', $monthStart)->whereIn('status', ['sent', 'partial'])->get(['recipients']);
            foreach ($logsMonth as $lm) {
                $otherAdminSentMonth += is_array($lm->recipients) ? count($lm->recipients) : 1;
            }
        }

        $externalToday = $settings['external_sent_today'];
        $sentTodayTotal = $campaignSentToday + $otherAdminSentToday + $externalToday;
        $sentMonthTotal = $campaignSentMonth + $otherAdminSentMonth + $externalToday;

        $dailyLimit = $settings['daily_limit'];
        $monthlyLimit = $settings['monthly_limit'];

        $remainingDaily = max(0, $dailyLimit - $sentTodayTotal);
        $remainingMonthly = max(0, $monthlyLimit - $sentMonthTotal);
        $effectiveRemainingToday = min($remainingDaily, $remainingMonthly);

        // Respect provider-reported quota pause window if active
        $quotaPausedActive = false;
        $quotaPausedUntilStr = $settings['quota_paused_until'];
        if ($quotaPausedUntilStr !== '') {
            try {
                $until = Carbon::parse($quotaPausedUntilStr);
                if (now()->lt($until)) {
                    $quotaPausedActive = true;
                    $effectiveRemainingToday = 0;
                } else {
                    EmailSetting::setVal('quota_paused_until', '');
                    $quotaPausedUntilStr = '';
                }
            } catch (\Throwable $e) {
                // ignore malformed timestamp
            }
        }

        $currentHour = (int) now()->hour;
        $withinSendingHours = $settings['sending_start_hour'] <= $settings['sending_end_hour']
            ? ($currentHour >= $settings['sending_start_hour'] && $currentHour <= $settings['sending_end_hour'])
            : ($currentHour >= $settings['sending_start_hour'] || $currentHour <= $settings['sending_end_hour']);

        $totalPending = Schema::hasTable('email_campaign_recipients')
            ? (int) EmailCampaignRecipient::whereIn('status', ['pending', 'queued'])
                ->whereHas('campaign', fn ($q) => $q->whereIn('status', ['scheduled', 'sending', 'quota_paused', 'paused']))
                ->count()
            : 0;

        $totalFailed = Schema::hasTable('email_campaign_recipients')
            ? (int) EmailCampaignRecipient::whereIn('status', ['failed', 'bounced'])->count()
            : 0;

        $activeCampaigns = Schema::hasTable('email_campaigns')
            ? (int) EmailCampaign::whereIn('status', ['sending', 'scheduled', 'quota_paused'])->count()
            : 0;

        return [
            'daily_limit' => $dailyLimit,
            'monthly_limit' => $monthlyLimit,
            'campaign_sent_today' => $campaignSentToday,
            'other_sent_today' => $otherAdminSentToday,
            'external_sent_today' => $externalToday,
            'sent_today' => $sentTodayTotal,
            'sent_month' => $sentMonthTotal,
            'remaining_daily' => $remainingDaily,
            'remaining_monthly' => $remainingMonthly,
            'remaining_today' => $effectiveRemainingToday,
            'quota_paused_active' => $quotaPausedActive,
            'quota_paused_until' => $quotaPausedUntilStr,
            'within_sending_hours' => $withinSendingHours,
            'auto_sending_enabled' => $settings['auto_sending_enabled'],
            'pause_all_campaigns' => $settings['pause_all_campaigns'],
            'total_pending_emails' => $totalPending,
            'total_failed_emails' => $totalFailed,
            'active_campaigns_count' => $activeCampaigns,
        ];
    }

    /**
     * Check live Resend API connection & verified domains (cached 5 mins).
     */
    public function checkResendStatus(bool $fresh = false): array
    {
        $cacheKey = 'resend:connection_status:v1';
        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 300, function () {
            $apiKey = (string) (config('services.resend.key') ?: env('RESEND_API_KEY', ''));
            if ($apiKey === '') {
                return [
                    'connected' => false,
                    'status_label' => 'API Key Missing',
                    'verified_domains' => [],
                    'error' => 'RESEND_API_KEY is not set in .env',
                ];
            }

            try {
                $res = Http::withToken($apiKey)->acceptJson()->timeout(8)->get('https://api.resend.com/domains');
                if ($res->successful()) {
                    $domains = (array) ($res->json('data') ?? []);
                    $verified = [];
                    foreach ($domains as $d) {
                        if (($d['status'] ?? '') === 'verified') {
                            $verified[] = (string) ($d['name'] ?? '');
                        }
                    }

                    return [
                        'connected' => true,
                        'status_label' => ! empty($verified) ? 'Connected & Verified' : 'Connected (Domain Pending)',
                        'verified_domains' => $verified,
                        'from_address' => (string) config('mail.from.address'),
                        'error' => null,
                    ];
                }

                return [
                    'connected' => false,
                    'status_label' => 'Auth Error (HTTP ' . $res->status() . ')',
                    'verified_domains' => [],
                    'error' => (string) ($res->json('message') ?? $res->body()),
                ];
            } catch (\Throwable $e) {
                return [
                    'connected' => false,
                    'status_label' => 'Connection Error',
                    'verified_domains' => [],
                    'error' => $e->getMessage(),
                ];
            }
        });
    }

    /**
     * Sanitize HTML email template body to block unsafe scripts & inline event handlers.
     */
    public function sanitizeHtml(string $html): string
    {
        $clean = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html);
        $clean = preg_replace('/<iframe\b[^>]*>(.*?)<\/iframe>/is', '', (string) $clean);
        $clean = preg_replace('/<object\b[^>]*>(.*?)<\/object>/is', '', (string) $clean);
        $clean = preg_replace('/<embed\b[^>]*>/is', '', (string) $clean);
        $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', (string) $clean);
        $clean = preg_replace('/javascript\s*:/i', '', (string) $clean);

        return trim((string) $clean);
    }

    /**
     * Personalize subject/body with user placeholders ({{name}}, {{first_name}}, {{email}}, {{site_name}}).
     */
    public function personalizeText(string $text, ?string $name, string $email): string
    {
        $safeName = trim((string) $name) !== '' ? trim((string) $name) : 'Valued User';
        $firstName = explode(' ', $safeName)[0] ?: $safeName;
        $siteName = (string) config('app.name', 'May22SMS');
        $dashboardUrl = rtrim((string) config('app.url', 'https://may22sim.com'), '/') . '/dashboard';

        return strtr($text, [
            '{{name}}' => e($safeName),
            '{{ name }}' => e($safeName),
            '{{first_name}}' => e($firstName),
            '{{ first_name }}' => e($firstName),
            '{{email}}' => e($email),
            '{{ email }}' => e($email),
            '{{site_name}}' => e($siteName),
            '{{dashboard_url}}' => $dashboardUrl,
        ]);
    }

    /**
     * Generate a signed HMAC token for 1-click marketing email unsubscribe.
     */
    public function generateUnsubscribeToken(string $email): string
    {
        $normalized = strtolower(trim($email));
        $payload = base64_encode($normalized);
        $sig = hash_hmac('sha256', $normalized, (string) config('app.key'));

        return rtrim(strtr($payload, '+/', '-_'), '=') . '.' . $sig;
    }

    /**
     * Verify a signed unsubscribe token and return the normalized email or null.
     */
    public function verifyUnsubscribeToken(string $token): ?string
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }
        [$b64, $sig] = $parts;
        $padded = strtr($b64, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod > 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }
        $email = base64_decode($padded, true);
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $expected = hash_hmac('sha256', strtolower(trim($email)), (string) config('app.key'));
        if (! hash_equals($expected, $sig)) {
            return null;
        }

        return strtolower(trim($email));
    }

    /**
     * Render the final branded HTML email for a campaign & recipient.
     */
    public function renderCampaignHtml(EmailCampaign $campaign, ?string $recipientName, string $recipientEmail): string
    {
        $rawBody = $this->sanitizeHtml((string) $campaign->body_html);
        // If body has no HTML tags, preserve line breaks cleanly
        if ($rawBody === strip_tags($rawBody)) {
            $rawBody = nl2br(e($rawBody));
        }

        $renderedBodyHtml = $this->personalizeText($rawBody, $recipientName, $recipientEmail);
        $renderedSubject = strip_tags($this->personalizeText((string) $campaign->subject, $recipientName, $recipientEmail));

        $appUrl = rtrim((string) config('app.url', 'https://may22sim.com'), '/');
        if ($appUrl === '' || str_contains($appUrl, 'localhost') || str_contains($appUrl, '127.0.0.1')) {
            $appUrl = 'https://may22sim.com';
        }
        $unsubUrl = $campaign->is_marketing
            ? $appUrl . '/email/unsubscribe/' . $this->generateUnsubscribeToken($recipientEmail)
            : null;

        return view('emails.campaign', [
            'campaignSubject' => $renderedSubject,
            'renderedBodyHtml' => $renderedBodyHtml,
            'badgeText' => $campaign->badge_text,
            'ctaText' => $campaign->cta_text,
            'ctaUrl' => $campaign->cta_url,
            'isMarketing' => (bool) $campaign->is_marketing,
            'unsubscribeUrl' => $unsubUrl,
            'emailPublicUrl' => $appUrl,
            'emailLogoUrl' => $appUrl . '/logo/favicon-192.png',
            'siteName' => (string) config('app.name', 'May22SMS'),
        ])->render();
    }

    /**
     * Create a new Bulk Email Campaign and materialize eligible recipients (deduplicated & suppression-filtered).
     */
    public function createCampaign(array $data, ?int $adminId = null): EmailCampaign
    {
        return DB::transaction(function () use ($data, $adminId) {
            $audienceType = (string) ($data['audience_type'] ?? 'all_eligible');
            $selectedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['selected_user_ids'] ?? [])))));
            $isMarketing = array_key_exists('is_marketing', $data) ? (bool) $data['is_marketing'] : true;

            $scheduledAt = ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null;
            $initialStatus = ! empty($data['save_as_draft'])
                ? 'draft'
                : ($scheduledAt && $scheduledAt->isFuture() ? 'scheduled' : 'sending');

            $campaign = EmailCampaign::create([
                'uuid' => (string) Str::uuid(),
                'name' => trim((string) $data['name']),
                'subject' => trim((string) $data['subject']),
                'body_html' => $this->sanitizeHtml((string) $data['body_html']),
                'badge_text' => ! empty($data['badge_text']) ? trim((string) $data['badge_text']) : '📢 MAY22SMS Announcement',
                'cta_text' => ! empty($data['cta_text']) ? trim((string) $data['cta_text']) : 'Open Dashboard →',
                'cta_url' => ! empty($data['cta_url']) ? trim((string) $data['cta_url']) : 'https://may22sim.com/dashboard',
                'template_id' => ! empty($data['template_id']) ? (int) $data['template_id'] : null,
                'audience_type' => $audienceType,
                'selected_user_ids' => ! empty($selectedIds) ? $selectedIds : null,
                'is_marketing' => $isMarketing,
                'status' => $initialStatus,
                'scheduled_at' => $scheduledAt,
                'started_at' => $initialStatus === 'sending' ? now() : null,
                'daily_limit_override' => ! empty($data['daily_limit_override']) ? max(1, (int) $data['daily_limit_override']) : null,
                'created_by' => $adminId,
            ]);

            $this->populateCampaignRecipients($campaign, $data['extra_emails'] ?? []);

            $this->logQueueEvent($campaign->id, null, 0, 'campaign_created', "Campaign '{$campaign->name}' created with {$campaign->total_recipients} eligible recipient(s) ({$campaign->skipped_count} skipped).", [
                'audience_type' => $audienceType,
                'status' => $campaign->status,
            ]);

            return $campaign->fresh();
        });
    }

    /**
     * Populate email_campaign_recipients from eligible users, respecting suppressions & valid emails.
     */
    protected function populateCampaignRecipients(EmailCampaign $campaign, array $extraEmails = []): void
    {
        $suppressedSet = [];
        if (Schema::hasTable('email_suppressions')) {
            $suppressedRows = EmailSuppression::all(['email', 'reason']);
            foreach ($suppressedRows as $sr) {
                // Hard bounces & spam complaints are ALWAYS skipped; unsubscribes skipped for marketing campaigns
                if (in_array($sr->reason, ['bounced', 'complained'], true) || $campaign->is_marketing) {
                    $suppressedSet[strtolower(trim((string) $sr->email))] = (string) $sr->reason;
                }
            }
        }

        $query = User::query()->whereNotNull('email')->where('email', '!=', '');
        if ($campaign->audience_type === 'active') {
            $query->where('account_status', 'active');
        } elseif ($campaign->audience_type === 'verified') {
            $query->whereNotNull('email_verified_at');
        } elseif ($campaign->audience_type === 'selected_users') {
            $ids = (array) ($campaign->selected_user_ids ?? []);
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            } elseif (empty($extraEmails)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereRaw('1 = 0');
            }
        } else {
            // all_eligible: exclude explicitly blocked accounts
            $query->where(function ($q) {
                $q->whereNull('account_status')->orWhere('account_status', '!=', 'blocked');
            });
        }

        $seen = [];
        $rowsToInsert = [];
        $now = now();

        $query->select(['id', 'name', 'email'])->chunkById(500, function ($users) use ($campaign, $suppressedSet, &$seen, &$rowsToInsert, $now) {
            foreach ($users as $u) {
                $email = strtolower(trim((string) $u->email));
                if ($email === '' || isset($seen[$email])) {
                    continue;
                }
                $seen[$email] = true;

                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $rowsToInsert[] = [
                        'email_campaign_id' => $campaign->id,
                        'user_id' => $u->id,
                        'email' => Str::limit($email, 190, ''),
                        'name' => Str::limit((string) ($u->name ?? ''), 160, ''),
                        'status' => 'skipped',
                        'is_permanent_failure' => true,
                        'last_error' => 'Invalid email syntax',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    continue;
                }

                if (isset($suppressedSet[$email])) {
                    $rowsToInsert[] = [
                        'email_campaign_id' => $campaign->id,
                        'user_id' => $u->id,
                        'email' => $email,
                        'name' => Str::limit((string) ($u->name ?? ''), 160, ''),
                        'status' => 'skipped',
                        'is_permanent_failure' => true,
                        'last_error' => 'Suppressed (' . $suppressedSet[$email] . ')',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    continue;
                }

                $rowsToInsert[] = [
                    'email_campaign_id' => $campaign->id,
                    'user_id' => $u->id,
                    'email' => $email,
                    'name' => Str::limit((string) ($u->name ?? ''), 160, ''),
                    'status' => 'pending',
                    'is_permanent_failure' => false,
                    'last_error' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        });

        // Support extra manually pasted emails for Selected Users audience
        foreach ($extraEmails as $rawEmail) {
            $email = strtolower(trim((string) $rawEmail));
            if ($email === '' || isset($seen[$email]) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $seen[$email] = true;
            $isSuppressed = isset($suppressedSet[$email]);
            $rowsToInsert[] = [
                'email_campaign_id' => $campaign->id,
                'user_id' => null,
                'email' => $email,
                'name' => explode('@', $email)[0],
                'status' => $isSuppressed ? 'skipped' : 'pending',
                'is_permanent_failure' => $isSuppressed,
                'last_error' => $isSuppressed ? ('Suppressed (' . $suppressedSet[$email] . ')') : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rowsToInsert, 250) as $chunk) {
            EmailCampaignRecipient::insertOrIgnore($chunk);
        }

        $this->refreshCampaignStats($campaign);
    }

    /**
     * Process the next allowed batch across active campaigns respecting daily/monthly limits and rate delays.
     */
    public function processNextBatch(
        ?int $maxBatchOverride = null,
        ?int $onlyCampaignId = null,
        bool $dispatchToQueue = false,
        ?int $maxDurationSeconds = null
    ): array {
        $this->ensureDefaultsSeeded();
        $startedAt = microtime(true);

        $settings = $this->getSettings();
        $summary = [
            'processed' => 0,
            'sent' => 0,
            'queued' => 0,
            'failed' => 0,
            'quota_exhausted' => false,
            'message' => '',
        ];

        if ($settings['pause_all_campaigns']) {
            $summary['message'] = 'All email campaigns are currently globally paused.';
            return $summary;
        }

        // 1. Activate any scheduled campaigns that are due now
        EmailCampaign::where('status', 'scheduled')
            ->where(function ($q) {
                $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now());
            })
            ->update([
                'status' => 'sending',
                'started_at' => now(),
            ]);

        $quota = $this->getQuotaStatus();

        if (! $quota['within_sending_hours'] && $maxBatchOverride === null) {
            $summary['message'] = "Outside configured sending window ({$settings['sending_start_hour']}:00 – {$settings['sending_end_hour']}:59).";
            return $summary;
        }

        if ($quota['remaining_today'] <= 0) {
            $summary['quota_exhausted'] = true;
            $summary['message'] = $quota['quota_paused_active']
                ? 'Provider quota pause active until ' . $quota['quota_paused_until']
                : "Daily/monthly allowance reached ({$quota['sent_today']} / {$quota['daily_limit']} sent today). Remaining emails will resume automatically tomorrow.";
            return $summary;
        }

        // 2. Automatically resume any quota_paused campaigns since remaining_today > 0
        EmailCampaign::where('status', 'quota_paused')->update(['status' => 'sending']);

        $campaignQuery = EmailCampaign::where('status', 'sending')->orderBy('id');
        if ($onlyCampaignId !== null) {
            $campaignQuery->where('id', $onlyCampaignId);
        }
        $activeCampaigns = $campaignQuery->get();

        if ($activeCampaigns->isEmpty()) {
            $summary['message'] = 'No active sending campaigns in queue.';
            return $summary;
        }

        $batchBudget = min(
            $quota['remaining_today'],
            $maxBatchOverride !== null ? max(1, $maxBatchOverride) : $settings['max_batch_size']
        );

        $timeBudgetReached = false;

        foreach ($activeCampaigns as $campaign) {
            if ($batchBudget <= 0 || $timeBudgetReached) {
                break;
            }

            // Respect per-campaign daily override if lower than global daily allowance
            $campaignBudget = $batchBudget;
            if (! empty($campaign->daily_limit_override)) {
                $campSentToday = EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
                    ->whereNotNull('sent_at')
                    ->where('sent_at', '>=', Carbon::today())
                    ->whereIn('status', ['sent', 'delivered', 'bounced', 'complained'])
                    ->count();
                $campRem = max(0, ((int) $campaign->daily_limit_override) - $campSentToday);
                if ($campRem <= 0) {
                    $campaign->update(['status' => 'quota_paused']);
                    continue;
                }
                $campaignBudget = min($campaignBudget, $campRem);
            }

            // Fetch eligible pending OR temporary-failed recipients due for retry
            $recipients = EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
                ->where(function ($q) {
                    $q->where('status', 'pending')
                        ->orWhere(function ($q2) {
                            $q2->where('status', 'failed')
                                ->where('is_permanent_failure', false)
                                ->where('attempts', '<', 3)
                                ->where(function ($q3) {
                                    $q3->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
                                });
                        });
                })
                ->orderBy('id')
                ->limit($campaignBudget)
                ->get();

            if ($recipients->isEmpty()) {
                $this->refreshCampaignStats($campaign);
                continue;
            }

            $batchNum = ((int) $campaign->current_batch_number) + 1;
            $campaign->update([
                'current_batch_number' => $batchNum,
                'started_at' => $campaign->started_at ?: now(),
            ]);

            $this->logQueueEvent($campaign->id, null, $batchNum, 'batch_started', "Started Batch #{$batchNum} with {$recipients->count()} recipient(s).");

            foreach ($recipients as $idx => $rcpt) {
                if ($maxDurationSeconds !== null && (microtime(true) - $startedAt) >= $maxDurationSeconds) {
                    $timeBudgetReached = true;
                    break;
                }

                if ($dispatchToQueue && config('queue.default') !== 'sync') {
                    $rcpt->update(['status' => 'queued', 'batch_number' => $batchNum]);
                    SendCampaignEmailJob::dispatch($rcpt->id, $batchNum)
                        ->delay(now()->addMilliseconds($idx * $settings['sending_interval_ms']));
                    $summary['queued']++;
                    $summary['processed']++;
                    $batchBudget--;
                    continue;
                }

                $outcome = $this->deliverSingleRecipient($rcpt, $batchNum);
                $summary['processed']++;
                if ($outcome['status'] === 'sent') {
                    $summary['sent']++;
                    $batchBudget--;
                } elseif ($outcome['status'] === 'quota_exhausted') {
                    $summary['quota_exhausted'] = true;
                    $batchBudget = 0;
                    break;
                } else {
                    $summary['failed']++;
                }

                // Respect sending interval delay between API requests
                if ($idx < $recipients->count() - 1 && $settings['sending_interval_ms'] > 0 && ! app()->runningUnitTests()) {
                    usleep($settings['sending_interval_ms'] * 1000);
                }
            }

            $this->refreshCampaignStats($campaign);

            if ($summary['quota_exhausted'] || $timeBudgetReached) {
                break;
            }
        }

        if ($summary['message'] === '') {
            $summary['message'] = $summary['queued'] > 0
                ? "Queued {$summary['queued']} recipient(s) for background Resend delivery."
                : "Batch completed: {$summary['sent']} sent, {$summary['failed']} failed"
                    . ($summary['quota_exhausted'] ? ' (paused due to Resend quota limit).' : ($timeBudgetReached ? ' (remaining emails will continue automatically in background batches).' : '.'));
        }

        return $summary;
    }

    /**
     * Deliver a single EmailCampaignRecipient via the existing Resend API integration.
     * Guarantees idempotency and never marks failed sends as sent.
     */
    public function deliverSingleRecipient(EmailCampaignRecipient $recipient, int $batchNumber = 0): array
    {
        $campaign = $recipient->campaign;
        if (! $campaign || in_array($campaign->status, ['paused', 'cancelled', 'completed'], true)) {
            return ['status' => 'skipped', 'reason' => 'Campaign is not active'];
        }

        // Prevent duplicate sending after crashes or concurrent workers via atomic row lock
        $claimed = DB::transaction(function () use ($recipient, $batchNumber) {
            $locked = EmailCampaignRecipient::where('id', $recipient->id)->lockForUpdate()->first();
            if (! $locked || in_array($locked->status, ['sent', 'delivered', 'bounced', 'complained', 'skipped', 'cancelled'], true)) {
                return null;
            }
            $locked->update([
                'status' => 'sending',
                'batch_number' => $batchNumber ?: $locked->batch_number,
                'attempts' => ((int) $locked->attempts) + 1,
            ]);

            return $locked;
        });

        if (! $claimed) {
            return ['status' => 'skipped', 'reason' => 'Already sent or locked'];
        }

        // Re-check suppression list right before sending
        if (Schema::hasTable('email_suppressions')) {
            $sup = EmailSuppression::where('email', strtolower($claimed->email))->first();
            if ($sup && (in_array($sup->reason, ['bounced', 'complained'], true) || $campaign->is_marketing)) {
                $claimed->update([
                    'status' => 'skipped',
                    'is_permanent_failure' => true,
                    'last_error' => 'Suppressed (' . $sup->reason . ')',
                ]);
                return ['status' => 'skipped', 'reason' => 'Suppressed'];
            }
        }

        $apiKey = (string) (config('services.resend.key') ?: env('RESEND_API_KEY', ''));
        $endpoint = (string) config('services.resend.endpoint', 'https://api.resend.com/emails');
        if ($apiKey === '') {
            $claimed->update([
                'status' => 'failed',
                'failed_at' => now(),
                'next_retry_at' => now()->addMinutes(15),
                'last_error' => 'RESEND_API_KEY is missing in .env',
            ]);
            return ['status' => 'failed', 'reason' => 'Missing API key'];
        }

        $fromEmail = (string) config('mail.from.address', 'info@may22sim.com');
        $fromName = (string) config('mail.from.name', 'May22SMS');
        $fromHeader = $fromName !== '' ? "{$fromName} <{$fromEmail}>" : $fromEmail;

        $subject = strip_tags($this->personalizeText((string) $campaign->subject, $claimed->name, $claimed->email));
        $html = $this->renderCampaignHtml($campaign, $claimed->name, $claimed->email);
        $plainText = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], "\n", $html))));

        $payload = [
            'from' => $fromHeader,
            'to' => [$claimed->email],
            'subject' => $subject,
            'html' => $html,
            'text' => $plainText !== '' ? $plainText : $subject,
            'tags' => [
                ['name' => 'campaign_id', 'value' => (string) $campaign->id],
                ['name' => 'recipient_id', 'value' => (string) $claimed->id],
            ],
        ];

        if ($campaign->is_marketing) {
            $appUrl = rtrim((string) config('app.url', 'https://may22sim.com'), '/');
            if ($appUrl === '' || str_contains($appUrl, 'localhost') || str_contains($appUrl, '127.0.0.1')) {
                $appUrl = 'https://may22sim.com';
            }
            $unsubUrl = $appUrl . '/email/unsubscribe/' . $this->generateUnsubscribeToken($claimed->email);
            $payload['headers'] = [
                'List-Unsubscribe' => '<' . $unsubUrl . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ];
        }

        try {
            $response = Http::withToken($apiKey)
                ->withHeaders([
                    'Idempotency-Key' => "may22-camp-{$campaign->id}-rcpt-{$claimed->id}",
                ])
                ->acceptJson()
                ->timeout(20)
                ->post($endpoint, $payload);

            if ($response->successful()) {
                $resendId = (string) ($response->json('id') ?? '');
                $claimed->update([
                    'status' => 'sent',
                    'resend_email_id' => $resendId !== '' ? $resendId : null,
                    'sent_at' => now(),
                    'last_error' => null,
                    'next_retry_at' => null,
                ]);

                return ['status' => 'sent', 'resend_email_id' => $resendId];
            }

            $httpStatus = $response->status();
            $errMsg = (string) ($response->json('message') ?? $response->body());
            $errLower = strtolower($errMsg);

            // Detect Resend daily/monthly quota exhaustion vs short-term rate-limit
            $isQuotaExhausted = $httpStatus === 429 && (
                str_contains($errLower, 'daily') ||
                str_contains($errLower, 'quota') ||
                str_contains($errLower, 'monthly') ||
                str_contains($errLower, 'limit exceeded')
            );

            if ($isQuotaExhausted) {
                // Keep recipient PENDING (never mark as sent!) and pause until next day 00:05
                $nextWindow = now()->addDay()->startOfDay()->addMinutes(5);
                $claimed->update([
                    'status' => 'pending',
                    'attempts' => max(0, ((int) $claimed->attempts) - 1),
                    'last_error' => "Resend daily quota reached: {$errMsg}",
                ]);
                EmailSetting::setVal('quota_paused_until', $nextWindow->toDateTimeString());
                EmailCampaign::where('status', 'sending')->update(['status' => 'quota_paused']);

                $this->logQueueEvent($campaign->id, $claimed->id, $batchNumber, 'quota_exhausted', "Resend daily quota exhausted ({$errMsg}). Automatically paused until {$nextWindow->toDateTimeString()}.");

                return ['status' => 'quota_exhausted', 'reason' => $errMsg];
            }

            if ($httpStatus === 429) {
                // Temporary per-second rate limit -> schedule backoff retry
                $claimed->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'is_permanent_failure' => false,
                    'next_retry_at' => now()->addMinutes(5),
                    'last_error' => "Rate limited (HTTP 429): {$errMsg}",
                ]);
                $this->logQueueEvent($campaign->id, $claimed->id, $batchNumber, 'rate_limited', "Rate limited for {$claimed->email}, retry in 5m.");
                return ['status' => 'failed', 'reason' => $errMsg];
            }

            // 4xx validation/domain/invalid-email errors are permanent failures unless 408
            $isPermanent = ($httpStatus >= 400 && $httpStatus < 500 && $httpStatus !== 408 && $httpStatus !== 429);
            $backoffMinutes = min(60, 5 * (int) pow(2, max(0, ((int) $claimed->attempts) - 1)));

            $claimed->update([
                'status' => 'failed',
                'failed_at' => now(),
                'is_permanent_failure' => $isPermanent,
                'next_retry_at' => $isPermanent ? null : now()->addMinutes($backoffMinutes),
                'last_error' => "HTTP {$httpStatus}: {$errMsg}",
            ]);

            $this->logQueueEvent($campaign->id, $claimed->id, $batchNumber, 'failed', "Failed for {$claimed->email}: HTTP {$httpStatus} - " . Str::limit($errMsg, 220));

            return ['status' => 'failed', 'reason' => $errMsg];
        } catch (\Throwable $e) {
            // Network timeout / Resend API downtime -> temporary failure with exponential backoff
            $backoffMinutes = min(60, 5 * (int) pow(2, max(0, ((int) $claimed->attempts) - 1)));
            $claimed->update([
                'status' => 'failed',
                'failed_at' => now(),
                'is_permanent_failure' => false,
                'next_retry_at' => now()->addMinutes($backoffMinutes),
                'last_error' => 'Connection error: ' . $e->getMessage(),
            ]);

            $this->logQueueEvent($campaign->id, $claimed->id, $batchNumber, 'failed', "Temporary network error for {$claimed->email}: " . Str::limit($e->getMessage(), 220));

            return ['status' => 'failed', 'reason' => $e->getMessage()];
        }
    }

    /**
     * Recompute accurate aggregate counters on EmailCampaign from its recipients.
     */
    public function refreshCampaignStats(EmailCampaign $campaign): EmailCampaign
    {
        $counts = EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->toArray();

        $total = array_sum($counts);
        $sent = (int) ($counts['sent'] ?? 0)
            + (int) ($counts['delivered'] ?? 0)
            + (int) ($counts['bounced'] ?? 0)
            + (int) ($counts['complained'] ?? 0);
        $delivered = (int) ($counts['delivered'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0)
            + (int) ($counts['queued'] ?? 0)
            + (int) ($counts['sending'] ?? 0);
        $failed = (int) ($counts['failed'] ?? 0);
        $bounced = (int) ($counts['bounced'] ?? 0);
        $complained = (int) ($counts['complained'] ?? 0);
        $skipped = (int) ($counts['skipped'] ?? 0);

        $retryableFailed = (int) EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
            ->where('status', 'failed')
            ->where('is_permanent_failure', false)
            ->where('attempts', '<', 3)
            ->count();

        $updates = [
            'total_recipients' => $total,
            'sent_count' => $sent,
            'delivered_count' => $delivered,
            'pending_count' => $pending,
            'failed_count' => $failed,
            'bounced_count' => $bounced,
            'complained_count' => $complained,
            'skipped_count' => $skipped,
        ];

        if ($campaign->status === 'sending' && $pending === 0 && $retryableFailed === 0) {
            $updates['status'] = 'completed';
            $updates['completed_at'] = now();
            $this->logQueueEvent($campaign->id, null, (int) $campaign->current_batch_number, 'completed', "Campaign '{$campaign->name}' completed! Sent: {$sent}, Delivered: {$delivered}, Failed: {$failed}, Skipped: {$skipped}.");
        }

        $campaign->update($updates);

        return $campaign->fresh();
    }

    /**
     * Process incoming Resend Webhook event with strict duplicate-event protection.
     */
    public function handleResendWebhook(array $payload, ?string $svixId = null): array
    {
        $eventType = (string) ($payload['type'] ?? '');
        $data = (array) ($payload['data'] ?? []);
        $resendEmailId = (string) ($data['email_id'] ?? $data['id'] ?? '');
        $toList = (array) ($data['to'] ?? []);
        $recipientEmail = isset($toList[0]) ? strtolower(trim((string) $toList[0])) : null;
        $eventId = $svixId ?: ($eventType . ':' . $resendEmailId . ':' . ($payload['created_at'] ?? ''));

        // Idempotency guard against duplicate webhook deliveries
        if ($eventId !== '' && EmailDeliveryEvent::where('resend_event_id', $eventId)->exists()) {
            return ['status' => 'duplicate', 'event_id' => $eventId];
        }

        $recipient = $resendEmailId !== ''
            ? EmailCampaignRecipient::where('resend_email_id', $resendEmailId)->first()
            : null;

        EmailDeliveryEvent::create([
            'resend_event_id' => $eventId !== '' ? Str::limit($eventId, 140, '') : null,
            'resend_email_id' => $resendEmailId !== '' ? $resendEmailId : null,
            'email_campaign_id' => $recipient?->email_campaign_id,
            'email_campaign_recipient_id' => $recipient?->id,
            'event_type' => $eventType ?: 'unknown',
            'recipient_email' => $recipientEmail ?: $recipient?->email,
            'payload' => $payload,
            'event_at' => ! empty($payload['created_at']) ? Carbon::parse($payload['created_at']) : now(),
            'created_at' => now(),
        ]);

        if ($recipient) {
            if ($eventType === 'email.delivered') {
                $recipient->update([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                    'last_error' => null,
                ]);
            } elseif ($eventType === 'email.bounced') {
                $bounceMsg = (string) ($data['bounce']['message'] ?? 'Email hard bounced');
                $recipient->update([
                    'status' => 'bounced',
                    'is_permanent_failure' => true,
                    'failed_at' => now(),
                    'last_error' => $bounceMsg,
                ]);
                $this->suppressEmail($recipient->email, 'bounced', $recipient->user_id);
            } elseif ($eventType === 'email.complained') {
                $recipient->update([
                    'status' => 'complained',
                    'is_permanent_failure' => true,
                    'failed_at' => now(),
                    'last_error' => 'Recipient marked email as spam (complaint)',
                ]);
                $this->suppressEmail($recipient->email, 'complained', $recipient->user_id);
            } elseif ($eventType === 'email.failed') {
                $recipient->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'last_error' => (string) ($data['error'] ?? 'Delivery failed at provider'),
                ]);
            }

            if ($recipient->campaign) {
                $this->refreshCampaignStats($recipient->campaign);
            }
        } elseif ($recipientEmail && in_array($eventType, ['email.bounced', 'email.complained'], true)) {
            $this->suppressEmail($recipientEmail, $eventType === 'email.bounced' ? 'bounced' : 'complained');
        }

        return ['status' => 'processed', 'event_type' => $eventType, 'matched_recipient' => (bool) $recipient];
    }

    /**
     * Add an email address to the suppression table (unsubscribe / bounce / complaint).
     */
    public function suppressEmail(string $email, string $reason = 'unsubscribed', ?int $userId = null): void
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '' || ! filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        if ($userId === null) {
            $userId = User::where('email', $normalized)->value('id');
        }
        EmailSuppression::updateOrCreate(
            ['email' => $normalized],
            ['user_id' => $userId, 'reason' => $reason, 'suppressed_at' => now()]
        );
    }

    /**
     * Retry eligible failed recipients (never resending to already sent/delivered recipients!).
     */
    public function retryFailedRecipients(EmailCampaign $campaign): int
    {
        $count = EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
            ->where('status', 'failed')
            ->where('is_permanent_failure', false)
            ->update([
                'status' => 'pending',
                'attempts' => 0,
                'next_retry_at' => null,
                'last_error' => null,
            ]);

        if ($count > 0) {
            $campaign->update(['status' => 'sending', 'completed_at' => null]);
            $this->refreshCampaignStats($campaign);
            $this->logQueueEvent($campaign->id, null, (int) $campaign->current_batch_number, 'resumed', "Re-queued {$count} eligible failed recipient(s) for retry.");
        }

        return $count;
    }

    /**
     * Duplicate an existing campaign into a fresh draft/scheduled campaign.
     */
    public function duplicateCampaign(EmailCampaign $source, ?int $adminId = null): EmailCampaign
    {
        return $this->createCampaign([
            'name' => $source->name . ' (Copy)',
            'subject' => $source->subject,
            'body_html' => $source->body_html,
            'badge_text' => $source->badge_text,
            'cta_text' => $source->cta_text,
            'cta_url' => $source->cta_url,
            'template_id' => $source->template_id,
            'audience_type' => $source->audience_type,
            'selected_user_ids' => $source->selected_user_ids ?? [],
            'is_marketing' => $source->is_marketing,
            'daily_limit_override' => $source->daily_limit_override,
            'save_as_draft' => true,
        ], $adminId);
    }

    /**
     * Write a queue event log entry.
     */
    public function logQueueEvent(?int $campaignId, ?int $recipientId, int $batchNum, string $eventType, string $message, array $context = []): void
    {
        if (! Schema::hasTable('email_queue_logs')) {
            return;
        }
        EmailQueueLog::create([
            'email_campaign_id' => $campaignId,
            'email_campaign_recipient_id' => $recipientId,
            'batch_number' => $batchNum,
            'event_type' => $eventType,
            'message' => Str::limit($message, 500),
            'context' => ! empty($context) ? $context : null,
            'created_at' => now(),
        ]);
    }
}

