<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Preferences — {{ config('app.name', 'May22SMS') }}</title>
    <style>
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: #f3f4f6;
            color: #111827;
            display: flex;
            min-height: 100vh;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 18px;
            max-width: 480px;
            width: 100%;
            padding: 32px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
            text-align: center;
        }
        .badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 16px;
        }
        .badge-ok { background: #ecfdf5; color: #065f46; }
        .badge-err { background: #fef2f2; color: #991b1b; }
        h1 { font-size: 22px; margin: 0 0 10px; font-weight: 900; }
        p { font-size: 14px; color: #4b5563; line-height: 1.6; margin: 0 0 20px; }
        .email-pill {
            display: inline-block;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 8px 14px;
            font-weight: 700;
            font-size: 13px;
            margin-bottom: 20px;
            color: #0f766e;
        }
        .btn {
            display: inline-block;
            padding: 11px 20px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            border: none;
            cursor: pointer;
        }
        .btn-primary { background: #0d9488; color: #ffffff; }
        .btn-ghost { background: #f3f4f6; color: #374151; margin-left: 8px; }
    </style>
</head>
<body>
    <div class="card">
        @if(! $valid)
            <span class="badge badge-err">Invalid Link</span>
            <h1>Unsubscribe Link Invalid</h1>
            <p>This unsubscribe link is invalid or has been modified. If you need help updating your email preferences, please contact MAY22SMS support.</p>
            <a href="{{ url('/') }}" class="btn btn-primary">Return to May22SMS</a>
        @elseif($action === 'resubscribed')
            <span class="badge badge-ok">Subscribed</span>
            <h1>You Are Back on the List!</h1>
            <div class="email-pill">{{ $email }}</div>
            <p>You have successfully re-subscribed to MAY22SMS promotional updates, announcements, and special offers.</p>
            <a href="{{ url('/dashboard') }}" class="btn btn-primary">Go to Dashboard</a>
        @else
            <span class="badge badge-ok">Unsubscribed</span>
            <h1>You’ve Been Unsubscribed</h1>
            <div class="email-pill">{{ $email }}</div>
            <p>You will no longer receive promotional or newsletter campaigns from <strong>MAY22SMS</strong>. Important transactional account and security emails (such as OTPs and order receipts) are unaffected.</p>
            <form method="POST" action="{{ route('email.unsubscribe', $token) }}" style="display:inline-block;">
                @csrf
                <input type="hidden" name="action" value="resubscribe">
                <button type="submit" class="btn btn-ghost">Undo / Re-subscribe</button>
            </form>
            <a href="{{ url('/') }}" class="btn btn-primary">Visit May22SMS</a>
        @endif
    </div>
</body>
</html>

