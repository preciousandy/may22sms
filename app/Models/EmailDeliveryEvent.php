<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailDeliveryEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'resend_event_id',
        'resend_email_id',
        'email_campaign_id',
        'email_campaign_recipient_id',
        'event_type',
        'recipient_email',
        'payload',
        'event_at',
        'created_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'event_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}

