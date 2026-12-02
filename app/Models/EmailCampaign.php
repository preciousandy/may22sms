<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailCampaign extends Model
{
    protected $fillable = [
        'uuid',
        'name',
        'subject',
        'body_html',
        'badge_text',
        'cta_text',
        'cta_url',
        'template_id',
        'audience_type',
        'selected_user_ids',
        'is_marketing',
        'status',
        'scheduled_at',
        'started_at',
        'completed_at',
        'paused_at',
        'daily_limit_override',
        'current_batch_number',
        'total_recipients',
        'sent_count',
        'delivered_count',
        'pending_count',
        'failed_count',
        'bounced_count',
        'complained_count',
        'skipped_count',
        'created_by',
    ];

    protected $casts = [
        'selected_user_ids' => 'array',
        'is_marketing' => 'boolean',
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'paused_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'template_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(EmailCampaignRecipient::class, 'email_campaign_id');
    }

    public function queueLogs(): HasMany
    {
        return $this->hasMany(EmailQueueLog::class, 'email_campaign_id');
    }

    public function progressPercent(): float
    {
        if ($this->total_recipients <= 0) {
            return 0.0;
        }
        $processed = $this->total_recipients - $this->pending_count;

        return round(min(100.0, max(0.0, ($processed / $this->total_recipients) * 100.0)), 1);
    }

    public function estimatedCompletionDate(int $effectiveDailyLimit): ?string
    {
        if ($this->pending_count <= 0 || in_array($this->status, ['completed', 'cancelled'], true)) {
            return null;
        }
        $limit = max(1, (int) ($this->daily_limit_override ?: $effectiveDailyLimit));
        $daysRemaining = (int) ceil($this->pending_count / $limit);

        return now()->addDays(max(0, $daysRemaining - 1))->format('M j, Y');
    }
}

