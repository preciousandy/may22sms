<?php

namespace App\Http\Controllers;

use App\Models\EmailSuppression;
use App\Services\BulkEmailCampaignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ResendWebhookController extends Controller
{
    public function __construct(protected BulkEmailCampaignService $service)
    {
    }

    /**
     * Handle incoming Resend webhook delivery events:
     * email.sent, email.delivered, email.bounced, email.complained, email.failed.
     */
    public function handle(Request $request)
    {
        $rawBody = (string) $request->getContent();
        $svixId = (string) $request->header('svix-id', '');
        $svixTimestamp = (string) $request->header('svix-timestamp', '');
        $svixSignature = (string) $request->header('svix-signature', '');

        // Verify Svix HMAC-SHA256 webhook signature if a signing secret is configured
        $settings = $this->service->getSettings();
        $secret = trim((string) ($settings['resend_webhook_secret'] ?: env('RESEND_WEBHOOK_SECRET', '')));

        if ($secret !== '') {
            if (! $this->verifySvixSignature($secret, $svixId, $svixTimestamp, $rawBody, $svixSignature)) {
                Log::warning('Resend webhook signature verification failed.', ['svix_id' => $svixId]);
                return response()->json(['error' => 'Invalid webhook signature'], 401);
            }
        }

        $payload = $request->json()->all();
        if (empty($payload)) {
            $decoded = json_decode($rawBody, true);
            $payload = is_array($decoded) ? $decoded : [];
        }

        if (empty($payload['type'])) {
            return response()->json(['error' => 'Missing event type'], 400);
        }

        $result = $this->service->handleResendWebhook($payload, $svixId !== '' ? $svixId : null);

        return response()->json([
            'ok' => true,
            'result' => $result,
        ]);
    }

    /**
     * Public 1-click unsubscribe endpoint for marketing email campaigns.
     */
    public function unsubscribe(Request $request, string $token)
    {
        $email = $this->service->verifyUnsubscribeToken($token);
        if (! $email) {
            return response()->view('emails.unsubscribe', [
                'valid' => false,
                'email' => null,
                'action' => 'invalid',
                'token' => $token,
            ], 400);
        }

        if ($request->isMethod('post') && $request->input('action') === 'resubscribe') {
            EmailSuppression::where('email', $email)->where('reason', 'unsubscribed')->delete();

            return view('emails.unsubscribe', [
                'valid' => true,
                'email' => $email,
                'action' => 'resubscribed',
                'token' => $token,
            ]);
        }

        $this->service->suppressEmail($email, 'unsubscribed');

        return view('emails.unsubscribe', [
            'valid' => true,
            'email' => $email,
            'action' => 'unsubscribed',
            'token' => $token,
        ]);
    }

    /**
     * Verify Resend / Svix HMAC-SHA256 webhook signature (standard whsec_ format).
     */
    protected function verifySvixSignature(string $secret, string $svixId, string $svixTimestamp, string $payload, string $signatureHeader): bool
    {
        if ($svixId === '' || $svixTimestamp === '' || $signatureHeader === '') {
            return false;
        }

        // Prevent replay attacks older than 5 minutes
        if (ctype_digit($svixTimestamp) && abs(time() - (int) $svixTimestamp) > 300) {
            return false;
        }

        $cleanSecret = str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret;
        $secretBytes = base64_decode($cleanSecret, true);
        if ($secretBytes === false) {
            $secretBytes = $secret;
        }

        $signedContent = "{$svixId}.{$svixTimestamp}.{$payload}";
        $expectedSig = base64_encode(hash_hmac('sha256', $signedContent, $secretBytes, true));

        // Header may contain multiple space-separated versioned signatures: "v1,<b64> v1,<b64>"
        foreach (preg_split('/\s+/', trim($signatureHeader)) ?: [] as $part) {
            $pieces = explode(',', $part, 2);
            if (count($pieces) === 2 && $pieces[0] === 'v1' && hash_equals($expectedSig, $pieces[1])) {
                return true;
            }
        }

        return false;
    }
}

