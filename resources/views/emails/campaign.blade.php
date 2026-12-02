@extends('emails.layouts.default')

@section('title', $campaignSubject)

@section('preheader', \Illuminate\Support\Str::limit(strip_tags($renderedBodyHtml), 130))

@section('badge')
<span style="display: inline-block; padding: 5px 12px; font-size: 11px; font-weight: 700; color: #0d9488; background-color: #f0fdfa; border: 1px solid #ccfbf1; border-radius: 9999px; letter-spacing: 0.3px; text-transform: uppercase;">
    {{ $badgeText ?: '📢 MAY22SMS Announcement' }}
</span>
@endsection

@section('greeting')
{{ $campaignSubject }}
@endsection

@section('content')
<div style="font-size: 15px; color: #334155; line-height: 1.8; margin-bottom: 26px;">
    {!! $renderedBodyHtml !!}
</div>

@if(!empty($isMarketing) && !empty($unsubscribeUrl))
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; margin: 24px 0 8px 0;">
    <tr>
        <td style="padding: 14px 18px; text-align: center;">
            <div style="font-size: 12px; color: #64748b; line-height: 1.6;">
                You are receiving this promotional email as a registered <strong>{{ $siteName ?? 'May22SMS' }}</strong> user.
                Don't want to receive marketing announcements anymore?
                <a href="{{ $unsubscribeUrl }}" target="_blank" style="color: #0d9488; font-weight: 700; text-decoration: underline;">Unsubscribe in 1 click</a>.
            </div>
        </td>
    </tr>
</table>
@endif
@endsection

@section('button')
@php
    $btnUrl = !empty($ctaUrl) ? $ctaUrl : (($emailPublicUrl ?? 'https://may22sim.com') . '/dashboard');
    $btnText = !empty($ctaText) ? $ctaText : 'Open MAY22SMS Dashboard →';
@endphp
<a href="{{ $btnUrl }}" target="_blank" class="cta-button" style="display: inline-block; background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%); color: #ffffff; text-decoration: none; padding: 14px 34px; border-radius: 10px; font-weight: 700; font-size: 15px; box-shadow: 0 4px 14px rgba(13, 148, 136, 0.35); letter-spacing: 0.2px;">
    {{ $btnText }}
</a>
@endsection

