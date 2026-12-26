@extends('layouts.admin')

@section('header_title', 'Price Tracker Leads')

@section('content')
@php
    $badge = [
        'unlock' => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20',
        'sample' => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
        'alert'  => 'bg-sky-500/10 text-sky-400 border-sky-500/20',
    ];
    $tab = request('type', '');
    $statuses = \App\Models\PriceTrackerLead::$statuses;
    $statusBadge = [
        'new' => 'bg-indigo-500/10 text-indigo-300 border-indigo-500/20',
        'contacted' => 'bg-sky-500/10 text-sky-300 border-sky-500/20',
        'qualified' => 'bg-amber-500/10 text-amber-300 border-amber-500/20',
        'converted' => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/20',
        'closed' => 'bg-gray-600/20 text-gray-400 border-gray-600/30',
    ];
    $ist = fn ($dt) => $dt ? $dt->copy()->timezone('Asia/Kolkata') : null;
@endphp
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">
    <div class="absolute -top-10 -right-10 w-40 h-40 bg-purple-500/20 rounded-full blur-3xl pointer-events-none"></div>

    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6 relative z-10 gap-4">
        <div>
            <h2 class="text-2xl font-medium text-white tracking-tight">Price Tracker Leads</h2>
            <p class="text-gray-400 text-sm mt-1">Visitors who asked for the latest price and forecast, requested prices for another region or country, or set a price alert. Each one is also emailed to sales.</p>
        </div>
        <a href="{{ route('admin.price-tracker-leads.export', request()->query()) }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium bg-indigo-600 hover:bg-indigo-500 text-white transition-colors whitespace-nowrap">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
            Export CSV
        </a>
    </div>


    {{-- Type tabs --}}
    <div class="flex flex-wrap gap-2 mb-4 relative z-10">
        @foreach(['' => ['All', $counts['all']], 'unlock' => ['Forecast requests', $counts['unlock']], 'sample' => ['Price requests', $counts['sample']], 'alert' => ['Price alerts', $counts['alert']]] as $key => [$label, $n])
            <a href="{{ route('admin.price-tracker-leads.index', array_filter(array_merge(request()->except(['type', 'page']), ['type' => $key]))) }}"
               class="px-4 py-1.5 rounded-full text-sm border transition-colors {{ $tab === $key ? 'bg-indigo-600 border-indigo-500 text-white' : 'border-gray-700 text-gray-300 hover:border-gray-500' }}">
                {{ $label }} <span class="opacity-70">({{ $n }})</span>
            </a>
        @endforeach
    </div>

    {{-- Filters --}}
    <form method="GET" class="flex flex-wrap gap-3 mb-6 relative z-10">
        @if($tab)<input type="hidden" name="type" value="{{ $tab }}">@endif
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search name, email or company..."
               class="bg-gray-900/50 border border-gray-700 text-white placeholder-gray-500 px-4 py-2.5 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 w-72">
        <select name="tracker" class="bg-gray-900/50 border border-gray-700 text-white px-4 py-2.5 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
            <option value="">All commodities</option>
            @foreach($trackers as $t)
                <option value="{{ $t->id }}" {{ (string) request('tracker') === (string) $t->id ? 'selected' : '' }}>{{ \Illuminate\Support\Str::limit($t->name, 50) }}</option>
            @endforeach
        </select>
        <select name="status" class="bg-gray-900/50 border border-gray-700 text-white px-4 py-2.5 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
            <option value="">Any status</option>
            @foreach($statuses as $k => $v)
                <option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $v }}</option>
            @endforeach
        </select>
        <div class="flex items-center gap-2 text-xs text-gray-500">
            <label>From</label><input type="date" name="from" value="{{ request('from') }}" class="bg-gray-900/50 border border-gray-700 text-white px-3 py-2 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 [color-scheme:dark]">
            <label>To</label><input type="date" name="to" value="{{ request('to') }}" class="bg-gray-900/50 border border-gray-700 text-white px-3 py-2 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 [color-scheme:dark]">
        </div>
        <button type="submit" class="px-5 py-2.5 bg-gray-700 hover:bg-gray-600 text-white text-sm rounded-xl transition-colors">Filter</button>
        @if(request()->hasAny(['search', 'tracker', 'status', 'from', 'to']))
            <a href="{{ route('admin.price-tracker-leads.index', $tab ? ['type' => $tab] : []) }}" class="px-5 py-2.5 border border-gray-600 text-gray-300 text-sm rounded-xl hover:border-gray-500">Clear</a>
        @endif
    </form>

    <x-admin.bulk-bar :delete="route('admin.price-tracker-leads.bulk_delete')" :status="route('admin.price-tracker-leads.bulk_status')" :statuses="\App\Models\PriceTrackerLead::$statuses" noun="leads" />

    <div class="overflow-x-auto bg-gray-900/50 rounded-2xl border border-gray-800 shadow-inner relative z-10">
        <table class="w-full text-left text-sm text-gray-400">
            <thead class="text-xs text-gray-500 uppercase bg-gray-800/50 border-b border-gray-700">
                <tr>
                    <th class="px-4 py-4 w-10"><input type="checkbox" class="bulk-all rounded border-gray-600 bg-gray-800 text-indigo-500 focus:ring-indigo-500 cursor-pointer" aria-label="Select all"></th>
                    <th class="px-5 py-4 font-medium">Type</th>
                    <th class="px-5 py-4 font-medium">Name / Email</th>
                    <th class="px-5 py-4 font-medium">Company</th>
                    <th class="px-5 py-4 font-medium">Commodity</th>
                    <th class="px-5 py-4 font-medium">Requested</th>
                    <th class="px-5 py-4 font-medium">Status</th>
                    <th class="px-5 py-4 font-medium">Submitted (IST)</th>
                    <th class="px-5 py-4 font-medium text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($leads as $lead)
                    @php
                        [$type, $detail, $kind] = \App\Http\Controllers\Admin\PriceTrackerController::leadType($lead->unlock_context, $lead->alert_rule);
                        $personal = (bool) preg_match('/@(gmail|yahoo|hotmail|outlook|live|icloud|rediffmail|aol)\./i', $lead->work_email);
                        $status = $lead->status ?: 'new';
                        $viewed = $lead->regionSeries ? \App\Models\PriceTracker::regionLabel($lead->regionSeries->region) . ($lead->regionSeries->country ? ', ' . $lead->regionSeries->country : '') : null;
                        $reportSlug = optional(optional(optional($lead->tracker)->report)->reportDetail)->slug_url;
                        $payload = [
                            'id' => $lead->id,
                            'type' => $type, 'kind' => $kind, 'detail' => $detail, 'viewed' => $viewed,
                            'full_name' => $lead->full_name, 'work_email' => $lead->work_email, 'company' => $lead->company,
                            'personal' => $personal,
                            'commodity' => optional($lead->tracker)->name,
                            'tracker_url' => $lead->tracker ? url('/price-tracker/' . $lead->tracker->slug) : null,
                            'report_url' => $reportSlug ? url('/reports/' . $reportSlug) : null,
                            'submitted' => optional($ist($lead->created_at))->format('d M Y, h:i A'),
                            'consent' => optional($ist($lead->consent_at))->format('d M Y, h:i A'),
                            'updated' => $lead->updated_at && $lead->updated_at->ne($lead->created_at) ? $ist($lead->updated_at)->format('d M Y, h:i A') : null,
                            'status' => $status, 'admin_notes' => $lead->admin_notes,
                            'has_rule' => (bool) $lead->alert_rule,
                            'alert_active' => (bool) $lead->alert_active,
                            'alert_last_sent' => optional($ist($lead->alert_last_sent_at))->format('d M Y, h:i A'),
                            'action' => route('admin.price-tracker-leads.update', $lead->id),
                        ];
                    @endphp
                    <tr class="border-b border-gray-800 last:border-0 hover:bg-gray-800/20 transition-colors">
                        <td class="px-4 py-4"><input type="checkbox" name="ids[]" value="{{ $lead->id }}" form="bulkForm" class="bulk-check rounded border-gray-600 bg-gray-800 text-indigo-500 focus:ring-indigo-500 cursor-pointer" aria-label="Select row"></td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <span class="px-2.5 py-1 text-xs font-semibold rounded-full border {{ $badge[$kind] }}">{{ $type }}</span>
                        </td>
                        <td class="px-5 py-4">
                            <div class="font-medium text-gray-200 whitespace-nowrap">{{ $lead->full_name }}</div>
                            <div class="text-xs whitespace-nowrap">{{ $lead->work_email }} @if($personal)<span class="text-amber-400">· personal</span>@endif</div>
                        </td>
                        <td class="px-5 py-4">{{ $lead->company }}</td>
                        <td class="px-5 py-4">
                            <div class="max-w-[220px] truncate text-purple-200" title="{{ optional($lead->tracker)->name }}">{{ optional($lead->tracker)->name ?? '—' }}</div>
                        </td>
                        <td class="px-5 py-4">
                            <div class="max-w-[180px] truncate" title="{{ $detail }}{{ $kind === 'unlock' && $viewed ? ' · ' . $viewed : '' }}">
                                {{ $kind === 'unlock' ? ($viewed ?? $detail) : $detail }}
                            </div>
                            @if($lead->alert_rule)
                                <div class="text-[11px] mt-0.5 {{ $lead->alert_active ? 'text-sky-400' : 'text-gray-500' }}">
                                    {{ $lead->alert_active ? '● Alert on' : '○ Alert stopped' }}@if($lead->alert_last_sent_at) · last sent {{ $ist($lead->alert_last_sent_at)->format('d M') }}@endif
                                </div>
                            @endif
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <span class="px-2.5 py-1 text-xs font-semibold rounded-full border {{ $statusBadge[$status] ?? $statusBadge['new'] }}">{{ $statuses[$status] ?? ucfirst($status) }}</span>
                            @if($lead->admin_notes)<span class="ml-1 text-gray-500" title="Has notes">✎</span>@endif
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">{{ $ist($lead->created_at)->format('M d, Y, h:i A') }}</td>
                        <td class="px-5 py-4">
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" onclick='openLeadModal(@json($payload))'
                                        class="flex items-center justify-center w-8 h-8 rounded bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-400 hover:text-indigo-300 transition-colors border border-indigo-500/20" title="View / edit">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                </button>
                                <form method="POST" action="{{ route('admin.price-tracker-leads.destroy', $lead->id) }}" data-confirm="Delete this lead? This cannot be undone." data-confirm-title="Delete lead">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="flex items-center justify-center w-8 h-8 rounded bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 hover:text-rose-300 transition-colors border border-rose-500/20" title="Delete">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-6 py-8 text-center text-gray-500">No leads yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6 relative z-10">
        {{ $leads->links('pagination::tailwind') }}
    </div>
