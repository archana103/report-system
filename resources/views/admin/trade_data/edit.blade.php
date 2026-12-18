@extends('layouts.admin')

@section('header_title', 'Edit Trade Data')

@section('content')
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">
    <div class="relative z-10 max-w-3xl mx-auto space-y-6">
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.trade-datasets.index') }}" class="text-gray-500 hover:text-gray-300 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <h1 class="text-3xl font-medium bg-clip-text text-transparent bg-gradient-to-r from-indigo-400 to-purple-500">{{ $dataset->title }}</h1>
            </div>
            <span class="px-3 py-1 rounded-lg text-xs font-semibold {{ $dataset->is_active ? 'bg-emerald-500/20 text-emerald-400' : 'bg-gray-600/30 text-gray-400' }}">{{ $dataset->is_active ? 'Active' : 'Inactive' }}</span>
        </div>

        @if(session('success'))
            <div class="bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 p-4 rounded-xl text-sm">{{ session('success') }}</div>
        @endif
        @include('admin.price_trackers._alerts')

        @include('admin.trade_data._form', ['dataset' => $dataset, 'hsLines' => $hsLines])

        {{-- Upload history --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-3">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">Upload history</h2>
            @forelse($dataset->imports as $imp)
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm border-b border-gray-800 last:border-0 pb-2">
                    <span class="text-gray-200">{{ $imp->original_filename }}
                        @if($imp->storage_path)
                            <a href="{{ route('admin.trade-data-imports.download', $imp) }}" class="ml-2 text-xs text-indigo-400 hover:text-indigo-300">Download from S3</a>
                        @else
                            <span class="ml-2 text-xs text-amber-400">not saved to S3</span>
                        @endif
                    </span>
                    <span class="text-gray-500 text-xs">{{ number_format($imp->monthly_rows) }} monthly · {{ number_format($imp->partner_rows) }} partner · {{ number_format($imp->shipment_rows) }} shipments · {{ $imp->created_at->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} IST</span>
                </div>
            @empty
                <p class="text-sm text-gray-500">No uploads yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
