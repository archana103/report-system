@extends('layouts.admin')

@section('header_title', 'Price Trackers')

@section('content')
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">

    <div class="relative z-10 max-w-6xl mx-auto space-y-6">

        {{-- Header --}}
        <div class="flex items-center justify-between">
            <h1 class="text-3xl font-medium bg-clip-text text-transparent bg-gradient-to-r from-indigo-400 to-purple-500">
                Price Trackers
            </h1>
            <a href="{{ route('admin.price-trackers.create') }}"
               class="flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white text-sm font-semibold rounded-xl transition-all shadow-lg">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Add Tracker
            </a>
        </div>

        @include('admin.price_trackers._alerts')

        {{-- Filters --}}
        <form method="GET" class="flex gap-3 flex-wrap">
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Search commodity..."
                   class="bg-gray-900/60 border border-gray-700 text-white placeholder-gray-500 rounded-xl px-4 py-2 text-sm focus:outline-none focus:border-indigo-500 w-64">
            <select name="category"
                    class="bg-gray-900/60 border border-gray-700 text-white rounded-xl px-4 py-2 text-sm focus:outline-none focus:border-indigo-500">
                <option value="">All Categories</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat }}" {{ request('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                @endforeach
            </select>
            <button type="submit"
                    class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium rounded-xl transition-all">
                Filter
            </button>
            @if(request()->hasAny(['search','category']))
                <a href="{{ route('admin.price-trackers.index') }}"
                   class="px-5 py-2 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">
                    Clear
                </a>
            @endif
        </form>

        {{-- Table --}}
        <div class="overflow-x-auto rounded-2xl border border-gray-700">
            <table class="w-full text-sm text-gray-200">
                <thead class="bg-gray-900/60 text-gray-400 uppercase text-xs tracking-wider">
                    <tr>
                        <th class="px-5 py-3 text-left">Commodity</th>
                        <th class="px-5 py-3 text-left">Category</th>
                        <th class="px-5 py-3 text-left">Unit</th>
                        <th class="px-5 py-3 text-left">Regions</th>
                        <th class="px-5 py-3 text-left">Status</th>
                        <th class="px-5 py-3 text-left">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-700/50">
                    @forelse($trackers as $tracker)
                        <tr class="hover:bg-white/5 transition-colors">
                            <td class="px-5 py-4">
                                <div class="font-medium text-white">{{ $tracker->name }}</div>
                                <div class="text-xs text-amber-400/80 mt-0.5">{{ optional($tracker->report)->name ?? 'No linked report' }}</div>
                                <div class="text-xs text-gray-600 mt-0.5">/price-tracker/{{ $tracker->slug }}</div>
                            </td>
                            <td class="px-5 py-4">
                                @if($tracker->category)
                                <span class="px-2 py-1 rounded-lg bg-indigo-500/15 text-indigo-300 text-xs font-medium">
                                    {{ $tracker->category }}
                                </span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-gray-300">
                                {{ $tracker->currency }}/{{ $tracker->unit }}
                            </td>
                            <td class="px-5 py-4 text-gray-400 text-xs">
                                @forelse($tracker->regionSeries as $s)
                                    <div>{{ $s->region_label }} <span class="{{ $s->monthly_prices_count ? 'text-emerald-400' : 'text-rose-400' }}">· {{ $s->monthly_prices_count ?: 'no data' }}{{ $s->monthly_prices_count ? ' months' : '' }}</span></div>
                                @empty
                                    <span class="text-rose-400">No regions</span>
                                @endforelse
                            </td>
                            <td class="px-5 py-4">
                                <form action="{{ route('admin.price-trackers.toggle', $tracker) }}" method="POST">
                                    @csrf
                                    <button type="submit"
                                            class="px-3 py-1 rounded-lg text-xs font-semibold transition-all
                                            {{ $tracker->is_active
                                                ? 'bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30'
                                                : 'bg-gray-600/30 text-gray-400 hover:bg-gray-600/50' }}">
                                        {{ $tracker->is_active ? 'Active' : 'Inactive' }}
                                    </button>
                                </form>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('admin.price-trackers.edit', $tracker) }}"
                                       class="text-indigo-400 hover:text-indigo-300 text-xs font-medium transition-colors">
                                        Edit
                                    </a>
                                    <form action="{{ route('admin.price-trackers.destroy', $tracker) }}" method="POST"
                                          onsubmit="return confirm('Delete {{ addslashes($tracker->name) }}? This will remove all price data.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-400 hover:text-rose-300 text-xs font-medium transition-colors">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-gray-500">
                                No price trackers yet.
                                <a href="{{ route('admin.price-trackers.create') }}" class="text-indigo-400 hover:text-indigo-300 ml-1">Add one</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($trackers->hasPages())
            <div class="flex justify-center pt-2">
                {{ $trackers->links() }}
            </div>
        @endif

    </div>
</div>
@endsection
