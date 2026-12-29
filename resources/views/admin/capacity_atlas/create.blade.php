@extends('layouts.admin')

@section('header_title', 'Add Capacity Atlas Product')

@section('content')
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">
    <div class="relative z-10 max-w-3xl mx-auto space-y-6">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.capacity-atlas.index') }}" class="text-gray-500 hover:text-gray-300 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <h1 class="text-3xl font-medium bg-clip-text text-transparent bg-gradient-to-r from-indigo-400 to-purple-500">Add Capacity Atlas Product</h1>
        </div>
        @include('admin.price_trackers._alerts')
        @include('admin.capacity_atlas._form', ['product' => null])
    </div>
</div>
@endsection
