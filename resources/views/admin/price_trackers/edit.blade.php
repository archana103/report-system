@extends('layouts.admin')

@section('header_title', 'Edit Price Tracker')

@section('content')
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">
    <div class="relative z-10 max-w-3xl mx-auto space-y-6">

        <div class="flex items-center gap-3">
            <a href="{{ route('admin.price-trackers.index') }}" class="text-gray-500 hover:text-gray-300 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <h1 class="text-3xl font-medium bg-clip-text text-transparent bg-gradient-to-r from-indigo-400 to-purple-500">Edit: {{ $priceTracker->name }}</h1>
            <span class="ml-auto px-3 py-1 rounded-lg text-xs font-semibold {{ $priceTracker->is_active ? 'bg-emerald-500/20 text-emerald-400' : 'bg-gray-600/30 text-gray-400' }}">
                {{ $priceTracker->is_active ? 'Active' : 'Inactive' }}
            </span>
        </div>
        <p class="text-xs text-gray-500 -mt-3">Page address: /price-tracker/{{ $priceTracker->slug }}</p>

        @include('admin.price_trackers._alerts')

        @include('admin.price_trackers._form', [
            'tracker'    => $priceTracker,
            'report'     => $report,
            'isEdit'     => true,
            'formAction' => route('admin.price-trackers.update', $priceTracker),
            'method'     => 'PUT',
        ])
    </div>
</div>
@endsection
