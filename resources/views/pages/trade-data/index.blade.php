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
                @if($hero['pages'])
                    <div class="td-stats">
                        <div><b>{{ $hero['pages'] }}</b><span>trade data {{ $hero['pages'] === 1 ? 'page' : 'pages' }}</span></div>
                        <div><b>{{ number_format($hero['hs_lines']) }}</b><span>HS lines</span></div>
                        @if($hero['latest'])<div><b>{{ \Carbon\Carbon::createFromFormat('Y-m-d', $hero['latest'] . '-01')->format('M Y') }}</b><span>latest free data</span></div>@endif
                    </div>
                @endif
            </div>
        </div>
    </section>

    <div class="td-container">
        {{-- Search bar --}}
        <form method="GET" action="{{ url('/trade-data') }}" class="td-search-bar" role="search">
            <label class="td-search-wrap">
                <svg viewBox="0 0 24 24" aria-hidden="true" class="td-search-icon"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" value="{{ $q }}" placeholder="Search by product, HS code or country…" autocomplete="off" aria-label="Search trade data">
                @if($q)
                    <a href="{{ url('/trade-data') }}" class="td-search-clear" aria-label="Clear search">&#x2715;</a>
                @endif
            </label>
            <button type="submit" class="td-btn">Search</button>
        </form>

        @if($datasets->count())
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

            {{-- Pagination --}}
            @if($datasets->hasPages())
                <nav class="td-pagination" aria-label="Trade data pages">
                    @if($datasets->onFirstPage())
                        <span class="td-page-btn disabled" aria-disabled="true">&#8592; Prev</span>
                    @else
                        <a class="td-page-btn" href="{{ $datasets->previousPageUrl() }}">&#8592; Prev</a>
                    @endif

                    {{-- First, last and the pages either side of the current one; gaps become … --}}
                    @php($cur = $datasets->currentPage())
                    @php($shown = collect([1, $datasets->lastPage()])->merge(range(max(1, $cur - 1), min($datasets->lastPage(), $cur + 1)))->unique()->sort()->values())
                    @foreach($shown as $i => $p)
                        @if($i > 0 && $p - $shown[$i - 1] > 1)
                            <span class="td-page-btn gap" aria-hidden="true">&hellip;</span>
                        @endif
                        @if($p == $cur)
                            <span class="td-page-btn current" aria-current="page">{{ $p }}</span>
                        @else
                            <a class="td-page-btn" href="{{ $datasets->url($p) }}">{{ $p }}</a>
                        @endif
                    @endforeach

                    @if($datasets->hasMorePages())
                        <a class="td-page-btn" href="{{ $datasets->nextPageUrl() }}">Next &#8594;</a>
                    @else
                        <span class="td-page-btn disabled" aria-disabled="true">Next &#8594;</span>
                    @endif
                </nav>
            @endif

        @else
            <div style="padding:60px 20px 80px;text-align:center">
                @if($q)
                    <p class="td-lede" style="margin:auto">No trade data found for &ldquo;{{ $q }}&rdquo;. Try a different keyword or <a href="{{ url('/trade-data') }}" style="color:#0783df">view all</a>.</p>
                @else
                    <p class="td-lede" style="margin:auto">Trade data is being prepared. Please check back soon, or <a href="/contact-us" style="color:#0783df">contact us</a> for import-export data.</p>
                @endif
            </div>
        @endif
    </div>
</div>

<style>
.td-search-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 32px 0 24px;
    max-width: 640px;
}
.td-search-wrap {
    position: relative;
    flex: 1;
    display: flex;
    align-items: center;
}
.td-search-wrap input[type="search"] {
    width: 100%;
    padding: 10px 36px 10px 40px;
    border: 1.5px solid var(--border, #e2e8f0);
    border-radius: 8px;
    font-size: 15px;
    background: var(--card-bg, #fff);
    color: var(--text, #1a202c);
    outline: none;
    transition: border-color .2s;
}
.td-search-wrap input[type="search"]:focus { border-color: #0783df; }
.td-search-icon {
    position: absolute;
    left: 11px;
    width: 18px;
    height: 18px;
    stroke: #94a3b8;
    fill: none;
    stroke-width: 2;
    stroke-linecap: round;
    pointer-events: none;
}
.td-search-clear {
    position: absolute;
    right: 10px;
    color: #94a3b8;
    font-size: 14px;
    text-decoration: none;
    line-height: 1;
}
.td-search-clear:hover { color: #ef4444; }
/* Hide the browser's own clear (x) button; the page has its own clear link */
.td-search-wrap input[type="search"]::-webkit-search-cancel-button,
.td-search-wrap input[type="search"]::-webkit-search-decoration { -webkit-appearance: none; appearance: none; display: none; }
.td-search-wrap input[type="search"]::-ms-clear { display: none; width: 0; height: 0; }

/* Pagination */
.td-pagination {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 6px;
    margin: 36px 0 48px;
}
.td-page-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    height: 38px;
    padding: 0 12px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    border: 1.5px solid var(--border, #e2e8f0);
    background: var(--card-bg, #fff);
    color: var(--text, #1a202c);
    text-decoration: none;
    transition: background .15s, border-color .15s, color .15s;
    cursor: pointer;
}
a.td-page-btn:hover { background: #eff6ff; border-color: #0783df; color: #0783df; }
.td-page-btn.current { background: #0783df; border-color: #0783df; color: #fff; }
.td-page-btn.disabled { opacity: .45; cursor: default; }
.td-page-btn.gap { border-color: transparent; background: none; cursor: default; }
</style>
@endsection
