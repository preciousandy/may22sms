<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'category',
        'subject',
        'body_html',
        'badge_text',
        'cta_text',
        'cta_url',
        'is_system_default',
        'created_by',
    ];

    protected $casts = [
        'is_system_default' => 'boolean',
    ];
}

