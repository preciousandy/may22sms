<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailQueueLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'email_campaign_id',
        'email_campaign_recipient_id',
        'batch_number',
        'event_type',
        'message',
        'context',
        'created_at',
    ];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];
}

