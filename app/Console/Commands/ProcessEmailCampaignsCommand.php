<?php

namespace App\Console\Commands;

use App\Services\BulkEmailCampaignService;
use Illuminate\Console\Command;

class ProcessEmailCampaignsCommand extends Command
{
    protected $signature = 'mail:process-campaigns {--limit= : Optional max emails to send in this run} {--campaign= : Optional single campaign ID} {--queue : Dispatch recipients onto the database queue instead of direct batch send}';

    protected $description = 'Automatically process pending Bulk Email Campaigns in daily Resend-safe batches';

    public function handle(BulkEmailCampaignService $service): int
    {
        $settings = $service->getSettings();
        if (! $settings['auto_sending_enabled'] && ! $this->option('limit')) {
            $this->info('Automatic campaign sending is disabled in Admin Email Settings.');
            return self::SUCCESS;
        }

        $limit = $this->option('limit') !== null ? (int) $this->option('limit') : null;
        $campaignId = $this->option('campaign') !== null ? (int) $this->option('campaign') : null;
        $useQueue = (bool) $this->option('queue');

        $result = $service->processNextBatch($limit, $campaignId, $useQueue);

        $this->info($result['message']);
        $this->line(sprintf(
            'Processed: %d | Sent: %d | Queued: %d | Failed: %d | Quota Exhausted: %s',
            $result['processed'],
            $result['sent'],
            $result['queued'],
            $result['failed'],
            $result['quota_exhausted'] ? 'YES' : 'NO'
        ));

        return self::SUCCESS;
    }
}

