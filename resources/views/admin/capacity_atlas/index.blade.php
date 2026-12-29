@extends('layouts.admin')

@section('header_title', 'Capacity Atlas')

@section('content')
@php($fmt = fn ($v) => $v === null ? '—' : ($v >= 100 ? number_format($v) : rtrim(rtrim(number_format($v, 1), '0'), '.')))
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">
    <div class="relative z-10 max-w-6xl mx-auto space-y-6">

        <div class="flex items-center justify-between gap-4 flex-wrap">
            <div>
                <h1 class="text-3xl font-medium bg-clip-text text-transparent bg-gradient-to-r from-indigo-400 to-purple-500">Capacity Atlas</h1>
                <p class="text-gray-400 text-sm mt-1">Production capacity and output by factory location, one page per product.</p>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.capacity-atlas.template') }}" class="px-4 py-2.5 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Upload format</a>
                <x-admin.add-button :href="route('admin.capacity-atlas.create')">Add Product</x-admin.add-button>
            </div>
        </div>

        @include('admin.price_trackers._alerts')

        <form method="GET" class="flex gap-3 flex-wrap">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search product, Product Code or report…"
                   class="bg-gray-900/60 border border-gray-700 text-white placeholder-gray-500 rounded-xl px-4 py-2 text-sm focus:outline-none focus:border-indigo-500 w-72">
            <select name="vertical" class="bg-gray-900/60 border border-gray-700 text-white rounded-xl px-4 py-2 text-sm focus:outline-none focus:border-indigo-500">
                <option value="">All verticals</option>
                @foreach($verticals as $v)<option value="{{ $v }}" {{ request('vertical') === $v ? 'selected' : '' }}>{{ $v }}</option>@endforeach
            </select>
            <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium rounded-xl transition-all">Filter</button>
            @if(request()->hasAny(['search', 'vertical']))
                <a href="{{ route('admin.capacity-atlas.index') }}" class="px-5 py-2 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Clear</a>
            @endif
        </form>

        <div class="overflow-x-auto rounded-2xl border border-gray-700">
            <table class="w-full text-sm text-gray-200">
                <thead class="bg-gray-900/60 text-gray-400 uppercase text-xs tracking-wider">
                    <tr>
                        <th class="px-5 py-3 text-left">Product</th>
                        <th class="px-5 py-3 text-left">Data</th>
                        <th class="px-5 py-3 text-left">Capacity</th>
                        <th class="px-5 py-3 text-left">Free</th>
                        <th class="px-5 py-3 text-left">Leads</th>
                        <th class="px-5 py-3 text-left">Status</th>
                        <th class="px-5 py-3 text-left">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-700/50">
                    @forelse($products as $p)
                        @php($s = $p->stats ?? [])
                        <tr class="hover:bg-white/5 transition-colors">
                            <td class="px-5 py-4">
                                <div class="font-medium text-white">{{ $p->name }}</div>
                                <div class="text-xs text-amber-400/80 mt-0.5">{{ optional($p->report)->name ?? 'No linked report' }}</div>
                                <div class="text-xs text-gray-600 mt-0.5">{{ $p->product_code }} · {{ $p->vertical ?: 'No vertical' }} · /capacity-atlas/{{ $p->slug }}</div>
                            </td>
                            <td class="px-5 py-4 text-xs text-gray-400">
                                @if(!empty($s['plants']))
                                    <div>{{ $s['plants'] }} plants · {{ $s['countries'] }} countries</div>
                                    <div>{{ $s['first_year'] }}–{{ $s['last_year'] }} · actual to {{ $p->last_actual_year }}</div>
                                    <div>{{ $s['pipeline'] }} projects in the pipeline</div>
                                @else
                                    <span class="text-rose-400">No data uploaded</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-xs text-gray-400">
                                @if(isset($s['capacity']))
                                    <div class="text-gray-200 text-sm">{{ $fmt($s['capacity']) }} <span class="text-gray-500 text-xs">{{ $p->unit }}</span></div>
                                    <div>{{ $s['ref_year'] }}@if($s['utilisation'] !== null) · {{ $s['utilisation'] }}% used @endif</div>
                                    @if($s['capacity_growth'] !== null)<div class="{{ $s['capacity_growth'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $s['capacity_growth'] >= 0 ? '+' : '' }}{{ $s['capacity_growth'] }}% by {{ $s['last_year'] }}</div>@endif
                                @else
                                    <span class="text-gray-500">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-gray-300">{{ \App\Models\CapacityProduct::OPEN_PERCENT }}%</td>
                            <td class="px-5 py-4">
                                <a href="{{ route('admin.capacity-atlas-leads.index', ['product' => $p->id]) }}" class="text-indigo-400 hover:text-indigo-300">{{ $p->leads_count }}</a>
                            </td>
                            <td class="px-5 py-4">
                                <form action="{{ route('admin.capacity-atlas.toggle', $p) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3 py-1 rounded-lg text-xs font-semibold transition-all {{ $p->is_active ? 'bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30' : 'bg-gray-600/30 text-gray-400 hover:bg-gray-600/50' }}">{{ $p->is_active ? 'Active' : 'Inactive' }}</button>
                                </form>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2">
                                    <x-admin.icon-edit :href="route('admin.capacity-atlas.edit', $p)" />
                                    <x-admin.icon-delete :action="route('admin.capacity-atlas.destroy', $p)" title="Delete product" :message="'Delete ' . $p->name . ' and its data? Leads are kept.'" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-12 text-center text-gray-500">No Capacity Atlas products yet. <a href="{{ route('admin.capacity-atlas.create') }}" class="text-indigo-400 hover:text-indigo-300 ml-1">Add one</a></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($products->hasPages())
            <div class="flex justify-center pt-2">{{ $products->links() }}</div>
        @endif
    </div>
</div>
@endsection