</div>
{{-- View / edit lead --}}
<div id="leadModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-gray-900/80 backdrop-blur-sm" onclick="if(event.target===this)closeLeadModal()">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-2xl max-w-2xl w-full flex flex-col max-h-[92vh]">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-700">
            <div>
                <h3 class="text-lg font-medium text-white">Lead <span id="lmId" class="text-gray-500"></span></h3>
                <p class="text-xs text-gray-400 mt-0.5">Submitted <span id="lmSubmitted"></span> IST</p>
            </div>
            <button type="button" onclick="closeLeadModal()" class="text-gray-400 hover:text-white text-2xl leading-none">&times;</button>
        </div>

        <form id="leadForm" method="POST" class="overflow-y-auto">
            @csrf
            @method('PUT')
            <div class="px-6 py-5 space-y-5">
                {{-- Read-only details --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm bg-gray-900/50 border border-gray-700/60 rounded-xl p-4">
                    <div><p class="text-xs text-gray-500 uppercase tracking-wider">Type</p><p id="lmType" class="text-gray-200 mt-0.5"></p></div>
                    <div><p class="text-xs text-gray-500 uppercase tracking-wider">Requested</p><p id="lmDetail" class="text-gray-200 mt-0.5"></p></div>
                    <div class="sm:col-span-2"><p class="text-xs text-gray-500 uppercase tracking-wider">Commodity / report</p><p id="lmCommodity" class="text-purple-200 mt-0.5"></p>
                        <p class="mt-1 text-xs space-x-3"><a id="lmTrackerUrl" target="_blank" class="text-indigo-400 hover:text-indigo-300">Open price tracker ↗</a><a id="lmReportUrl" target="_blank" class="text-indigo-400 hover:text-indigo-300">Open report page ↗</a></p></div>
                    <div><p class="text-xs text-gray-500 uppercase tracking-wider">Region / country viewed</p><p id="lmViewed" class="text-gray-200 mt-0.5"></p></div>
                    <div><p class="text-xs text-gray-500 uppercase tracking-wider">Consent given</p><p id="lmConsent" class="text-gray-200 mt-0.5"></p></div>
                    <div class="sm:col-span-2" id="lmAlertWrap"><p class="text-xs text-gray-500 uppercase tracking-wider">Alert emails</p><p id="lmAlertSent" class="text-gray-200 mt-0.5"></p></div>
                    <div class="sm:col-span-2" id="lmUpdatedWrap"><p class="text-xs text-gray-500 uppercase tracking-wider">Last edited</p><p id="lmUpdated" class="text-gray-200 mt-0.5"></p></div>
                </div>

                {{-- Editable --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm text-gray-300 mb-1.5">Full name</label>
                        <input type="text" name="full_name" id="lmName" required class="w-full bg-gray-900 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500">
                    </div>
                    <div>
                        <label class="block text-sm text-gray-300 mb-1.5">Company</label>
                        <input type="text" name="company" id="lmCompany" required class="w-full bg-gray-900 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-sm text-gray-300 mb-1.5">Work email <span id="lmPersonal" class="text-amber-400 text-xs hidden">· personal address</span></label>
                        <div class="flex gap-2">
                            <input type="email" name="work_email" id="lmEmail" required class="flex-1 bg-gray-900 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500">
                            <a id="lmMailto" class="px-4 py-2.5 rounded-xl text-sm border border-gray-600 text-gray-300 hover:border-indigo-500 hover:text-white whitespace-nowrap">Email</a>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-300 mb-1.5">Follow-up status</label>
                        <select name="status" id="lmStatus" class="w-full bg-gray-900 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500">
                            @foreach($statuses as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="flex items-end" id="lmAlertToggle">
                        <label class="flex items-center gap-2.5 text-sm text-gray-300 pb-2.5 cursor-pointer">
                            <input type="checkbox" name="alert_active" value="1" id="lmAlertActive" class="w-4 h-4 rounded border-gray-600 bg-gray-900 text-indigo-500 focus:ring-indigo-500">
                            Alert switched on <span class="text-gray-500 text-xs">(untick to stop emails)</span>
                        </label>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-sm text-gray-300 mb-1.5">Notes <span class="text-gray-500 text-xs">(internal, not seen by the visitor)</span></label>
                        <textarea name="admin_notes" id="lmNotes" rows="4" class="w-full bg-gray-900 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 resize-y" placeholder="e.g. Called on 6 Dec, sent sample for Europe, follow up next week"></textarea>
                    </div>
                </div>
            </div>
            <div class="flex justify-end gap-3 px-6 py-4 border-t border-gray-700 bg-gray-800/80">
                <button type="button" onclick="closeLeadModal()" class="px-5 py-2.5 border border-gray-600 text-gray-300 text-sm rounded-xl hover:border-gray-500">Cancel</button>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white text-sm font-semibold rounded-xl">Save changes</button>
            </div>
        </form>
    </div>
</div>

<script>
function openLeadModal(d) {
    var $ = function (id) { return document.getElementById(id); };
    $('lmId').textContent = '#' + d.id;
    $('lmSubmitted').textContent = d.submitted || '—';
    $('lmType').textContent = d.type;
    $('lmDetail').textContent = d.detail || '—';
    $('lmCommodity').textContent = d.commodity || '—';
    $('lmViewed').textContent = d.viewed || '—';
    $('lmConsent').textContent = d.consent ? d.consent + ' IST' : '—';
    $('lmUpdatedWrap').style.display = d.updated ? '' : 'none';
    $('lmUpdated').textContent = d.updated ? d.updated + ' IST' : '';
    [['lmTrackerUrl', d.tracker_url], ['lmReportUrl', d.report_url]].forEach(function (x) {
        var a = $(x[0]); if (x[1]) { a.href = x[1]; a.style.display = ''; } else { a.style.display = 'none'; }
    });
    $('lmName').value = d.full_name || '';
    $('lmCompany').value = d.company || '';
    $('lmEmail').value = d.work_email || '';
    $('lmMailto').href = 'mailto:' + (d.work_email || '');
    $('lmPersonal').classList.toggle('hidden', !d.personal);
    $('lmStatus').value = d.status || 'new';
    $('lmNotes').value = d.admin_notes || '';
    $('lmAlertWrap').style.display = d.has_rule ? '' : 'none';
    $('lmAlertToggle').style.display = d.has_rule ? '' : 'none';
    $('lmAlertActive').checked = !!d.alert_active;
    $('lmAlertActive').disabled = !d.has_rule;
    $('lmAlertSent').textContent = (d.alert_active ? 'On' : 'Stopped') + ' · ' + (d.alert_last_sent ? 'last sent ' + d.alert_last_sent + ' IST' : 'none sent yet');
    $('leadForm').action = d.action;
    $('leadModal').classList.remove('hidden');
    setTimeout(function () { $('lmStatus').focus(); }, 50);
}
function closeLeadModal() { document.getElementById('leadModal').classList.add('hidden'); }
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeLeadModal(); });
</script>
@endsection
