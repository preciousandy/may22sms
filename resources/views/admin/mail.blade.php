@extends('layouts.admin')

@section('admin_content')
@push('header_title')
    Mail Broadcast Center
@endpush

<div x-data="adminMailCenter()">

    @if(session('success'))
        <div class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-4 rounded-2xl shadow-sm flex items-center gap-3">
            <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <span class="font-bold text-sm">{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 bg-rose-50 border border-rose-200 text-rose-800 px-5 py-4 rounded-2xl shadow-sm flex items-center gap-3">
            <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <span class="font-bold text-sm">{{ session('error') }}</span>
        </div>
    @endif

    <!-- Live Copy/Load Toast Feedback -->
    <div x-show="toastMsg !== ''" x-cloak x-transition
         class="mb-5 bg-teal-50 border border-teal-200 text-teal-900 px-5 py-3 rounded-2xl shadow-sm flex items-center justify-between gap-3 text-xs font-black">
        <span x-text="toastMsg"></span>
        <button type="button" @click="toastMsg = ''" class="text-teal-700 hover:text-teal-950 font-black text-base cursor-pointer">&times;</button>
    </div>

    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
            <h2 class="text-xl font-black text-gray-900">Email &amp; Broadcast Center</h2>
            <p class="text-xs font-bold text-gray-500 mt-0.5">Send targeted single notifications or broadcast newsletters to user groups.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
            <a href="{{ route('admin.mail.campaigns.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-[#0d9488] hover:bg-[#0f766e] text-white text-[11px] font-black uppercase tracking-wider shadow-sm transition">
                🚀 Bulk Campaigns &amp; Daily Auto-Batch (100/day)
            </a>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-black">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span>Active Mailer: {{ strtoupper((string) config('mail.default', 'smtp')) }} ({{ config('mail.from.address') }})</span>
            </span>
        </div>
    </div>

    <div id="mail-compose-section" class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        <!-- Single Email Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden flex flex-col justify-between">
            <div>
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex items-center justify-between">
                    <h3 class="text-base font-black text-gray-900">Single User Email</h3>
                    <span class="text-[10px] font-black uppercase text-teal-700 bg-teal-50 px-2 py-0.5 rounded-full">1 Recipient</span>
                </div>
                <form method="POST" action="{{ url('/admin/mail/send-single') }}" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Recipient Email</label>
                        <input id="singleEmailInput" type="email" name="email" required class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5 focus:border-[#0d9488] focus:ring-0" placeholder="user@example.com">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Subject</label>
                        <input id="singleSubjectInput" type="text" name="subject" required class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5 focus:border-[#0d9488] focus:ring-0" placeholder="Important notice regarding your account">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Email Body</label>
                        <textarea id="singleBodyInput" name="body" required rows="6" class="w-full text-xs font-semibold rounded-xl border border-gray-200 p-3 focus:border-[#0d9488] focus:ring-0" placeholder="Type message body here..."></textarea>
                    </div>
                    <button type="submit" class="w-full bg-[#0d9488] hover:bg-[#0f766e] text-white px-4 py-3 rounded-xl font-black text-xs uppercase tracking-wider transition shadow-md cursor-pointer">
                        Send Single Email
                    </button>
                </form>
            </div>
        </div>

        <!-- Bulk Broadcast Email Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden flex flex-col justify-between">
            <div>
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex items-center justify-between">
                    <h3 class="text-base font-black text-gray-900">Bulk Broadcast Email</h3>
                    <span class="text-[10px] font-black uppercase text-amber-800 bg-amber-100 px-2 py-0.5 rounded-full">Bulk Audience</span>
                </div>
                <form method="POST" action="{{ url('/admin/mail/send-bulk') }}" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Target Recipient Group</label>
                        <select id="bulkGroupSelect" name="recipient_group" required class="w-full text-xs font-bold rounded-xl border border-gray-200 px-3.5 py-2.5 focus:border-[#0d9488] focus:ring-0">
                            <option value="all">All Users (Full Audience)</option>
                            <option value="active">Active Accounts Only</option>
                            <option value="verified">Verified Accounts Only</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Subject</label>
                        <input id="bulkSubjectInput" type="text" name="subject" required class="w-full text-xs font-semibold rounded-xl border border-gray-200 px-3.5 py-2.5 focus:border-[#0d9488] focus:ring-0" placeholder="System announcement / Update">
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold text-gray-700 uppercase tracking-wider mb-1">Broadcast Body</label>
                        <textarea id="bulkBodyInput" name="body" required rows="6" class="w-full text-xs font-semibold rounded-xl border border-gray-200 p-3 focus:border-[#0d9488] focus:ring-0" placeholder="Type broadcast message..."></textarea>
                    </div>
                    <p class="text-[11px] font-semibold text-teal-800 bg-teal-50 border border-teal-100 rounded-xl px-3 py-2">
                        ⚡ <strong>Zero-Timeout Auto-Batch:</strong> Bulk broadcasts automatically queue into your Daily Resend Campaign Engine (max 100/day) so large user lists never time out.
                    </p>
                    <button type="submit" class="w-full bg-gray-900 hover:bg-gray-800 text-white px-4 py-3 rounded-xl font-black text-xs uppercase tracking-wider transition shadow-md cursor-pointer">
                        Queue &amp; Send Bulk Broadcast
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Email Audit Logs Table -->
    @if($logs->count() > 0)
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h3 class="text-base font-black text-gray-900">Recent Sent &amp; Broadcast Logs</h3>
                    <p class="text-[11px] font-semibold text-gray-500">Click any message to view full details, copy/load it into the editor, or resend immediately.</p>
                </div>
                @if(method_exists($logs, 'total'))
                    <span class="text-xs font-extrabold text-gray-500">{{ number_format($logs->total()) }} total dispatches</span>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-5 py-3.5 text-left text-xs font-extrabold text-gray-500 uppercase tracking-wider">Target</th>
                            <th class="px-5 py-3.5 text-left text-xs font-extrabold text-gray-500 uppercase tracking-wider">Recipients</th>
                            <th class="px-5 py-3.5 text-left text-xs font-extrabold text-gray-500 uppercase tracking-wider">Subject &amp; Preview</th>
                            <th class="px-5 py-3.5 text-left text-xs font-extrabold text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-5 py-3.5 text-left text-xs font-extrabold text-gray-500 uppercase tracking-wider">Sent Time</th>
                            <th class="px-5 py-3.5 text-right text-xs font-extrabold text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        @foreach($logs as $log)
                            @php
                                $recipients = is_array($log->recipients) ? array_values($log->recipients) : [];
                                $count = count($recipients);
                                $st = strtolower((string) $log->status);
                                $badge = $st === 'sent'
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                    : ($st === 'failed'
                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                        : 'bg-amber-50 text-amber-700 border-amber-200');
                                $logPayload = [
                                    'id' => $log->id,
                                    'recipient_type' => (string) $log->recipient_type,
                                    'recipients' => $recipients,
                                    'subject' => (string) $log->subject,
                                    'body' => (string) $log->body,
                                    'status' => strtoupper($st),
                                    'error' => (string) ($log->error ?? ''),
                                    'sent_at' => $log->created_at ? \Illuminate\Support\Carbon::parse($log->created_at)->format('M j, Y H:i:s') : '—',
                                    'resend_url' => route('admin.mail.resend', $log->id),
                                ];
                            @endphp
                            <tr class="hover:bg-gray-50/70 transition">
                                <td class="px-5 py-4 text-xs whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase {{ $log->recipient_type === 'bulk' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }}">
                                        {{ strtoupper($log->recipient_type) }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-xs font-bold text-gray-800 whitespace-nowrap">
                                    @if($count === 1)
                                        {{ $recipients[0] ?? '' }}
                                    @else
                                        {{ number_format($count) }} recipients
                                    @endif
                                </td>
                                <td class="px-5 py-4 max-w-sm">
                                    <button type="button"
                                            @click="openModal(@js($logPayload))"
                                            class="text-left group cursor-pointer w-full">
                                        <div class="text-sm font-extrabold text-gray-900 group-hover:text-[#0d9488] transition truncate">
                                            {{ $log->subject }}
                                        </div>
                                        <div class="text-[11px] font-medium text-gray-400 truncate mt-0.5">
                                            {{ \Illuminate\Support\Str::limit(strip_tags((string) $log->body), 85) }}
                                        </div>
                                    </button>
                                </td>
                                <td class="px-5 py-4 text-xs whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[10px] font-black {{ $badge }}">{{ strtoupper($st) }}</span>
                                    @if(!empty($log->error))
                                        <div class="text-[10px] text-rose-500 font-semibold max-w-[160px] truncate mt-1" title="{{ $log->error }}">
                                            {{ $log->error }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-xs font-bold text-gray-600 whitespace-nowrap">
                                    {{ $log->created_at ? \Illuminate\Support\Carbon::parse($log->created_at)->format('M j, Y H:i') : '—' }}
                                </td>
                                <td class="px-5 py-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <!-- View Full Message -->
                                        <button type="button"
                                                @click="openModal(@js($logPayload))"
                                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-black text-[11px] transition cursor-pointer"
                                                title="Click to view full message & recipients">
                                            👁️ View
                                        </button>

                                        <!-- Copy & Load into Form -->
                                        <button type="button"
                                                @click="loadIntoComposer(@js($logPayload))"
                                                class="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-black text-[11px] transition cursor-pointer"
                                                title="Copy subject & message into compose form to edit and resend">
                                            📋 Copy to Resend
                                        </button>

                                        <!-- Direct 1-Click Resend Mail -->
                                        <form method="POST" action="{{ route('admin.mail.resend', $log->id) }}"
                                              onsubmit="return confirm('Resend this {{ strtoupper($log->recipient_type) }} email ({{ addslashes($log->subject) }}) to {{ number_format($count) }} recipient(s)?');"
                                              class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="px-2.5 py-1.5 rounded-lg bg-[#0d9488] hover:bg-teal-700 text-white font-black text-[11px] shadow-xs transition cursor-pointer"
                                                    title="Resend immediately to the same {{ number_format($count) }} recipient(s)">
                                                🔁 Resend
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if(method_exists($logs, 'links'))
                <div class="px-6 py-4 border-t border-gray-100 bg-gray-50">
                    {{ $logs->onEachSide(1)->links() }}
                </div>
            @endif
        </div>
    @endif

    <!-- Full Sent Message Inspector & Resend Modal -->
    <div x-show="activeMail !== null" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs overflow-y-auto">
        <div class="bg-white rounded-3xl max-w-2xl w-full p-6 sm:p-7 shadow-2xl border border-gray-200 my-8 max-h-[90vh] flex flex-col"
             @click.away="activeMail = null">
            <template x-if="activeMail !== null">
                <div class="flex flex-col min-h-0 space-y-4">
                    <!-- Modal Header -->
                    <div class="flex items-start justify-between gap-3 pb-3 border-b border-gray-100">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap mb-1">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase"
                                      :class="activeMail.recipient_type === 'bulk' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800'"
                                      x-text="activeMail.recipient_type"></span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-gray-100 text-gray-800"
                                      x-text="activeMail.status"></span>
                                <span class="text-[11px] font-bold text-gray-400" x-text="activeMail.sent_at"></span>
                            </div>
                            <h3 class="text-base sm:text-lg font-black text-gray-900 break-words" x-text="activeMail.subject"></h3>
                        </div>
                        <button type="button" @click="activeMail = null" class="text-gray-400 hover:text-gray-700 text-2xl font-bold leading-none cursor-pointer">&times;</button>
                    </div>

                    <!-- Error notice if any -->
                    <template x-if="activeMail.error">
                        <div class="rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-xs font-bold text-rose-700 break-words" x-text="'Error log: ' + activeMail.error"></div>
                    </template>

                    <!-- Full Message Body -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase tracking-wider text-gray-500">Full Message Content</span>
                            <button type="button" @click="copyMessageText(activeMail)"
                                    class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-black text-[11px] transition cursor-pointer">
                                <span x-text="copied ? '✅ Copied to Clipboard!' : '📋 Copy Message Text'"></span>
                            </button>
                        </div>
                        <div class="rounded-2xl bg-slate-50 border border-slate-200 p-4 text-xs sm:text-sm text-gray-800 font-medium whitespace-pre-wrap max-h-60 overflow-y-auto leading-relaxed select-all"
                             x-text="activeMail.body"></div>
                    </div>

                    <!-- Recipients List -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase tracking-wider text-gray-500">
                                Recipients (<span x-text="activeMail.recipients.length"></span>)
                            </span>
                            <button type="button" @click="copyRecipients(activeMail)"
                                    class="text-[11px] font-black text-[#0d9488] hover:underline cursor-pointer">
                                Copy All Emails
                            </button>
                        </div>
                        <div class="rounded-2xl bg-gray-50 border border-gray-200 p-3 max-h-28 overflow-y-auto flex flex-wrap gap-1.5">
                            <template x-for="(em, idx) in activeMail.recipients" :key="idx">
                                <span class="px-2 py-0.5 rounded-md bg-white border border-gray-200 text-[11px] font-semibold text-gray-700" x-text="em"></span>
                            </template>
                        </div>
                    </div>

                    <!-- Modal Footer Action Buttons -->
                    <div class="pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2">
                        <button type="button" @click="loadIntoComposer(activeMail); activeMail = null;"
                                class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-black text-xs transition cursor-pointer">
                            ✏️ Copy into Editor to Edit &amp; Resend
                        </button>

                        <div class="flex items-center gap-2">
                            <button type="button" @click="activeMail = null"
                                    class="px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs cursor-pointer">
                                Close
                            </button>
                            <form :action="activeMail.resend_url" method="POST"
                                  @submit="if (!confirm('Resend this email now to ' + activeMail.recipients.length + ' recipient(s)?')) $event.preventDefault()">
                                @csrf
                                <button type="submit"
                                        class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-teal-700 text-white font-black text-xs shadow-md transition cursor-pointer">
                                    🔁 Resend Mail Now
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>

</div>

<script>
    function adminMailCenter() {
        return {
            activeMail: null,
            copied: false,
            toastMsg: '',

            openModal(mailObj) {
                this.copied = false;
                this.activeMail = mailObj;
            },

            showToast(msg) {
                this.toastMsg = msg;
                setTimeout(() => { this.toastMsg = ''; }, 5000);
            },

            async copyMessageText(mailObj) {
                var text = 'Subject: ' + (mailObj.subject || '') + '\n\n' + (mailObj.body || '');
                try {
                    await navigator.clipboard.writeText(text);
                    this.copied = true;
                    this.showToast('📋 Message copied to clipboard!');
                    setTimeout(() => { this.copied = false; }, 2500);
                } catch (e) {
                    this.showToast('Select the message text above to copy.');
                }
            },

            async copyRecipients(mailObj) {
                var list = (mailObj.recipients || []).join(', ');
                try {
                    await navigator.clipboard.writeText(list);
                    this.showToast('📋 Copied ' + (mailObj.recipients || []).length + ' recipient email(s) to clipboard!');
                } catch (e) {}
            },

            async loadIntoComposer(mailObj) {
                // Also copy body to clipboard for convenience
                try {
                    await navigator.clipboard.writeText(mailObj.body || '');
                } catch (e) {}

                if (mailObj.recipient_type === 'bulk') {
                    var sub = document.getElementById('bulkSubjectInput');
                    var body = document.getElementById('bulkBodyInput');
                    if (sub) sub.value = mailObj.subject || '';
                    if (body) body.value = mailObj.body || '';
                    this.showToast('✅ Copied & loaded into Bulk Broadcast Email form! Review and click Send Bulk Broadcast.');
                } else {
                    var em = document.getElementById('singleEmailInput');
                    var subS = document.getElementById('singleSubjectInput');
                    var bodyS = document.getElementById('singleBodyInput');
                    if (em && mailObj.recipients && mailObj.recipients.length > 0) em.value = mailObj.recipients[0];
                    if (subS) subS.value = mailObj.subject || '';
                    if (bodyS) bodyS.value = mailObj.body || '';
                    this.showToast('✅ Copied & loaded into Single User Email form! Review and click Send Single Email.');
                }

                var section = document.getElementById('mail-compose-section');
                if (section) section.scrollIntoView({ behavior: 'smooth' });
            }
        };
    }
</script>
@endsection
