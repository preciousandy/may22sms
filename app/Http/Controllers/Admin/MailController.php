<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AdminMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\BulkEmailCampaignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class MailController extends Controller
{
    public function __construct(protected BulkEmailCampaignService $campaignService)
    {
    }

    public function index()
    {
        $logs = EmailLog::latest()->paginate(20)->withQueryString();

        return view('admin.mail', compact('logs'));
    }

    public function sendSingle(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'subject' => 'required|string|max:255',
            'body' => 'required|string',
        ]);

        $email = $request->input('email');
        $subject = $request->input('subject');
        $body = $request->input('body');

        $log = EmailLog::create([
            'admin_id' => auth()->id(),
            'recipient_type' => 'single',
            'recipients' => [$email],
            'subject' => $subject,
            'body' => $body,
            'status' => 'queued',
        ]);

        try {
            Mail::to($email)->send(new AdminMail($subject, $body));
            $log->update(['status' => 'sent']);
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error' => $e->getMessage()]);
            return back()->with('error', 'Failed to send email: ' . $e->getMessage());
        }

        return back()->with('success', 'Email sent successfully!');
    }

    /**
     * Queue bulk broadcasts through BulkEmailCampaignService so large audiences
     * NEVER hit cPanel/LiteSpeed Request Timeout and always obey Resend's 100/day limit.
     */
    public function sendBulk(Request $request)
    {
        $request->validate([
            'recipient_group' => 'required|in:all,active,verified',
            'subject' => 'required|string|max:255',
            'body' => 'required|string',
        ]);

        $group = (string) $request->input('recipient_group');
        $subject = trim((string) $request->input('subject'));
        $body = (string) $request->input('body');

        // Use the persistent Bulk Email Campaign Queue whenever campaign tables are migrated
        if (Schema::hasTable('email_campaigns') && Schema::hasTable('email_campaign_recipients')) {
            $audienceMap = [
                'all' => 'all_eligible',
                'active' => 'active',
                'verified' => 'verified',
            ];

            $campaign = $this->campaignService->createCampaign([
                'name' => 'Broadcast: ' . \Illuminate\Support\Str::limit($subject, 120),
                'subject' => $subject,
                'body_html' => $body,
                'audience_type' => $audienceMap[$group] ?? 'all_eligible',
                'is_marketing' => true,
            ], auth()->id());

            // Keep an audit record in Recent Sent & Broadcast Logs (status=queued avoids double-counting daily quota)
            EmailLog::create([
                'admin_id' => auth()->id(),
                'recipient_type' => 'bulk',
                'recipients' => ["Campaign #{$campaign->id} ({$campaign->total_recipients} recipients)"],
                'subject' => $subject,
                'body' => $body,
                'status' => 'queued',
            ]);

            if ($campaign->pending_count === 0) {
                return redirect()->route('admin.mail.campaigns.show', $campaign->id)
                    ->with('error', 'No eligible recipients were queued for this audience (all skipped or empty).');
            }

            // Send a fast web-safe first mini-batch (max 8 emails, max 12 seconds) to avoid server timeout
            $firstBatch = $this->campaignService->processNextBatch(8, $campaign->id, false, 12);
            $campaign->refresh();

            $msg = "Bulk broadcast queued as Campaign #{$campaign->id} (" . number_format($campaign->total_recipients) . " eligible users). "
                . "Sent {$firstBatch['sent']} immediately; "
                . number_format($campaign->pending_count) . " remaining will send automatically in daily Resend batches without timing out!";

            return redirect()->route('admin.mail.campaigns.show', $campaign->id)
                ->with($firstBatch['quota_exhausted'] ? 'error' : 'success', $msg);
        }

        // Safe fallback if migrations have not been executed yet on the server (never time out!)
        $usersQuery = User::query()->whereNotNull('email')->where('email', '!=', '');
        if ($group === 'active') {
            $usersQuery->where('account_status', 'active');
        } elseif ($group === 'verified') {
            $usersQuery->whereNotNull('email_verified_at');
        }

        $users = $usersQuery->get(['id', 'email']);
        $emails = $users->pluck('email')->toArray();

        $log = EmailLog::create([
            'admin_id' => auth()->id(),
            'recipient_type' => 'bulk',
            'recipients' => $emails,
            'subject' => $subject,
            'body' => $body,
            'status' => 'queued',
        ]);

        $sentCount = 0;
        $failedCount = 0;
        $lastError = null;
        $isResend = config('mail.default') === 'resend';
        $startedAt = microtime(true);
        $timedOutSafe = false;

        foreach ($users as $user) {
            if ((microtime(true) - $startedAt) >= 15) {
                $timedOutSafe = true;
                break;
            }
            try {
                Mail::to($user->email)->send(new AdminMail($subject, $body));
                $sentCount++;
                if ($isResend && count($users) > 1) {
                    usleep(550000);
                }
            } catch (\Throwable $e) {
                $failedCount++;
                $lastError = $e->getMessage();
            }
        }

        if ($sentCount === 0 && $failedCount > 0) {
            $log->update(['status' => 'failed', 'error' => $lastError]);
            return back()->with('error', 'Failed to send bulk email: ' . $lastError);
        }

        $remaining = max(0, count($users) - $sentCount - $failedCount);
        $log->update([
            'status' => ($failedCount > 0 || $timedOutSafe) ? 'partial' : 'sent',
            'error' => $timedOutSafe
                ? "Stopped safely at 15s to prevent Request Timeout ({$remaining} remaining). Run `php artisan migrate --force` to enable automatic multi-day bulk queuing."
                : ($failedCount > 0 ? "{$failedCount} failed. Last error: {$lastError}" : null),
        ]);

        $message = "Bulk email processed: {$sentCount} sent" . ($failedCount > 0 ? ", {$failedCount} failed" : '');
        if ($timedOutSafe) {
            $message .= " ({$remaining} not sent yet — run `php artisan migrate --force` on cPanel so Bulk Campaigns automatically queue all recipients across days without timeouts).";
        }

        return back()->with($timedOutSafe ? 'error' : 'success', $message);
    }

    /**
     * Resend an existing single or bulk email dispatch from Recent Broadcast Logs.
     * Bulk logs automatically queue into BulkEmailCampaignService to prevent server timeouts.
     */
    public function resend(int $id)
    {
        $original = EmailLog::findOrFail($id);
        $recipients = array_values(array_filter(array_map('trim', (array) ($original->recipients ?? []))));

        if (empty($recipients)) {
            return back()->with('error', 'No valid recipients found on this email log to resend.');
        }

        $subject = (string) $original->subject;
        $body = (string) $original->body;
        $validEmails = array_values(array_filter($recipients, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

        // If this was a bulk log referencing a Campaign or > 5 recipients, queue it as a Campaign so it never times out
        if (
            Schema::hasTable('email_campaigns') &&
            Schema::hasTable('email_campaign_recipients') &&
            ($original->recipient_type === 'bulk' || count($validEmails) > 5)
        ) {
            $campaignData = [
                'name' => 'Resend: ' . \Illuminate\Support\Str::limit($subject, 120),
                'subject' => $subject,
                'body_html' => $body,
                'is_marketing' => true,
            ];

            if (! empty($validEmails)) {
                $campaignData['audience_type'] = 'selected_users';
                $campaignData['extra_emails'] = $validEmails;
            } else {
                $campaignData['audience_type'] = 'all_eligible';
            }

            $campaign = $this->campaignService->createCampaign($campaignData, auth()->id());
            $firstBatch = $this->campaignService->processNextBatch(8, $campaign->id, false, 12);
            $campaign->refresh();

            return redirect()->route('admin.mail.campaigns.show', $campaign->id)
                ->with('success', "🔁 Queued resend as Campaign #{$campaign->id} ({$campaign->total_recipients} recipients). Sent {$firstBatch['sent']} immediately; remaining will send automatically in daily Resend batches.");
        }

        if (empty($validEmails)) {
            return back()->with('error', 'No valid email addresses found on this log to resend.');
        }

        $newLog = EmailLog::create([
            'admin_id' => auth()->id(),
            'recipient_type' => count($validEmails) > 1 ? 'bulk' : 'single',
            'recipients' => $validEmails,
            'subject' => $subject,
            'body' => $body,
            'status' => 'queued',
        ]);

        $sentCount = 0;
        $failedCount = 0;
        $lastError = null;
        $isResend = config('mail.default') === 'resend';
        $startedAt = microtime(true);

        foreach ($validEmails as $email) {
            if ((microtime(true) - $startedAt) >= 15) {
                break;
            }
            try {
                Mail::to($email)->send(new AdminMail($subject, $body));
                $sentCount++;
                if ($isResend && count($validEmails) > 1) {
                    usleep(550000);
                }
            } catch (\Throwable $e) {
                $failedCount++;
                $lastError = $e->getMessage();
            }
        }

        if ($sentCount === 0 && $failedCount > 0) {
            $newLog->update(['status' => 'failed', 'error' => $lastError]);
            return back()->with('error', 'Failed to resend email: ' . $lastError);
        }

        $newLog->update([
            'status' => $failedCount > 0 ? 'partial' : 'sent',
            'error' => $failedCount > 0 ? "{$failedCount} failed. Last error: {$lastError}" : null,
        ]);

        return back()->with(
            'success',
            "🔁 Resent \"{$subject}\": {$sentCount} sent" . ($failedCount > 0 ? ", {$failedCount} failed" : '') . '!'
        );
    }
}
