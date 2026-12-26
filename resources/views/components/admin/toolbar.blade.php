@props(['action', 'placeholder' => 'Search…', 'statuses' => null, 'export' => true, 'extra' => null])
@php
  $filtered = request()->hasAny(['search', 'status', 'from', 'to']) && collect(request()->only(['search', 'status', 'from', 'to']))->filter()->isNotEmpty();
  $field = 'bg-gray-900/50 border border-gray-700 text-white placeholder-gray-500 px-3 py-2.5 rounded-xl text-sm focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500';
@endphp
<form method="GET" action="{{ $action }}" class="flex flex-wrap items-end gap-3 mb-6 relative z-10">
    <div class="flex-1 min-w-[220px] max-w-sm">
        <label class="block text-[11px] uppercase tracking-wider text-gray-500 mb-1">Search</label>
        <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ $placeholder }}" class="{{ $field }} w-full">
    </div>
    @if($statuses)
        <div>
            <label class="block text-[11px] uppercase tracking-wider text-gray-500 mb-1">Status</label>
            <select name="status" class="{{ $field }}">
                <option value="">All statuses</option>
                @foreach($statuses as $k => $l)<option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $l }}</option>@endforeach
            </select>
        </div>
    @endif
    <div>
        <label class="block text-[11px] uppercase tracking-wider text-gray-500 mb-1">From</label>
        <input type="date" name="from" value="{{ request('from') }}" class="{{ $field }} [color-scheme:dark]">
    </div>
    <div>
        <label class="block text-[11px] uppercase tracking-wider text-gray-500 mb-1">To</label>
        <input type="date" name="to" value="{{ request('to') }}" class="{{ $field }} [color-scheme:dark]">
    </div>
    <button type="submit" class="px-5 py-2.5 bg-gray-700 hover:bg-gray-600 text-white text-sm rounded-xl transition-colors">Filter</button>
    @if($filtered)
        <a href="{{ $action }}" class="px-5 py-2.5 border border-gray-600 text-gray-300 text-sm rounded-xl hover:border-gray-500 transition-colors">Clear</a>
    @endif
    @if($export)
        <x-admin.export-button :href="$action . '?' . http_build_query(array_merge(request()->query(), ['export' => 1]))" class="ml-auto" />
    @endif
</form>
