{{-- Small banner at the top of a report's Overview tab. Expects $ptTracker. --}}
<link rel="stylesheet" href="{{ asset('css/price-tracker.css') }}?v={{ filemtime(public_path('css/price-tracker.css')) }}">
@php
    $s = $ptTracker['series'][0];
    $free = array_values(array_filter($s['points'], fn ($p) => $p[0] <= now()->format('Y-m')));
    $last = end($free);
@endphp
@if($last)
<div class="pt-teaser">
    <div>
        <div class="t">Live price tracker · {{ $s['name'] }}</div>
        <div class="v">{{ $ptTracker['name'] }}: ${{ number_format($last[1], max(0, min(4, $ptTracker['dp']))) }}/{{ $ptTracker['unit'] }}
            @if($last[2] !== null)
                <span style="font-size:14px;color:{{ $last[2] >= 0 ? '#16a34a' : '#dc2626' }}">{{ $last[2] >= 0 ? '▲' : '▼' }} {{ number_format(abs($last[2]), 1) }}%</span>
            @endif
            <span style="font-size:13px;font-weight:400;color:#6b7280">{{ \Carbon\Carbon::createFromFormat('Y-m-d', $last[0] . '-01')->format('M Y') }}</span>
        </div>
    </div>
    <a href="?tab=price-tracker">View price history & forecast →</a>
</div>
@endif
