{{-- Server-rendered content for search engines and visitors without JavaScript.
     The page script replaces it with the interactive tracker. Only free months are listed. --}}
@php
    $s = $t['series'][0];
    $free = array_values(array_filter($s['points'], fn ($p) => $p[0] <= now()->format('Y-m')));
    $fmt = fn ($v) => '$' . number_format($v, max(0, min(4, $t['dp'])));
    $mLabel = fn ($m) => \Carbon\Carbon::createFromFormat('Y-m-d', $m . '-01')->format('M Y');
@endphp
<div class="pt-card">
    <div class="pt-head"><div>
        <h2>{{ $t['name'] }} Price Tracker</h2>
        <div class="pt-meta">{{ $t['category'] ? $t['category'] . ' · ' : '' }}USD/{{ $t['unit'] }} · {{ $s['name'] }} · last updated {{ $t['latest_month'] ? $mLabel($t['latest_month']) : '' }}</div>
    </div></div>
    @if(!empty($t['drivers']))
        <h3 style="margin-top:18px">What's driving prices</h3>
        <ul class="pt-drivers">@foreach($t['drivers'] as $d)<li>{{ $d }}</li>@endforeach</ul>
    @endif
    <h3 style="margin-top:18px">Price history · {{ $s['name'] }}</h3>
    <table class="pt-table">
        <thead><tr><th>Month</th><th class="r">Price (USD/{{ $t['unit'] }})</th><th class="r">Change MoM</th></tr></thead>
        <tbody>
        @foreach(array_reverse(array_slice($free, -12)) as $p)
            <tr><td>{{ $mLabel($p[0]) }}</td><td class="r">{{ $fmt($p[1]) }}</td><td class="r">{{ $p[2] === null ? '–' : number_format($p[2], 1) . '%' }}</td></tr>
        @endforeach
        </tbody>
    </table>
</div>
