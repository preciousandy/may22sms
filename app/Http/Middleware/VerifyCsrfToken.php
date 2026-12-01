<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'api/paymentpoint/webhook',
        'api/strollwallet/webhook',
        'api/nowpayments/ipn',
        'api/pocketfi/webhook',
        'api/monietude/webhook',
        'api/webhooks/quidax',
        'webhooks/quidax',
        'api/webhooks/resend',
        'webhooks/resend',
    ];
}
