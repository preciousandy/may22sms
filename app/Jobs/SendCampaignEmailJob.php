<?php

namespace App\Jobs;

use App\Models\EmailCampaignRecipient;
use App\Services\BulkEmailCampaignService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendCampaignEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public int $recipientId;

    public int $batchNumber;

    public function __construct(int $recipientId, int $batchNumber = 0)
    {
        $this->recipientId = $recipientId;
        $this->batchNumber = $batchNumber;
    }

    public function handle(BulkEmailCampaignService $service): void
    {
        $recipient = EmailCampaignRecipient::with('campaign')->find($this->recipientId);
        if (! $recipient || ! $recipient->campaign) {
            return;
        }

        $service->deliverSingleRecipient($recipient, $this->batchNumber);
        $service->refreshCampaignStats($recipient->campaign);
    }
}

