<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ResendTransportTest extends TestCase
{
    public function test_it_sends_email_via_resend_api(): void
    {
        config()->set('services.resend.key', 're_test_key_123');
        config()->set('mail.default', 'resend');
        config()->set('mail.from.address', 'info@may22sim.com');
        config()->set('mail.from.name', 'May22SMS');

        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 're_msg_001'], 200),
        ]);

        Mail::raw('Hello from May22SMS Resend test!', function ($msg) {
            $msg->to('user@example.com')
                ->subject('Welcome to May22SMS');
        });

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer re_test_key_123')
                && $data['from'] === 'May22SMS <info@may22sim.com>'
                && $data['to'] === ['user@example.com']
                && $data['subject'] === 'Welcome to May22SMS'
                && str_contains((string) ($data['text'] ?? ''), 'Hello from May22SMS Resend test!');
        });
    }

    public function test_it_throws_clear_transport_exception_when_resend_returns_error(): void
    {
        config()->set('services.resend.key', 're_test_key_123');
        config()->set('mail.default', 'resend');
        config()->set('mail.from.address', 'info@may22sim.com');

        Http::fake([
            'https://api.resend.com/emails' => Http::response([
                'statusCode' => 403,
                'message' => 'The may22sim.com domain is not verified.',
            ], 403),
        ]);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('The may22sim.com domain is not verified.');

        Mail::raw('Test', function ($msg) {
            $msg->to('user@example.com')->subject('Test');
        });
    }
}

