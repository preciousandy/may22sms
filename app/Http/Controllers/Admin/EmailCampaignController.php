<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\EmailDeliveryEvent;
use App\Models\EmailQueueLog;
use App\Models\EmailSetting;
use App\Models\EmailSuppression;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\BulkEmailCampaignService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmailCampaignController extends Controller
{
    public function __construct(protected BulkEmailCampaignService $service)
    {
    }

    /**
     * Main Bulk Email Campaigns, Templates, Settings, Queue Logs & Delivery Dashboard.
     */
    public function index(Request $request)
    {
        $this->service->ensureDefaultsSeeded();

        $activeTab = (string) $request->query('tab', 'campaigns');
        $settings = $this->service->getSettings();
        $quota = $this->service->getQuotaStatus();
        $resendStatus = $this->service->checkResendStatus($request->boolean('refresh_resend'));

        $campaigns = EmailCampaign::with('template')
            ->latest()
            ->paginate(20, ['*'], 'campaigns_page')
            ->withQueryString();

        $templates = EmailTemplate::orderByDesc('is_system_default')
            ->orderBy('name')
            ->get();

        $queueLogs = EmailQueueLog::with('campaign:id,name')
            ->latest('created_at')
            ->paginate(20, ['*'], 'logs_page')
            ->withQueryString();

        $deliveryEvents = EmailDeliveryEvent::with('campaign:id,name')
            ->latest('created_at')
            ->paginate(20, ['*'], 'events_page')
            ->withQueryString();

        $suppressions = EmailSuppression::latest('suppressed_at')
            ->paginate(20, ['*'], 'suppressions_page')
            ->withQueryString();

        // Audience counts for quick preview inside campaign builder
        $suppressedEmails = EmailSuppression::pluck('email')->map(fn ($e) => strtolower(trim((string) $e)))->all();
        $audienceCounts = [
            'all_eligible' => User::whereNotNull('email')->where('email', '!=', '')
                ->where(fn ($q) => $q->whereNull('account_status')->orWhere('account_status', '!=', 'blocked'))
                ->count(),
            'active' => User::whereNotNull('email')->where('email', '!=', '')
                ->where('account_status', 'active')
                ->count(),
            'verified' => User::whereNotNull('email')->where('email', '!=', '')
                ->whereNotNull('email_verified_at')
                ->count(),
            'suppressed' => count($suppressedEmails),
        ];

        // Load users for the "Select Specific Users" picker (capped safely for form render, plus search API)
        $selectableUsers = User::whereNotNull('email')
            ->where('email', '!=', '')
            ->orderByDesc('id')
            ->limit(250)
            ->get(['id', 'name', 'email', 'account_status']);

        $webhookUrl = rtrim((string) config('app.url', 'https://may22sim.com'), '/');
        if ($webhookUrl === '' || str_contains($webhookUrl, 'localhost') || str_contains($webhookUrl, '127.0.0.1')) {
            $webhookUrl = 'https://may22sim.com';
        }
        $webhookUrl .= '/api/webhooks/resend';

        return view('admin.mail.campaigns', compact(
            'activeTab',
            'settings',
            'quota',
            'resendStatus',
            'campaigns',
            'templates',
            'queueLogs',
            'deliveryEvents',
            'suppressions',
            'audienceCounts',
            'selectableUsers',
            'webhookUrl'
        ));
    }

    /**
     * Create a new Bulk Email Campaign (immediate, scheduled, or draft).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'subject' => 'required|string|max:240',
            'body_html' => 'required|string|max:60000',
            'badge_text' => 'nullable|string|max:100',
            'cta_text' => 'nullable|string|max:100',
            'cta_url' => 'nullable|url|max:400',
            'template_id' => 'nullable|integer|exists:email_templates,id',
            'audience_type' => 'required|in:all_eligible,active,verified,selected_users',
            'selected_user_ids' => 'nullable|array',
            'selected_user_ids.*' => 'integer',
            'extra_emails' => 'nullable|string|max:10000',
            'is_marketing' => 'nullable|boolean',
            'scheduled_at' => 'nullable|date',
            'daily_limit_override' => 'nullable|integer|min:1|max:5000',
            'launch_mode' => 'required|in:send_now,schedule,draft',
        ]);

        $extraEmails = [];
        if (! empty($validated['extra_emails'])) {
            $extraEmails = preg_split('/[\r\n,;]+/', (string) $validated['extra_emails']) ?: [];
            $extraEmails = array_values(array_filter(array_map('trim', $extraEmails)));
        }

        if ($validated['audience_type'] === 'selected_users' && empty($validated['selected_user_ids']) && empty($extraEmails)) {
            return back()->withInput()->with('error', 'Please select at least one registered user or enter at least one email address.');
        }

        $campaign = $this->service->createCampaign([
            'name' => $validated['name'],
            'subject' => $validated['subject'],
            'body_html' => $validated['body_html'],
            'badge_text' => $validated['badge_text'] ?? null,
            'cta_text' => $validated['cta_text'] ?? null,
            'cta_url' => $validated['cta_url'] ?? null,
            'template_id' => $validated['template_id'] ?? null,
            'audience_type' => $validated['audience_type'],
            'selected_user_ids' => $validated['selected_user_ids'] ?? [],
            'extra_emails' => $extraEmails,
            'is_marketing' => $request->boolean('is_marketing', true),
            'scheduled_at' => $validated['launch_mode'] === 'schedule' ? ($validated['scheduled_at'] ?? null) : null,
            'daily_limit_override' => $validated['daily_limit_override'] ?? null,
            'save_as_draft' => $validated['launch_mode'] === 'draft',
        ], auth()->id());

        $msg = "Campaign \"{$campaign->name}\" created with " . number_format($campaign->total_recipients) . ' recipient(s) (' . number_format($campaign->pending_count) . ' queued, ' . number_format($campaign->skipped_count) . ' skipped).';

        // If Send Now, run a fast web-safe first mini-batch (max 8 emails / 12s) so LiteSpeed/cPanel never times out
        if ($validated['launch_mode'] === 'send_now' && $request->boolean('send_first_batch_now') && $campaign->pending_count > 0) {
            $batchResult = $this->service->processNextBatch(8, $campaign->id, false, 12);
            $msg .= ' First batch: ' . $batchResult['message'];
        }

        return redirect()->route('admin.mail.campaigns.show', $campaign->id)->with('success', $msg);
    }

    /**
     * Show detailed real-time campaign progress, stats, and 20-per-page paginated recipients list.
     */
    public function show(Request $request, int $id)
    {
        $campaign = EmailCampaign::with('template')->findOrFail($id);
        $campaign = $this->service->refreshCampaignStats($campaign);
        $settings = $this->service->getSettings();
        $quota = $this->service->getQuotaStatus();

        $statusFilter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        $recipientQuery = EmailCampaignRecipient::where('email_campaign_id', $campaign->id);
        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $recipientQuery->where('status', $statusFilter);
        }
        if ($search !== '') {
            $recipientQuery->where(function ($q) use ($search) {
                $q->where('email', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $recipients = $recipientQuery->orderBy('id')
            ->paginate(20, ['*'], 'recipients_page')
            ->withQueryString();

        $queueLogs = EmailQueueLog::where('email_campaign_id', $campaign->id)
            ->latest('created_at')
            ->paginate(20, ['*'], 'logs_page')
            ->withQueryString();

        $retryableFailedCount = EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
            ->where('status', 'failed')
            ->where('is_permanent_failure', false)
            ->count();

        $effectiveDailyLimit = $campaign->daily_limit_override ?: $settings['daily_limit'];
        $estimatedCompletion = $campaign->estimatedCompletionDate($effectiveDailyLimit);
        $progressPercent = $campaign->progressPercent();

        return view('admin.mail.campaign-show', compact(
            'campaign',
            'settings',
            'quota',
            'recipients',
            'queueLogs',
            'statusFilter',
            'search',
            'retryableFailedCount',
            'effectiveDailyLimit',
            'estimatedCompletion',
            'progressPercent'
        ));
    }

    /**
     * Render live HTML preview of an email campaign (before creating or for existing campaign).
     */
    public function preview(Request $request)
    {
        $admin = auth()->user();
        $sampleName = trim((string) $request->input('sample_name', $admin?->name ?? 'Precious Andy'));
        $sampleEmail = trim((string) $request->input('sample_email', $admin?->email ?? 'user@example.com'));

        $temp = new EmailCampaign([
            'subject' => (string) $request->input('subject', 'Campaign Preview Subject'),
            'body_html' => (string) $request->input('body_html', '<p>Hello {{name}},</p><p>Your preview appears here.</p>'),
            'badge_text' => (string) $request->input('badge_text', '📢 MAY22SMS Announcement'),
            'cta_text' => (string) $request->input('cta_text', 'Open Dashboard →'),
            'cta_url' => (string) $request->input('cta_url', 'https://may22sim.com/dashboard'),
            'is_marketing' => $request->boolean('is_marketing', true),
        ]);

        $html = $this->service->renderCampaignHtml($temp, $sampleName, $sampleEmail);
        $renderedSubject = strip_tags($this->service->personalizeText((string) $temp->subject, $sampleName, $sampleEmail));

        return response()->json([
            'subject' => $renderedSubject,
            'html' => $html,
        ]);
    }

    /**
     * Live JSON stats endpoint for automatic dashboard polling.
     */
    public function statsJson(int $id)
    {
        $campaign = EmailCampaign::findOrFail($id);
        $settings = $this->service->getSettings();
        $effectiveDailyLimit = $campaign->daily_limit_override ?: $settings['daily_limit'];

        return response()->json([
            'status' => $campaign->status,
            'total_recipients' => $campaign->total_recipients,
            'sent_count' => $campaign->sent_count,
            'delivered_count' => $campaign->delivered_count,
            'pending_count' => $campaign->pending_count,
            'failed_count' => $campaign->failed_count,
            'bounced_count' => $campaign->bounced_count,
            'complained_count' => $campaign->complained_count,
            'skipped_count' => $campaign->skipped_count,
            'current_batch_number' => $campaign->current_batch_number,
            'progress_percent' => $campaign->progressPercent(),
            'estimated_completion' => optional($campaign->estimatedCompletionDate($effectiveDailyLimit))->format('M d, Y'),
            'quota' => $this->service->getQuotaStatus(),
        ]);
    }

    /**
     * Pause an active/scheduled campaign.
     */
    public function pause(int $id)
    {
        $campaign = EmailCampaign::findOrFail($id);
        if (in_array($campaign->status, ['sending', 'scheduled', 'quota_paused'], true)) {
            $campaign->update(['status' => 'paused']);
            $this->service->logQueueEvent($campaign->id, null, (int) $campaign->current_batch_number, 'paused', "Campaign paused by admin.");
        }

        return back()->with('success', "Campaign \"{$campaign->name}\" has been paused.");
    }

    /**
     * Resume a paused, draft, or quota-paused campaign.
     */
    public function resume(int $id)
    {
        $campaign = EmailCampaign::findOrFail($id);
        if (in_array($campaign->status, ['draft', 'paused', 'quota_paused', 'scheduled'], true)) {
            $campaign->update([
                'status' => 'sending',
                'started_at' => $campaign->started_at ?: now(),
            ]);
            $this->service->logQueueEvent($campaign->id, null, (int) $campaign->current_batch_number, 'resumed', "Campaign resumed by admin.");
        }

        return back()->with('success', "Campaign \"{$campaign->name}\" is now active and will process in the next batch.");
    }

    /**
     * Cancel a campaign and mark all unsent pending/queued recipients as cancelled.
     */
    public function cancel(int $id)
    {
        $campaign = EmailCampaign::findOrFail($id);
        if (! in_array($campaign->status, ['completed', 'cancelled'], true)) {
            EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
                ->whereIn('status', ['pending', 'queued'])
                ->update(['status' => 'cancelled']);
            $campaign->update(['status' => 'cancelled']);
            $this->service->refreshCampaignStats($campaign);
            $this->service->logQueueEvent($campaign->id, null, (int) $campaign->current_batch_number, 'cancelled', "Campaign cancelled by admin. All pending recipients cancelled.");
        }

        return back()->with('success', "Campaign \"{$campaign->name}\" has been cancelled.");
    }

    /**
     * Retry only eligible temporary-failed recipients (never resending to already sent/delivered recipients).
     */
    public function retryFailed(int $id)
    {
        $campaign = EmailCampaign::findOrFail($id);
        $retried = $this->service->retryFailedRecipients($campaign);

        if ($retried === 0) {
            return back()->with('error', 'No eligible temporary-failed recipients to retry (permanent bounces/failures are skipped).');
        }

        return back()->with('success', "Re-queued {$retried} eligible failed recipient(s) for retry.");
    }

    /**
     * Duplicate an existing campaign into a fresh draft.
     */
    public function duplicate(int $id)
    {
        $source = EmailCampaign::findOrFail($id);
        $copy = $this->service->duplicateCampaign($source, auth()->id());

        return redirect()->route('admin.mail.campaigns.show', $copy->id)
            ->with('success', "Duplicated campaign as draft \"{$copy->name}\". Click Resume / Launch when ready.");
    }

    /**
     * Manually trigger one controlled batch right now (respecting daily/monthly Resend quota).
     * Capped to max 10 emails / 12s in web requests so cPanel/LiteSpeed never times out.
     */
    public function processBatchNow(Request $request)
    {
        $campaignId = $request->filled('campaign_id') ? (int) $request->input('campaign_id') : null;
        $requestedLimit = $request->filled('limit') ? max(1, min(20, (int) $request->input('limit'))) : 10;

        $result = $this->service->processNextBatch($requestedLimit, $campaignId, false, 12);

        $flashType = $result['quota_exhausted'] ? 'error' : 'success';

        return back()->with($flashType, $result['message']);
    }

    /**
     * Download CSV delivery report for a campaign.
     */
    public function exportReport(int $id): StreamedResponse
    {
        $campaign = EmailCampaign::findOrFail($id);
        $filename = 'may22sms-campaign-' . $campaign->id . '-' . Str::slug($campaign->name) . '.csv';

        return response()->streamDownload(function () use ($campaign) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Recipient ID',
                'User ID',
                'Name',
                'Email',
                'Status',
                'Batch #',
                'Attempts',
                'Permanent Failure',
                'Resend Email ID',
                'Sent At',
                'Delivered At',
                'Failed At',
                'Last Error / Note',
            ]);

            EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
                ->orderBy('id')
                ->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, [
                            $r->id,
                            $r->user_id,
                            $r->name,
                            $r->email,
                            $r->status,
                            $r->batch_number,
                            $r->attempts,
                            $r->is_permanent_failure ? 'Yes' : 'No',
                            $r->resend_email_id,
                            optional($r->sent_at)->toDateTimeString(),
                            optional($r->delivered_at)->toDateTimeString(),
                            optional($r->failed_at)->toDateTimeString(),
                            $r->last_error,
                        ]);
                    }
                });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Create or update a reusable email template.
     */
    public function storeTemplate(Request $request)
    {
        $validated = $request->validate([
            'template_id' => 'nullable|integer|exists:email_templates,id',
            'name' => 'required|string|max:140',
            'category' => 'required|string|max:60',
            'badge_text' => 'nullable|string|max:100',
            'subject' => 'required|string|max:240',
            'body_html' => 'required|string|max:60000',
            'cta_text' => 'nullable|string|max:100',
            'cta_url' => 'nullable|url|max:400',
        ]);

        $payload = [
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'badge_text' => $validated['badge_text'] ?: '📢 MAY22SMS Update',
            'subject' => trim($validated['subject']),
            'body_html' => $this->service->sanitizeHtml($validated['body_html']),
            'cta_text' => $validated['cta_text'] ?: 'Open Dashboard →',
            'cta_url' => $validated['cta_url'] ?: 'https://may22sim.com/dashboard',
        ];

        if (! empty($validated['template_id'])) {
            $tpl = EmailTemplate::findOrFail($validated['template_id']);
            $tpl->update($payload);
            $msg = "Template \"{$tpl->name}\" updated.";
        } else {
            $slug = Str::slug($payload['name']);
            if (EmailTemplate::where('slug', $slug)->exists()) {
                $slug .= '-' . Str::lower(Str::random(5));
            }
            $payload['slug'] = $slug;
            $payload['is_system_default'] = false;
            $payload['created_by'] = auth()->id();
            $tpl = EmailTemplate::create($payload);
            $msg = "Template \"{$tpl->name}\" saved.";
        }

        return redirect()->route('admin.mail.campaigns.index', ['tab' => 'templates'])->with('success', $msg);
    }

    /**
     * Delete a custom email template.
     */
    public function destroyTemplate(int $id)
    {
        $tpl = EmailTemplate::findOrFail($id);
        $name = $tpl->name;
        $tpl->delete();

        return redirect()->route('admin.mail.campaigns.index', ['tab' => 'templates'])
            ->with('success', "Template \"{$name}\" deleted.");
    }

    /**
     * Update Daily Limits, Batch Size, Sending Window & Resend Settings.
     */
    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'daily_limit' => 'required|integer|min:1|max:50000',
            'monthly_limit' => 'required|integer|min:1|max:1000000',
            'external_sent_today' => 'nullable|integer|min:0|max:50000',
            'max_batch_size' => 'required|integer|min:1|max:100',
            'sending_interval_ms' => 'required|integer|min:200|max:5000',
            'sending_start_hour' => 'required|integer|min:0|max:23',
            'sending_end_hour' => 'required|integer|min:0|max:23',
            'resend_webhook_secret' => 'nullable|string|max:255',
        ]);

        $this->service->saveSettings(array_merge($validated, [
            'auto_sending_enabled' => $request->boolean('auto_sending_enabled'),
            'pause_all_campaigns' => $request->boolean('pause_all_campaigns'),
            'clear_quota_pause' => $request->boolean('clear_quota_pause'),
        ]));

        return redirect()->route('admin.mail.campaigns.index', ['tab' => 'settings'])
            ->with('success', 'Email limits, batch scheduler, and Resend settings saved successfully.');
    }

    /**
     * Quick toggle to globally pause or resume all automated campaign sending.
     */
    public function togglePauseAll()
    {
        $settings = $this->service->getSettings();
        $newState = $settings['pause_all_campaigns'] ? '0' : '1';
        EmailSetting::setVal('pause_all_campaigns', $newState);

        $msg = $newState === '1'
            ? 'All automated bulk email campaigns have been globally PAUSED.'
            : 'Global pause lifted — active email campaigns will resume automatically.';

        return back()->with('success', $msg);
    }

    /**
     * Remove an email address from the suppression list (e.g. if user re-subscribed).
     */
    public function removeSuppression(int $id)
    {
        $sup = EmailSuppression::findOrFail($id);
        $email = $sup->email;
        $sup->delete();

        return redirect()->route('admin.mail.campaigns.index', ['tab' => 'delivery'])
            ->with('success', "Removed {$email} from the suppression list.");
    }
}

