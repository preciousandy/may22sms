@extends('layouts.admin')

@section('admin_content')
@push('header_title')
    Bulk Email Campaigns &amp; Resend Queue
@endpush

<style>
    .bulk-kpi-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 1rem;
    }
    @media (min-width: 640px) {
        .bulk-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .bulk-kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (min-width: 1280px) {
        .bulk-kpi-grid { grid-template-columns: repeat(6, minmax(0, 1fr)); }
    }
    .bulk-two-col {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 1.25rem;
    }
    @media (min-width: 1024px) {
        .bulk-two-col { grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); }
    }
    .bulk-settings-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 1.25rem;
    }
    @media (min-width: 1024px) {
        .bulk-settings-grid { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); }
    }
</style>

@php
    $templatesJson = $templates->map(fn ($t) => [
        'id' => $t->id,
        'name' => $t->name,
        'category' => $t->category,
        'badge_text' => $t->badge_text,
        'subject' => $t->subject,
        'body_html' => $t->body_html,
        'cta_text' => $t->cta_text,
        'cta_url' => $t->cta_url,
    ])->values();
@endphp

<div x-data="bulkEmailDashboard(@js($activeTab), @js($templatesJson))" class="space-y-6">

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-4 rounded-2xl shadow-sm flex items-center gap-3">
            <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="font-bold text-sm">{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-4 rounded-2xl shadow-sm flex items-center gap-3">
            <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="font-bold text-sm">{{ session('error') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-4 rounded-2xl shadow-sm">
            <p class="font-black text-xs uppercase tracking-wider mb-1">Please fix the following errors:</p>
            <ul class="list-disc pl-5 text-xs font-semibold space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($quota['pause_all_campaigns'])
        <div class="bg-amber-50 border border-amber-300 text-amber-900 px-5 py-3.5 rounded-2xl shadow-sm flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs font-extrabold">
                ⚠️ Global Pause is ACTIVE — automatic daily batch sending is paused until you resume.
            </div>
            <form method="POST" action="{{ route('admin.mail.campaigns.toggle-pause-all') }}">
                @csrf
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-black uppercase tracking-wider cursor-pointer">
                    Resume All Campaigns
                </button>
            </form>
        </div>
    @elseif($quota['quota_paused_active'])
        <div class="bg-rose-50 border border-rose-300 text-rose-900 px-5 py-3.5 rounded-2xl shadow-sm flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs font-extrabold">
                🛑 Resend provider quota limit was reached — automatic sending is paused until <strong>{{ $quota['quota_paused_until'] }}</strong> and will resume automatically.
            </div>
            <a href="{{ route('admin.mail.campaigns.index', ['tab' => 'settings']) }}" class="px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-black">Review Quota Settings</a>
        </div>
    @endif

    <!-- Header & Primary Actions -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-xl font-black text-gray-900">Bulk Email Campaigns &amp; Daily Batch Queue</h2>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider {{ $resendStatus['connected'] ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-rose-100 text-rose-800 border border-rose-200' }}">
                    Resend: {{ $resendStatus['status_label'] }}
                </span>
            </div>
            <p class="text-xs font-semibold text-gray-500 mt-1">
                Compose once for all MAY22SMS users — automatically sends up to your daily Resend allowance ({{ number_format($quota['daily_limit']) }}/day) and continues the next day until 100% complete.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ url('/admin/mail') }}" class="px-3.5 py-2 rounded-xl bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-xs font-extrabold transition">
                ← Quick Mail Sender
            </a>

            <form method="POST" action="{{ route('admin.mail.campaigns.toggle-pause-all') }}">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-black uppercase tracking-wider transition cursor-pointer {{ $quota['pause_all_campaigns'] ? 'bg-emerald-600 hover:bg-emerald-700 text-white border-emerald-600' : 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200' }}">
                    {{ $quota['pause_all_campaigns'] ? '▶ Resume All' : '⏸ Pause All' }}
                </button>
            </form>

            <form method="POST" action="{{ route('admin.mail.campaigns.process-batch') }}">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-gray-900 hover:bg-gray-800 text-white text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer">
                    ⚡ Process Batch Now
                </button>
            </form>

            <button type="button" @click="setTab('create')" class="px-4 py-2 rounded-xl bg-[#0d9488] hover:bg-[#0f766e] text-white text-xs font-black uppercase tracking-wider transition shadow-md cursor-pointer">
                + New Campaign
            </button>
        </div>
    </div>

    <!-- 6-Card Email Management KPI Overview -->
    <div class="bulk-kpi-grid">
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-gray-400">Resend Provider</span>
                <a href="{{ route('admin.mail.campaigns.index', ['tab' => $activeTab, 'refresh_resend' => 1]) }}" class="text-[10px] font-bold text-teal-600 hover:underline">Refresh</a>
            </div>
            <div class="mt-2 flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full {{ $resendStatus['connected'] ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                <span class="text-sm font-black text-gray-900 truncate">{{ $resendStatus['connected'] ? 'Connected' : 'Disconnected' }}</span>
            </div>
            <p class="text-[11px] font-semibold text-gray-500 mt-1 truncate">
                From: {{ config('mail.from.address', 'info@may22sim.com') }}
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-gray-400">Sent Today / Limit</span>
            <div class="mt-1.5 flex items-baseline gap-1">
                <span class="text-2xl font-black text-gray-900">{{ number_format($quota['sent_today']) }}</span>
                <span class="text-xs font-bold text-gray-400">/ {{ number_format($quota['daily_limit']) }}</span>
            </div>
            <div class="w-full bg-gray-100 h-1.5 rounded-full mt-2 overflow-hidden">
                @php $dailyPct = $quota['daily_limit'] > 0 ? min(100, round(($quota['sent_today'] / $quota['daily_limit']) * 100)) : 0; @endphp
                <div class="h-full rounded-full {{ $dailyPct >= 90 ? 'bg-rose-500' : 'bg-teal-500' }}" style="width: {{ $dailyPct }}%;"></div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-gray-400">Remaining Today</span>
            <div class="mt-1.5 text-2xl font-black {{ $quota['remaining_today'] > 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                {{ number_format($quota['remaining_today']) }}
            </div>
            <p class="text-[11px] font-semibold text-gray-500 mt-1">
                Month: {{ number_format($quota['sent_month']) }} / {{ number_format($quota['monthly_limit']) }}
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-gray-400">Pending in Queue</span>
            <div class="mt-1.5 text-2xl font-black text-amber-600">{{ number_format($quota['total_pending_emails']) }}</div>
            <p class="text-[11px] font-semibold text-gray-500 mt-1">
                Auto-send: {{ $quota['auto_sending_enabled'] ? 'Enabled' : 'Disabled' }}
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-gray-400">Active Campaigns</span>
            <div class="mt-1.5 text-2xl font-black text-indigo-600">{{ number_format($quota['active_campaigns_count']) }}</div>
            <p class="text-[11px] font-semibold text-gray-500 mt-1">
                Window: {{ sprintf('%02d:00–%02d:59', $settings['sending_start_hour'], $settings['sending_end_hour']) }}
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-gray-400">Failed / Bounced</span>
            <div class="mt-1.5 text-2xl font-black text-rose-600">{{ number_format($quota['total_failed_emails']) }}</div>
            <p class="text-[11px] font-semibold text-gray-500 mt-1">
                Suppressed: {{ number_format($audienceCounts['suppressed']) }}
            </p>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-2 flex flex-wrap gap-1.5">
        <button type="button" @click="setTab('campaigns')"
                :class="tab === 'campaigns' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition cursor-pointer">
            📊 Campaigns &amp; Progress ({{ $campaigns->total() }})
        </button>
        <button type="button" @click="setTab('create')"
                :class="tab === 'create' ? 'bg-[#0d9488] text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition cursor-pointer">
            ✉️ Create Campaign
        </button>
        <button type="button" @click="setTab('templates')"
                :class="tab === 'templates' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition cursor-pointer">
            🎨 Email Templates ({{ $templates->count() }})
        </button>
        <button type="button" @click="setTab('settings')"
                :class="tab === 'settings' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition cursor-pointer">
            ⚙️ Daily Limits &amp; Resend Settings
        </button>
        <button type="button" @click="setTab('delivery')"
                :class="tab === 'delivery' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition cursor-pointer">
            📡 Webhooks, Logs &amp; Suppressions
        </button>
    </div>

    <!-- ==================== TAB 1: CAMPAIGNS & PROGRESS ==================== -->
    <div x-show="tab === 'campaigns'" x-cloak class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h3 class="text-base font-black text-gray-900">Campaign History &amp; Live Batch Progress</h3>
                <p class="text-[11px] font-semibold text-gray-500">Click any campaign to inspect per-recipient delivery status, retry failed emails, or download CSV reports.</p>
            </div>
            <span class="text-xs font-extrabold text-gray-500">{{ number_format($campaigns->total()) }} total campaign(s)</span>
        </div>

        @if($campaigns->count() === 0)
            <div class="p-10 text-center">
                <p class="text-sm font-black text-gray-800">No bulk email campaigns yet.</p>
                <p class="text-xs font-semibold text-gray-500 mt-1">Create your first campaign to automatically send across days within your 100/day Resend free limit.</p>
                <button type="button" @click="setTab('create')" class="mt-4 px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0f766e] text-white text-xs font-black uppercase tracking-wider cursor-pointer">
                    + Create First Campaign
                </button>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-5 py-3.5 text-left text-[11px] font-extrabold text-gray-500 uppercase tracking-wider">Campaign</th>
                            <th class="px-4 py-3.5 text-left text-[11px] font-extrabold text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-4 py-3.5 text-left text-[11px] font-extrabold text-gray-500 uppercase tracking-wider">Progress &amp; Batch</th>
                            <th class="px-4 py-3.5 text-left text-[11px] font-extrabold text-gray-500 uppercase tracking-wider">Delivery Breakdown</th>
                            <th class="px-4 py-3.5 text-left text-[11px] font-extrabold text-gray-500 uppercase tracking-wider">Est. Finish</th>
                            <th class="px-5 py-3.5 text-right text-[11px] font-extrabold text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        @foreach($campaigns as $camp)
                            @php
                                $pct = $camp->progressPercent();
                                $effLimit = $camp->daily_limit_override ?: $settings['daily_limit'];
                                $eta = $camp->estimatedCompletionDate($effLimit);
                                $badgeClasses = match($camp->status) {
                                    'sending' => 'bg-teal-100 text-teal-800',
                                    'completed' => 'bg-emerald-100 text-emerald-800',
                                    'scheduled' => 'bg-indigo-100 text-indigo-800',
                                    'quota_paused' => 'bg-amber-100 text-amber-900',
                                    'paused' => 'bg-gray-200 text-gray-700',
                                    'cancelled' => 'bg-rose-100 text-rose-800',
                                    default => 'bg-gray-100 text-gray-700',
                                };
                            @endphp
                            <tr class="hover:bg-gray-50/70 transition">
                                <td class="px-5 py-4 align-top">
                                    <a href="{{ route('admin.mail.campaigns.show', $camp->id) }}" class="text-sm font-black text-gray-900 hover:text-teal-700">
                                        {{ $camp->name }}
                                    </a>
                                    <p class="text-xs font-semibold text-gray-500 mt-0.5 truncate max-w-xs">{{ $camp->subject }}</p>
                                    <div class="mt-1 flex flex-wrap gap-1.5 text-[10px] font-bold text-gray-400">
                                        <span>Audience: {{ str_replace('_', ' ', strtoupper($camp->audience_type)) }}</span>
                                        <span>•</span>
                                        <span>{{ $camp->is_marketing ? 'Marketing' : 'Transactional/Notice' }}</span>
                                        <span>•</span>
                                        <span>{{ $camp->created_at->format('M d, Y H:i') }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-4 align-top whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider {{ $badgeClasses }}">
                                        {{ str_replace('_', ' ', $camp->status) }}
                                    </span>
                                    @if($camp->scheduled_at && $camp->status === 'scheduled')
                                        <p class="text-[10px] font-bold text-indigo-600 mt-1">{{ $camp->scheduled_at->format('M d, H:i') }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4 align-top min-w-[175px]">
                                    <div class="flex items-center justify-between text-xs font-black text-gray-800">
                                        <span>{{ $pct }}%</span>
                                        <span class="text-[10px] text-gray-500">Batch #{{ $camp->current_batch_number }}</span>
                                    </div>
                                    <div class="w-full bg-gray-100 h-2 rounded-full mt-1 overflow-hidden">
                                        <div class="h-full rounded-full {{ $camp->status === 'completed' ? 'bg-emerald-500' : 'bg-[#0d9488]' }}" style="width: {{ $pct }}%;"></div>
                                    </div>
                                    <p class="text-[10px] font-bold text-gray-500 mt-1">
                                        Total: {{ number_format($camp->total_recipients) }} • Cap: {{ number_format($effLimit) }}/day
                                    </p>
                                </td>
                                <td class="px-4 py-4 align-top">
                                    <div class="flex flex-wrap gap-1.5 text-[10px] font-black">
                                        <span class="px-2 py-0.5 rounded bg-teal-50 text-teal-800">Sent: {{ number_format($camp->sent_count) }}</span>
                                        <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800">Delivered: {{ number_format($camp->delivered_count) }}</span>
                                        <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800">Pending: {{ number_format($camp->pending_count) }}</span>
                                        @if($camp->failed_count > 0 || $camp->bounced_count > 0)
                                            <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-800">Fail/Bounce: {{ number_format($camp->failed_count + $camp->bounced_count) }}</span>
                                        @endif
                                        @if($camp->skipped_count > 0)
                                            <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-600">Skipped: {{ number_format($camp->skipped_count) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-4 align-top whitespace-nowrap text-xs font-bold text-gray-700">
                                    @if($camp->status === 'completed')
                                        <span class="text-emerald-700">{{ optional($camp->completed_at)->format('M d, Y') ?? 'Done' }}</span>
                                    @elseif($eta)
                                        <span>{{ $eta->format('M d, Y') }}</span>
                                        <p class="text-[10px] text-gray-400">{{ max(1, (int) ceil($camp->pending_count / max(1, $effLimit))) }} day(s) left</p>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 align-top text-right whitespace-nowrap">
                                    <div class="inline-flex flex-wrap justify-end gap-1.5">
                                        <a href="{{ route('admin.mail.campaigns.show', $camp->id) }}" class="px-2.5 py-1.5 rounded-lg bg-gray-900 hover:bg-gray-800 text-white text-[11px] font-black">
                                            Details
                                        </a>
                                        @if(in_array($camp->status, ['sending', 'scheduled', 'quota_paused'], true))
                                            <form method="POST" action="{{ route('admin.mail.campaigns.pause', $camp->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 text-[11px] font-black cursor-pointer">Pause</button>
                                            </form>
                                        @elseif(in_array($camp->status, ['paused', 'draft'], true))
                                            <form method="POST" action="{{ route('admin.mail.campaigns.resume', $camp->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-100 hover:bg-emerald-200 text-emerald-900 text-[11px] font-black cursor-pointer">Resume</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.mail.campaigns.duplicate', $camp->id) }}">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 text-[11px] font-black cursor-pointer">Duplicate</button>
                                        </form>
                                        <a href="{{ route('admin.mail.campaigns.export', $camp->id) }}" class="px-2.5 py-1.5 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-800 text-[11px] font-black">CSV</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4 border-t border-gray-100">
                {{ $campaigns->links() }}
            </div>
        @endif
    </div>

    <!-- ==================== TAB 2: CREATE CAMPAIGN ==================== -->
    <div x-show="tab === 'create'" x-cloak class="bulk-two-col">
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-gray-900">Compose Bulk Email Campaign</h3>
                    <p class="text-[11px] font-semibold text-gray-500">Supports personalization tokens: <code>@{{name}}</code>, <code>@{{first_name}}</code>, <code>@{{email}}</code>, <code>@{{site_name}}</code>.</p>
                </div>
                <button type="button" @click="openPreview()" class="px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-800 text-xs font-black cursor-pointer">
                    👁 Live Preview
                </button>
            </div>

            <form method="POST" action="{{ route('admin.mail.campaigns.store') }}" class="p-6 space-y-5">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Load Reusable Template (Optional)</label>
                        <select name="template_id" x-model="form.template_id" @change="applyTemplate()" class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                            <option value="">-- Start from blank or pick a template --</option>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id }}">{{ $tpl->name }} ({{ ucfirst(str_replace('_', ' ', $tpl->category)) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Campaign Name (Internal)</label>
                        <input type="text" name="name" x-model="form.name" required class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="e.g., MAY22SMS Christmas Announcement">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Email Subject Line</label>
                    <input type="text" name="subject" x-model="form.subject" required class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="e.g., Important Update for @{{name}} from MAY22SMS 🚀">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Top Badge Text</label>
                        <input type="text" name="badge_text" x-model="form.badge_text" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="📢 MAY22SMS Announcement">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">CTA Button Label</label>
                        <input type="text" name="cta_text" x-model="form.cta_text" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="Open Dashboard →">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">CTA Button URL</label>
                        <input type="url" name="cta_url" x-model="form.cta_url" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="https://may22sim.com/dashboard">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Email Content (HTML or Plain Text)</label>
                    <textarea name="body_html" x-model="form.body_html" required rows="9" class="w-full text-xs font-mono rounded-xl border border-gray-200 p-3.5" placeholder="<p>Hello <strong>@{{name}}</strong>,</p>&#10;<p>Thank you for being part of MAY22SMS.</p>"></textarea>
                    <p class="text-[11px] font-semibold text-gray-400 mt-1">Unsafe tags (&lt;script&gt;, &lt;iframe&gt;, inline event handlers) are automatically stripped for security.</p>
                </div>

                <!-- Target Audience -->
                <div class="p-4 rounded-2xl bg-gray-50 border border-gray-200 space-y-3">
                    <label class="block text-xs font-black text-gray-800 uppercase tracking-wider">Target Audience</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <label class="flex items-start gap-2.5 p-3 rounded-xl bg-white border cursor-pointer" :class="form.audience_type === 'all_eligible' ? 'border-teal-500 ring-1 ring-teal-500' : 'border-gray-200'">
                            <input type="radio" name="audience_type" value="all_eligible" x-model="form.audience_type" class="mt-0.5">
                            <div>
                                <span class="text-xs font-black text-gray-900">All Eligible Users</span>
                                <p class="text-[11px] font-semibold text-gray-500">{{ number_format($audienceCounts['all_eligible']) }} registered (non-blocked)</p>
                            </div>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl bg-white border cursor-pointer" :class="form.audience_type === 'active' ? 'border-teal-500 ring-1 ring-teal-500' : 'border-gray-200'">
                            <input type="radio" name="audience_type" value="active" x-model="form.audience_type" class="mt-0.5">
                            <div>
                                <span class="text-xs font-black text-gray-900">Active Accounts Only</span>
                                <p class="text-[11px] font-semibold text-gray-500">{{ number_format($audienceCounts['active']) }} active accounts</p>
                            </div>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl bg-white border cursor-pointer" :class="form.audience_type === 'verified' ? 'border-teal-500 ring-1 ring-teal-500' : 'border-gray-200'">
                            <input type="radio" name="audience_type" value="verified" x-model="form.audience_type" class="mt-0.5">
                            <div>
                                <span class="text-xs font-black text-gray-900">Email Verified Users</span>
                                <p class="text-[11px] font-semibold text-gray-500">{{ number_format($audienceCounts['verified']) }} verified emails</p>
                            </div>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl bg-white border cursor-pointer" :class="form.audience_type === 'selected_users' ? 'border-teal-500 ring-1 ring-teal-500' : 'border-gray-200'">
                            <input type="radio" name="audience_type" value="selected_users" x-model="form.audience_type" class="mt-0.5">
                            <div>
                                <span class="text-xs font-black text-gray-900">Selected Specific Users</span>
                                <p class="text-[11px] font-semibold text-gray-500">Pick users or test emails first</p>
                            </div>
                        </label>
                    </div>

                    <!-- Specific Users Picker -->
                    <div x-show="form.audience_type === 'selected_users'" x-cloak class="space-y-3 pt-2">
                        <input type="text" x-model="userFilter" placeholder="Filter users by name or email..." class="w-full text-xs font-semibold rounded-xl border border-gray-200 bg-white px-3 py-2">
                        <div class="max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-xl divide-y divide-gray-100">
                            @foreach($selectableUsers as $su)
                                <label x-show="userFilter === '' || '{{ strtolower(addslashes($su->name . ' ' . $su->email)) }}'.includes(userFilter.toLowerCase())"
                                       class="flex items-center justify-between px-3 py-2 text-xs hover:bg-gray-50 cursor-pointer">
                                    <span class="flex items-center gap-2 truncate">
                                        <input type="checkbox" name="selected_user_ids[]" value="{{ $su->id }}">
                                        <span class="font-bold text-gray-800">{{ $su->name }}</span>
                                        <span class="text-gray-500">({{ $su->email }})</span>
                                    </span>
                                    <span class="text-[10px] font-bold uppercase text-gray-400">{{ $su->account_status ?? 'active' }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div>
                            <label class="block text-[11px] font-extrabold text-gray-600 uppercase mb-1">Or Enter Extra Test Emails (comma or newline separated)</label>
                            <textarea name="extra_emails" rows="2" class="w-full text-xs font-semibold rounded-xl border border-gray-200 bg-white p-2.5" placeholder="test1@example.com, test2@example.com"></textarea>
                        </div>
                    </div>
                </div>

                <!-- Scheduling & Options -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Launch Mode</label>
                        <select name="launch_mode" x-model="form.launch_mode" class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                            <option value="send_now">Start Automatic Batch Sending Now</option>
                            <option value="schedule">Schedule for Specific Date/Time</option>
                            <option value="draft">Save as Draft Only</option>
                        </select>
                    </div>
                    <div x-show="form.launch_mode === 'schedule'" x-cloak>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Scheduled Start Time</label>
                        <input type="datetime-local" name="scheduled_at" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3 py-2.5">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Daily Cap Override (Optional)</label>
                        <input type="number" name="daily_limit_override" min="1" max="5000" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="Default: {{ $settings['daily_limit'] }}/day">
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-5 pt-1">
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-gray-700 cursor-pointer">
                        <input type="checkbox" name="is_marketing" value="1" x-model="form.is_marketing" checked>
                        <span>Marketing / Promotional Email (includes 1-click Unsubscribe link &amp; respects opt-outs)</span>
                    </label>
                    <label x-show="form.launch_mode === 'send_now'" class="inline-flex items-center gap-2 text-xs font-bold text-teal-800 cursor-pointer">
                        <input type="checkbox" name="send_first_batch_now" value="1" checked>
                        <span>Send first mini-batch immediately (up to {{ min(8, $settings['max_batch_size']) }} emails right away; remaining sent automatically without timeout)</span>
                    </label>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 pt-3 border-t border-gray-100">
                    <button type="button" @click="openPreview()" class="px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-black uppercase tracking-wider cursor-pointer">
                        👁 Preview Email
                    </button>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0f766e] text-white text-xs font-black uppercase tracking-wider shadow-md cursor-pointer">
                        🚀 Create &amp; Queue Campaign
                    </button>
                </div>
            </form>
        </div>

        <!-- Right Side Helper: Automatic Daily Batch Calculator -->
        <div class="space-y-4">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-3">
                <h4 class="text-sm font-black text-gray-900">📅 Automatic Multi-Day Delivery Plan</h4>
                <p class="text-xs font-semibold text-gray-600 leading-relaxed">
                    You never need to manually split or restart campaigns each day. Once created:
                </p>
                <ul class="text-xs font-semibold text-gray-600 space-y-2 list-disc pl-4">
                    <li><strong>Day 1:</strong> Sends up to your remaining daily Resend allowance (<strong>{{ number_format($quota['remaining_today']) }}</strong> remaining today out of {{ number_format($quota['daily_limit']) }}).</li>
                    <li><strong>Day 2+:</strong> Laravel's scheduler automatically wakes up and sends the next <strong>{{ number_format($quota['daily_limit']) }}</strong> recipients in paced batches of {{ $settings['max_batch_size'] }}.</li>
                    <li><strong>Zero Duplicates:</strong> Atomic row locking + unique Resend <code>Idempotency-Key</code> prevents double-sending even on server restarts.</li>
                    <li><strong>Smart Protection:</strong> Bounced, complained, invalid, and unsubscribed recipients are automatically skipped.</li>
                </ul>
                <div class="p-3.5 rounded-xl bg-teal-50 border border-teal-100 text-xs font-bold text-teal-900">
                    💡 <strong>Best Practice:</strong> Test your new campaign on <strong>Selected Specific Users</strong> (1–3 emails) first, verify inbox delivery, then duplicate and target <strong>All Eligible Users</strong>.
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-2">
                <h4 class="text-sm font-black text-gray-900">🧩 Personalization Tokens</h4>
                <div class="grid grid-cols-2 gap-2 text-xs font-mono">
                    <div class="p-2 rounded-lg bg-gray-50 border border-gray-200">@{{name}}</div>
                    <div class="p-2 rounded-lg bg-gray-50 border border-gray-200">@{{first_name}}</div>
                    <div class="p-2 rounded-lg bg-gray-50 border border-gray-200">@{{email}}</div>
                    <div class="p-2 rounded-lg bg-gray-50 border border-gray-200">@{{site_name}}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== TAB 3: REUSABLE TEMPLATES ==================== -->
    <div x-show="tab === 'templates'" x-cloak class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($templates as $tpl)
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between gap-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-teal-50 text-teal-800">{{ str_replace('_', ' ', $tpl->category) }}</span>
                            @if($tpl->is_system_default)
                                <span class="text-[10px] font-bold text-gray-400">Built-in</span>
                            @endif
                        </div>
                        <h4 class="text-sm font-black text-gray-900 mt-2">{{ $tpl->name }}</h4>
                        <p class="text-xs font-bold text-gray-600 mt-1">{{ $tpl->subject }}</p>
                        <p class="text-[11px] text-gray-500 mt-2 line-clamp-3">{{ \Illuminate\Support\Str::limit(strip_tags($tpl->body_html), 140) }}</p>
                    </div>
                    <div class="flex items-center gap-2 pt-3 border-t border-gray-100">
                        <button type="button" @click="useTemplateInComposer({{ $tpl->id }})" class="flex-1 px-3 py-2 rounded-xl bg-[#0d9488] hover:bg-[#0f766e] text-white text-[11px] font-black cursor-pointer">
                            Use in Campaign
                        </button>
                        <button type="button" @click="editTemplate({{ $tpl->id }})" class="px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 text-[11px] font-black cursor-pointer">
                            Edit
                        </button>
                        @if(! $tpl->is_system_default)
                            <form method="POST" action="{{ route('admin.mail.campaigns.templates.destroy', $tpl->id) }}" onsubmit="return confirm('Delete this template?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-black cursor-pointer">✕</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Create / Edit Template Form -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex items-center justify-between">
                <h3 class="text-base font-black text-gray-900" x-text="tplForm.template_id ? 'Edit Reusable Template' : 'Create New Reusable Email Template'"></h3>
                <button type="button" x-show="tplForm.template_id" @click="resetTplForm()" class="text-xs font-bold text-rose-600 hover:underline cursor-pointer">Cancel Edit</button>
            </div>
            <form method="POST" action="{{ route('admin.mail.campaigns.templates.store') }}" class="p-6 space-y-4">
                @csrf
                <input type="hidden" name="template_id" x-model="tplForm.template_id">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Template Name</label>
                        <input type="text" name="name" x-model="tplForm.name" required class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="e.g., Weekend Flash Sale">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Category</label>
                        <select name="category" x-model="tplForm.category" class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                            <option value="announcement">Announcement</option>
                            <option value="promotion">Promotional Campaign</option>
                            <option value="seasonal">Seasonal / Christmas Greeting</option>
                            <option value="new_service">New Service Launch</option>
                            <option value="account_update">Account Update</option>
                            <option value="appreciation">Customer Appreciation</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Badge Text</label>
                        <input type="text" name="badge_text" x-model="tplForm.badge_text" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="📢 MAY22SMS Update">
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="md:col-span-1">
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Subject</label>
                        <input type="text" name="subject" x-model="tplForm.subject" required class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">CTA Text</label>
                        <input type="text" name="cta_text" x-model="tplForm.cta_text" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="Open Dashboard →">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">CTA URL</label>
                        <input type="url" name="cta_url" x-model="tplForm.cta_url" class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="https://may22sim.com/dashboard">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">HTML Body</label>
                    <textarea name="body_html" x-model="tplForm.body_html" required rows="6" class="w-full text-xs font-mono rounded-xl border border-gray-200 p-3"></textarea>
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gray-900 hover:bg-gray-800 text-white text-xs font-black uppercase tracking-wider cursor-pointer">
                    Save Template
                </button>
            </form>
        </div>
    </div>

    <!-- ==================== TAB 4: DAILY LIMITS & RESEND SETTINGS ==================== -->
    <div x-show="tab === 'settings'" x-cloak class="bulk-settings-grid">
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80">
                <h3 class="text-base font-black text-gray-900">Daily Sending Limits &amp; Batch Controls</h3>
                <p class="text-[11px] font-semibold text-gray-500">Configured specifically to keep you safely within Resend's Free Plan (~100/day, ~3,000/month).</p>
            </div>
            <form method="POST" action="{{ route('admin.mail.campaigns.settings') }}" class="p-6 space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Daily Sending Limit</label>
                        <input type="number" name="daily_limit" value="{{ $settings['daily_limit'] }}" min="1" max="50000" required class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                        <p class="text-[10px] text-gray-500 mt-1">Default: 100 (set lower like 80–90 to reserve room for OTP/transactional emails).</p>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Monthly Sending Limit</label>
                        <input type="number" name="monthly_limit" value="{{ $settings['monthly_limit'] }}" min="1" max="1000000" required class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                        <p class="text-[10px] text-gray-500 mt-1">Resend free plan monthly cap is 3,000 emails.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Max Batch Size per Cron Run</label>
                        <input type="number" name="max_batch_size" value="{{ $settings['max_batch_size'] }}" min="1" max="100" required class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                        <p class="text-[10px] text-gray-500 mt-1">Recommended: 20–25 emails every 5 minutes.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Delay Between Emails (ms)</label>
                        <input type="number" name="sending_interval_ms" value="{{ $settings['sending_interval_ms'] }}" min="200" max="5000" required class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                        <p class="text-[10px] text-gray-500 mt-1">Resend allows 2 req/sec; 650ms prevents 429 rate limits.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Sending Window Start Hour (0–23)</label>
                        <input type="number" name="sending_start_hour" value="{{ $settings['sending_start_hour'] }}" min="0" max="23" required class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Sending Window End Hour (0–23)</label>
                        <input type="number" name="sending_end_hour" value="{{ $settings['sending_end_hour'] }}" min="0" max="23" required class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">External Resend Emails Sent Today</label>
                        <input type="number" name="external_sent_today" value="{{ $settings['external_sent_today'] }}" min="0" max="50000" class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5">
                        <p class="text-[10px] text-gray-500 mt-1">Account for emails sent outside MAY22SMS today (auto-resets daily).</p>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase mb-1">Resend Webhook Signing Secret (Optional)</label>
                        <input type="password" name="resend_webhook_secret" value="{{ $settings['resend_webhook_secret'] }}" autocomplete="off" class="w-full text-xs font-mono rounded-xl border border-gray-200 px-3.5 py-2.5" placeholder="whsec_...">
                        <p class="text-[10px] text-gray-500 mt-1">Paste signing secret from Resend → Webhooks to verify Svix signatures.</p>
                    </div>
                </div>

                <div class="space-y-2.5 pt-2 border-t border-gray-100">
                    <label class="flex items-center gap-2 text-xs font-bold text-gray-800 cursor-pointer">
                        <input type="checkbox" name="auto_sending_enabled" value="1" {{ $settings['auto_sending_enabled'] ? 'checked' : '' }}>
                        <span>Enable automatic daily batch sending via Laravel Scheduler</span>
                    </label>
                    <label class="flex items-center gap-2 text-xs font-bold text-amber-800 cursor-pointer">
                        <input type="checkbox" name="pause_all_campaigns" value="1" {{ $settings['pause_all_campaigns'] ? 'checked' : '' }}>
                        <span>Globally pause all email campaigns</span>
                    </label>
                    @if($quota['quota_paused_active'])
                        <label class="flex items-center gap-2 text-xs font-bold text-rose-700 cursor-pointer">
                            <input type="checkbox" name="clear_quota_pause" value="1">
                            <span>Clear active Resend quota pause (currently paused until {{ $quota['quota_paused_until'] }})</span>
                        </label>
                    @endif
                </div>

                <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0f766e] text-white text-xs font-black uppercase tracking-wider shadow-sm cursor-pointer">
                    Save Email Settings
                </button>
            </form>
        </div>

        <!-- Right Card: cPanel Cron & Resend Webhook Setup Guide -->
        <div class="space-y-4">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-3">
                <h4 class="text-sm font-black text-gray-900">⏱️ cPanel Automatic Cron Job Setup</h4>
                <p class="text-xs font-semibold text-gray-600">
                    Add this 1-minute Cron Job in <strong>cPanel → Cron Jobs</strong> (Common Settings: <em>Once Per Minute</em>) so MAY22SMS automatically sends your daily batches every day without manual clicks:
                </p>
                <div class="p-3 rounded-xl bg-gray-900 text-emerald-300 font-mono text-[11px] break-all">
                    * * * * * cd /home/YOUR_CPANEL_USER/may22sim.com &amp;&amp; /usr/local/bin/php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1
                </div>
                <p class="text-[11px] text-gray-500">
                    The scheduler automatically runs <code>php artisan mail:process-campaigns</code> every 5 minutes, checks your daily Resend allowance, and stops cleanly when today's limit is reached.
                </p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-3">
                <h4 class="text-sm font-black text-gray-900">📡 Resend Webhook URL (Real Delivery Tracking)</h4>
                <p class="text-xs font-semibold text-gray-600">
                    In your <strong>Resend Dashboard → Webhooks → Add Webhook</strong>, add this endpoint and enable <code>email.sent</code>, <code>email.delivered</code>, <code>email.bounced</code>, <code>email.complained</code>, and <code>email.failed</code>:
                </p>
                <div class="p-3 rounded-xl bg-teal-50 border border-teal-200 text-teal-900 font-mono text-xs break-all select-all">
                    {{ $webhookUrl }}
                </div>
                <p class="text-[11px] text-gray-500">
                    API acceptance only marks an email as <strong>Sent</strong>. It becomes <strong>Delivered</strong> only when Resend confirms inbox delivery via this webhook. Hard bounces and complaints are auto-suppressed.
                </p>
            </div>
        </div>
    </div>

    <!-- ==================== TAB 5: WEBHOOKS, QUEUE LOGS & SUPPRESSIONS ==================== -->
    <div x-show="tab === 'delivery'" x-cloak class="space-y-6">
        <!-- Resend Webhook Delivery Events -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex items-center justify-between">
                <h3 class="text-sm font-black text-gray-900">Resend Webhook Delivery Events ({{ number_format($deliveryEvents->total()) }})</h3>
                <span class="text-[11px] font-bold text-gray-500">Endpoint: {{ $webhookUrl }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-xs">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Event</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Recipient</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Campaign</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Resend Email ID</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Timestamp</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($deliveryEvents as $ev)
                            <tr>
                                <td class="px-4 py-3 font-black">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] uppercase {{ str_contains($ev->event_type, 'delivered') ? 'bg-emerald-100 text-emerald-800' : (str_contains($ev->event_type, 'bounced') || str_contains($ev->event_type, 'complained') || str_contains($ev->event_type, 'failed') ? 'bg-rose-100 text-rose-800' : 'bg-teal-100 text-teal-800') }}">
                                        {{ $ev->event_type }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-semibold text-gray-800">{{ $ev->recipient_email ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $ev->campaign?->name ?? 'External / Transactional' }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-gray-500">{{ $ev->resend_email_id ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-500">{{ optional($ev->event_at ?? $ev->created_at)->format('M d, Y H:i:s') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400 font-semibold">No Resend webhook events received yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-gray-100">{{ $deliveryEvents->links() }}</div>
        </div>

        <!-- Queue Activity Logs -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80">
                <h3 class="text-sm font-black text-gray-900">Batch Queue Execution Logs ({{ number_format($queueLogs->total()) }})</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-xs">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Event</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Campaign</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Batch</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Details</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($queueLogs as $ql)
                            <tr>
                                <td class="px-4 py-3 font-black uppercase text-[10px]">{{ $ql->event_type }}</td>
                                <td class="px-4 py-3 font-bold text-gray-800">{{ $ql->campaign?->name ?? 'System' }}</td>
                                <td class="px-4 py-3 text-gray-500">#{{ $ql->batch_number }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $ql->message }}</td>
                                <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ optional($ql->created_at)->format('M d, H:i:s') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400 font-semibold">No queue activity logged yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-gray-100">{{ $queueLogs->links() }}</div>
        </div>

        <!-- Suppression List -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80">
                <h3 class="text-sm font-black text-gray-900">Suppressed Emails (Unsubscribed, Bounced &amp; Complained — {{ number_format($suppressions->total()) }})</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-xs">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Email</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Reason</th>
                            <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-3 text-right font-extrabold text-gray-500 uppercase">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($suppressions as $sup)
                            <tr>
                                <td class="px-4 py-3 font-bold text-gray-900">{{ $sup->email }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $sup->reason === 'unsubscribed' ? 'bg-amber-100 text-amber-900' : 'bg-rose-100 text-rose-800' }}">
                                        {{ $sup->reason }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-500">{{ optional($sup->suppressed_at)->format('M d, Y H:i') }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('admin.mail.campaigns.suppressions.destroy', $sup->id) }}" onsubmit="return confirm('Remove this email from suppression list?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 text-[11px] font-black cursor-pointer">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400 font-semibold">No suppressed emails yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-gray-100">{{ $suppressions->links() }}</div>
        </div>
    </div>

    <!-- ==================== LIVE EMAIL PREVIEW MODAL ==================== -->
    <div x-show="previewOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @keydown.escape.window="previewOpen = false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden" @click.away="previewOpen = false">
            <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                <div>
                    <h4 class="text-sm font-black text-gray-900">Branded Email Preview</h4>
                    <p class="text-xs font-bold text-teal-700 mt-0.5" x-text="'Subject: ' + previewSubject"></p>
                </div>
                <button type="button" @click="previewOpen = false" class="text-gray-500 hover:text-gray-900 text-xl font-black cursor-pointer">&times;</button>
            </div>
            <div class="flex-1 overflow-hidden bg-gray-100">
                <iframe :srcdoc="previewHtml" class="w-full h-[70vh] border-0 bg-white"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
function bulkEmailDashboard(initialTab, templates) {
    return {
        tab: initialTab || 'campaigns',
        templates: templates || [],
        userFilter: '',
        previewOpen: false,
        previewSubject: '',
        previewHtml: '',
        form: {
            template_id: '',
            name: '',
            subject: '',
            badge_text: '📢 MAY22SMS Announcement',
            cta_text: 'Open Dashboard →',
            cta_url: 'https://may22sim.com/dashboard',
            body_html: "<p>Hello <strong>@{{name}}</strong>,</p>\n<p>Thank you for being part of <strong>MAY22SMS</strong>.</p>",
            audience_type: 'all_eligible',
            launch_mode: 'send_now',
            is_marketing: true
        },
        tplForm: {
            template_id: '',
            name: '',
            category: 'announcement',
            badge_text: '📢 MAY22SMS Update',
            subject: '',
            cta_text: 'Open Dashboard →',
            cta_url: 'https://may22sim.com/dashboard',
            body_html: ''
        },
        setTab(t) {
            this.tab = t;
            const url = new URL(window.location.href);
            url.searchParams.set('tab', t);
            window.history.replaceState({}, '', url.toString());
        },
        applyTemplate() {
            const tpl = this.templates.find(t => String(t.id) === String(this.form.template_id));
            if (!tpl) return;
            if (!this.form.name) this.form.name = tpl.name;
            this.form.subject = tpl.subject || '';
            this.form.badge_text = tpl.badge_text || '';
            this.form.body_html = tpl.body_html || '';
            this.form.cta_text = tpl.cta_text || '';
            this.form.cta_url = tpl.cta_url || '';
        },
        useTemplateInComposer(id) {
            this.form.template_id = String(id);
            this.applyTemplate();
            this.setTab('create');
        },
        editTemplate(id) {
            const tpl = this.templates.find(t => Number(t.id) === Number(id));
            if (!tpl) return;
            this.tplForm = {
                template_id: tpl.id,
                name: tpl.name || '',
                category: tpl.category || 'announcement',
                badge_text: tpl.badge_text || '',
                subject: tpl.subject || '',
                cta_text: tpl.cta_text || '',
                cta_url: tpl.cta_url || '',
                body_html: tpl.body_html || ''
            };
        },
        resetTplForm() {
            this.tplForm = {
                template_id: '',
                name: '',
                category: 'announcement',
                badge_text: '📢 MAY22SMS Update',
                subject: '',
                cta_text: 'Open Dashboard →',
                cta_url: 'https://may22sim.com/dashboard',
                body_html: ''
            };
        },
        async openPreview() {
            try {
                const res = await fetch("{{ route('admin.mail.campaigns.preview') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        subject: this.form.subject,
                        body_html: this.form.body_html,
                        badge_text: this.form.badge_text,
                        cta_text: this.form.cta_text,
                        cta_url: this.form.cta_url,
                        is_marketing: this.form.is_marketing
                    })
                });
                const data = await res.json();
                this.previewSubject = data.subject || this.form.subject;
                this.previewHtml = data.html || '<p>Unable to render preview.</p>';
                this.previewOpen = true;
            } catch (e) {
                alert('Preview failed: ' + e.message);
            }
        }
    };
}
</script>
@endsection

