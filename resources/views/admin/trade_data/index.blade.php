@extends('layouts.admin')

@section('header_title', 'Trade Data')

@section('content')
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">
    <div class="relative z-10 max-w-6xl mx-auto space-y-6">

        <div class="flex items-center justify-between gap-4 flex-wrap">
            <div>
                <h1 class="text-3xl font-medium bg-clip-text text-transparent bg-gradient-to-r from-indigo-400 to-purple-500">Trade Data</h1>
                <p class="text-gray-400 text-sm mt-1">Import-export pages on the website. Each page has its own title and is filled from one Trade Data Export workbook.</p>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.trade-datasets.template') }}" class="px-4 py-2.5 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Upload format</a>
                <x-admin.add-button :href="route('admin.trade-datasets.create')">Add Trade Data</x-admin.add-button>
            </div>
        </div>

        @include('admin.price_trackers._alerts')

        <form method="GET" class="flex gap-3 flex-wrap">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search title..."
                   class="bg-gray-900/60 border border-gray-700 text-white placeholder-gray-500 rounded-xl px-4 py-2 text-sm focus:outline-none focus:border-indigo-500 w-64">
            <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium rounded-xl transition-all">Search</button>
            @if(request('search'))
                <a href="{{ route('admin.trade-datasets.index') }}" class="px-5 py-2 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Clear</a>
            @endif
        </form>

        <div class="overflow-x-auto rounded-2xl border border-gray-700">
            <table class="w-full text-sm text-gray-200">
                <thead class="bg-gray-900/60 text-gray-400 uppercase text-xs tracking-wider">
                    <tr>
                        <th class="px-5 py-3 text-left">Title</th>
                        <th class="px-5 py-3 text-left">Data</th>
                        <th class="px-5 py-3 text-left">Free share</th>
                        <th class="px-5 py-3 text-left">Leads</th>
                        <th class="px-5 py-3 text-left">Status</th>
                        <th class="px-5 py-3 text-left">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-700/50">
                    @forelse($datasets as $d)
                        @php $s = $d->stats ?? []; @endphp
                        <tr class="hover:bg-white/5 transition-colors">
                            <td class="px-5 py-4">
                                <div class="font-medium text-white">{{ $d->title }}</div>
                                <div class="text-xs text-gray-500 mt-0.5">{{ $d->reporter_country }} · /trade-data/{{ $d->slug }}</div>
                            </td>
                            <td class="px-5 py-4 text-xs text-gray-400">
                                @if(!empty($s['months']))
                                    <div>{{ $s['hs_lines'] }} HS lines · {{ $s['months'] }} months</div>
                                    <div>{{ \Carbon\Carbon::parse($s['month_from'] . '-01')->format('M Y') }} – {{ \Carbon\Carbon::parse($s['month_to'] . '-01')->format('M Y') }}</div>
                                    <div>{{ $s['partners'] }} partners · {{ number_format($s['shipments']) }} shipments</div>
                                @else
                                    <span class="text-rose-400">No data uploaded</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-gray-300">{{ $d->open_percent }}%</td>
                            <td class="px-5 py-4">
                                <a href="{{ route('admin.trade-data-leads.index', ['dataset' => $d->id]) }}" class="text-indigo-400 hover:text-indigo-300">{{ $d->leads_count }}</a>
                            </td>
                            <td class="px-5 py-4">
                                <form action="{{ route('admin.trade-datasets.toggle', $d) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3 py-1 rounded-lg text-xs font-semibold transition-all {{ $d->is_active ? 'bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30' : 'bg-gray-600/30 text-gray-400 hover:bg-gray-600/50' }}">
                                        {{ $d->is_active ? 'Active' : 'Inactive' }}
                                    </button>
                                </form>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2">
                                    <x-admin.icon-edit :href="route('admin.trade-datasets.edit', $d)" />
                                    <x-admin.icon-delete :action="route('admin.trade-datasets.destroy', $d)" title="Delete trade data page" :message="'Delete ' . $d->title . ' and all its data? Leads are kept.'" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-gray-500">
                                No trade data pages yet.
                                <a href="{{ route('admin.trade-datasets.create') }}" class="text-indigo-400 hover:text-indigo-300 ml-1">Add one</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($datasets->hasPages())
            <div class="flex justify-center pt-2">{{ $datasets->links() }}</div>
        @endif
    </div>
</div>
@endsection
