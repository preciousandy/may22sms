<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailCampaignRecipient extends Model
{
    protected $fillable = [
        'email_campaign_id',
        'user_id',
        'email',
        'name',
        'status',
        'resend_email_id',
        'batch_number',
        'attempts',
        'is_permanent_failure',
        'next_retry_at',
        'sent_at',
        'delivered_at',
        'failed_at',
        'last_error',
    ];

    protected $casts = [
        'is_permanent_failure' => 'boolean',
        'next_retry_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class, 'email_campaign_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

