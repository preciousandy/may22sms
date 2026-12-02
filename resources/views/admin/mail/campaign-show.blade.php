@extends('layouts.admin')

@section('admin_content')
@push('header_title')
    Campaign Progress: {{ $campaign->name }}
@endpush

<style>
    .camp-stat-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.9rem;
    }
    @media (min-width: 768px) {
        .camp-stat-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
    @media (min-width: 1280px) {
        .camp-stat-grid { grid-template-columns: repeat(7, minmax(0, 1fr)); }
    }
</style>

<div x-data="campaignLiveMonitor({{ $campaign->id }}, @js($campaign->status), {{ $progressPercent }}, {{ $campaign->sent_count }}, {{ $campaign->delivered_count }}, {{ $campaign->pending_count }}, {{ $campaign->failed_count }}, {{ $campaign->bounced_count }}, {{ $campaign->skipped_count }}, {{ $campaign->current_batch_number }})"
     x-init="startPolling()"
     class="space-y-6">

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-4 rounded-2xl shadow-sm font-bold text-sm">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-4 rounded-2xl shadow-sm font-bold text-sm">
            {{ session('error') }}
        </div>
    @endif

    <!-- Top Header & Controls -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div>
                <a href="{{ route('admin.mail.campaigns.index') }}" class="text-xs font-extrabold text-teal-700 hover:underline">← Back to All Campaigns</a>
                <div class="flex flex-wrap items-center gap-2.5 mt-1.5">
                    <h2 class="text-xl font-black text-gray-900">{{ $campaign->name }}</h2>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-teal-100 text-teal-800" x-text="status.replace('_', ' ')"></span>
                </div>
                <p class="text-xs font-bold text-gray-600 mt-1">Subject: {{ $campaign->subject }}</p>
                <p class="text-[11px] font-semibold text-gray-400 mt-1">
                    Audience: {{ str_replace('_', ' ', strtoupper($campaign->audience_type)) }}
                    • Daily Limit: {{ number_format($effectiveDailyLimit) }}/day
                    • Batch #<span x-text="batchNum"></span>
                    • Est. Completion: {{ $estimatedCompletion ? $estimatedCompletion->format('M d, Y') : ($campaign->status === 'completed' ? 'Completed' : 'Pending') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if(in_array($campaign->status, ['sending', 'quota_paused', 'scheduled'], true))
                    <form method="POST" action="{{ route('admin.mail.campaigns.process-batch') }}">
                        @csrf
                        <input type="hidden" name="campaign_id" value="{{ $campaign->id }}">
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-gray-900 hover:bg-gray-800 text-white text-xs font-black uppercase tracking-wider cursor-pointer">
                            ⚡ Send Next Batch Now
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.mail.campaigns.pause', $campaign->id) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 text-xs font-black uppercase tracking-wider cursor-pointer">
                            ⏸ Pause
                        </button>
                    </form>
                @elseif(in_array($campaign->status, ['draft', 'paused'], true))
                    <form method="POST" action="{{ route('admin.mail.campaigns.resume', $campaign->id) }}">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black uppercase tracking-wider cursor-pointer">
                            ▶ Resume / Launch
                        </button>
                    </form>
                @endif

                @if($retryableFailedCount > 0)
                    <form method="POST" action="{{ route('admin.mail.campaigns.retry-failed', $campaign->id) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black uppercase tracking-wider cursor-pointer">
                            ↻ Retry Failed ({{ $retryableFailedCount }})
                        </button>
                    </form>
                @endif

                <form method="POST" action="{{ route('admin.mail.campaigns.duplicate', $campaign->id) }}">
                    @csrf
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-black uppercase tracking-wider cursor-pointer">
                        Duplicate
                    </button>
                </form>

                <a href="{{ route('admin.mail.campaigns.export', $campaign->id) }}" class="px-3.5 py-2 rounded-xl bg-teal-50 hover:bg-teal-100 text-teal-800 text-xs font-black uppercase tracking-wider">
                    ⬇ CSV Report
                </a>

                @if(! in_array($campaign->status, ['completed', 'cancelled'], true))
                    <form method="POST" action="{{ route('admin.mail.campaigns.cancel', $campaign->id) }}" onsubmit="return confirm('Cancel all remaining unsent recipients in this campaign?')">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-black uppercase tracking-wider cursor-pointer">
                            ✕ Cancel
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Real-Time Progress Bar -->
        <div>
            <div class="flex items-center justify-between text-xs font-black text-gray-800 mb-1.5">
                <span>Overall Campaign Completion (<span x-text="progress + '%'"></span>)</span>
                <span class="text-gray-500">Today's Resend Allowance Remaining: {{ number_format($quota['remaining_today']) }} / {{ number_format($quota['daily_limit']) }}</span>
            </div>
            <div class="w-full h-3.5 bg-gray-100 rounded-full overflow-hidden">
                <div class="h-full bg-gradient-to-r from-[#0d9488] to-emerald-500 transition-all duration-500 rounded-full" :style="'width: ' + progress + '%'"></div>
            </div>
        </div>

        <!-- 7 Distinct Status Counters -->
        <div class="camp-stat-grid">
            <div class="p-3.5 rounded-xl bg-gray-50 border border-gray-200">
                <span class="text-[10px] font-black uppercase text-gray-400">Total Recipients</span>
                <div class="text-xl font-black text-gray-900 mt-0.5">{{ number_format($campaign->total_recipients) }}</div>
            </div>
            <div class="p-3.5 rounded-xl bg-teal-50 border border-teal-200">
                <span class="text-[10px] font-black uppercase text-teal-700">Accepted / Sent</span>
                <div class="text-xl font-black text-teal-900 mt-0.5" x-text="sent.toLocaleString()"></div>
            </div>
            <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200">
                <span class="text-[10px] font-black uppercase text-emerald-700">Delivered (Webhook)</span>
                <div class="text-xl font-black text-emerald-900 mt-0.5" x-text="delivered.toLocaleString()"></div>
            </div>
            <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200">
                <span class="text-[10px] font-black uppercase text-amber-700">Pending / Remaining</span>
                <div class="text-xl font-black text-amber-900 mt-0.5" x-text="pending.toLocaleString()"></div>
            </div>
            <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200">
                <span class="text-[10px] font-black uppercase text-rose-700">Failed</span>
                <div class="text-xl font-black text-rose-900 mt-0.5" x-text="failed.toLocaleString()"></div>
            </div>
            <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200">
                <span class="text-[10px] font-black uppercase text-rose-700">Bounced</span>
                <div class="text-xl font-black text-rose-900 mt-0.5" x-text="bounced.toLocaleString()"></div>
            </div>
            <div class="p-3.5 rounded-xl bg-gray-50 border border-gray-200">
                <span class="text-[10px] font-black uppercase text-gray-500">Skipped</span>
                <div class="text-xl font-black text-gray-700 mt-0.5" x-text="skipped.toLocaleString()"></div>
            </div>
        </div>
    </div>

    <!-- Recipients Filter & 20-per-page Paginated Table -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h3 class="text-base font-black text-gray-900">Campaign Recipients ({{ number_format($recipients->total()) }})</h3>
                <p class="text-[11px] font-semibold text-gray-500">Every recipient is tracked individually with its Resend Email ID, batch number, attempts, and error details.</p>
            </div>
            <form method="GET" action="{{ route('admin.mail.campaigns.show', $campaign->id) }}" class="flex flex-wrap items-center gap-2">
                <select name="status" class="text-xs font-bold rounded-xl border border-gray-200 px-3 py-2 bg-white">
                    <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>All Statuses</option>
                    @foreach(['pending', 'queued', 'sent', 'delivered', 'failed', 'bounced', 'complained', 'skipped', 'cancelled'] as $st)
                        <option value="{{ $st }}" {{ $statusFilter === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <input type="text" name="search" value="{{ $search }}" placeholder="Search name or email..." class="text-xs font-semibold rounded-xl border border-gray-200 px-3 py-2 bg-white">
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-gray-900 text-white text-xs font-black cursor-pointer">Filter</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Recipient</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Batch / Attempts</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Resend Email ID</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Sent / Delivered</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Note / Error</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recipients as $r)
                        @php
                            $stClass = match($r->status) {
                                'delivered' => 'bg-emerald-100 text-emerald-800',
                                'sent' => 'bg-teal-100 text-teal-800',
                                'pending', 'queued' => 'bg-amber-100 text-amber-900',
                                'failed', 'bounced', 'complained' => 'bg-rose-100 text-rose-800',
                                default => 'bg-gray-100 text-gray-600',
                            };
                        @endphp
                        <tr class="hover:bg-gray-50/70">
                            <td class="px-4 py-3">
                                <div class="font-bold text-gray-900">{{ $r->name ?: 'User' }}</div>
                                <div class="text-gray-500">{{ $r->email }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $stClass }}">{{ $r->status }}</span>
                                @if($r->is_permanent_failure)
                                    <span class="block text-[9px] font-bold text-rose-600 mt-0.5">Permanent</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600 font-semibold">
                                Batch #{{ $r->batch_number }} • {{ $r->attempts }} try
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px] text-gray-500">
                                {{ $r->resend_email_id ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                                @if($r->delivered_at)
                                    <span class="text-emerald-700 font-bold">Delivered {{ $r->delivered_at->format('M d, H:i') }}</span>
                                @elseif($r->sent_at)
                                    <span>Sent {{ $r->sent_at->format('M d, H:i') }}</span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600 max-w-xs break-words">
                                {{ $r->last_error ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400 font-semibold">No recipients match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4 border-t border-gray-100">
            {{ $recipients->links() }}
        </div>
    </div>

    <!-- Campaign Queue Activity Logs -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80">
            <h3 class="text-sm font-black text-gray-900">Campaign Batch &amp; Queue Logs</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Event</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Batch</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Message</th>
                        <th class="px-4 py-3 text-left font-extrabold text-gray-500 uppercase">Time</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($queueLogs as $ql)
                        <tr>
                            <td class="px-4 py-3 font-black uppercase text-[10px]">{{ $ql->event_type }}</td>
                            <td class="px-4 py-3 text-gray-500">#{{ $ql->batch_number }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $ql->message }}</td>
                            <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ optional($ql->created_at)->format('M d, Y H:i:s') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400 font-semibold">No logs recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $queueLogs->links() }}
        </div>
    </div>
</div>

<script>
function campaignLiveMonitor(id, status, progress, sent, delivered, pending, failed, bounced, skipped, batchNum) {
    return {
        status, progress, sent, delivered, pending, failed, bounced, skipped, batchNum,
        startPolling() {
            if (!['sending', 'scheduled', 'quota_paused'].includes(this.status)) return;
            setInterval(async () => {
                try {
                    const res = await fetch('/admin/mail/campaigns/' + id + '/stats', { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    const d = await res.json();
                    this.status = d.status;
                    this.progress = d.progress_percent;
                    this.sent = d.sent_count;
                    this.delivered = d.delivered_count;
                    this.pending = d.pending_count;
                    this.failed = d.failed_count;
                    this.bounced = d.bounced_count;
                    this.skipped = d.skipped_count;
                    this.batchNum = d.current_batch_number;
                } catch (e) {}
            }, 15000);
        }
    };
}
</script>
@endsection

