@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/trade-data.css') }}?v={{ filemtime(public_path('css/trade-data.css')) }}">

<div class="td-page">
    <section class="td-hero">
        <div class="td-container">
            <nav class="td-crumbs" aria-label="Breadcrumb">
                <a href="/">Home</a><span>/</span><a href="/reports">Reports</a><span>/</span><span>Trade Data</span>
            </nav>
            <div class="td-hero-in">
                <div>
                    <div class="td-eyebrow">Live Trade Intelligence</div>
                    <h1>Import-Export <span>Trade Data</span></h1>
                    <p>Customs-level import and export values, volumes, partner countries, ports and shipment records by HS code, with analysis from Epignosis Insights analysts.</p>
                </div>
                @if(count($datasets))
                    @php($latest = collect($datasets)->pluck('stats.month_to')->filter()->max())
                    <div class="td-stats">
                        <div><b>{{ count($datasets) }}</b><span>trade data {{ count($datasets) === 1 ? 'page' : 'pages' }}</span></div>
                        <div><b>{{ collect($datasets)->sum(fn ($d) => $d['stats']['hs_lines'] ?? 0) }}</b><span>HS lines</span></div>
                        @if($latest)<div><b>{{ \Carbon\Carbon::createFromFormat('Y-m-d', $latest . '-01')->format('M Y') }}</b><span>latest free data</span></div>@endif
                    </div>
                @endif
            </div>
        </div>
    </section>

    <div class="td-container">
        @if(count($datasets))
            <div class="td-grid">
                @foreach($datasets as $d)
                    @php($s = $d['stats'] ?? [])
                    <a href="{{ url('/trade-data/' . $d['slug']) }}" class="td-card td-dcard">
                        <div class="td-eyebrow">{{ $d['reporter'] }}</div>
                        <h3>{{ $d['title'] }}</h3>
                        @if($d['summary'])<p>{{ \Illuminate\Support\Str::limit($d['summary'], 160) }}</p>@endif
                        <div class="meta">
                            <span class="td-chip">{{ $s['hs_lines'] ?? 0 }} HS lines</span>
                            @if(!empty($s['month_from']))<span class="td-chip">{{ \Carbon\Carbon::createFromFormat('Y-m-d', $s['month_from'] . '-01')->format('M Y') }} – {{ \Carbon\Carbon::createFromFormat('Y-m-d', $s['month_to'] . '-01')->format('M Y') }}</span>@endif
                            @if(!empty($s['partners']))<span class="td-chip">{{ $s['partners'] }} partner countries</span>@endif
                            @if(!empty($s['shipments']))<span class="td-chip">{{ number_format($s['shipments']) }} shipments</span>@endif
                        </div>
                    </a>
                @endforeach
            </div>
        @else
            <div style="padding:60px 20px 80px;text-align:center">
                <p class="td-lede" style="margin:auto">Trade data is being prepared. Please check back soon, or <a href="/contact-us" style="color:#0783df">contact us</a> for import-export data.</p>
            </div>
        @endif
    </div>
</div>
@endsection
