@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/trade-data.css') }}?v={{ filemtime(public_path('css/trade-data.css')) }}">
@php
    $s = $dataset->stats ?? [];
    $fmtMonth = fn ($m) => $m ? \Carbon\Carbon::createFromFormat('Y-m-d', $m . '-01')->format('M Y') : '';
@endphp

<div class="td-page" id="tdApp">
    <section class="td-hero">
        <div class="td-container">
            <nav class="td-crumbs" aria-label="Breadcrumb">
                <a href="/">Home</a><span>/</span><a href="/reports">Reports</a><span>/</span><a href="{{ url('/trade-data') }}">Trade Data</a><span>/</span><span>{{ $dataset->title }}</span>
            </nav>
            <div class="td-hero-in">
                <div>
                    <div class="td-eyebrow">Live Trade Intelligence · {{ $dataset->reporter_country }}</div>
                    <h1>{{ $dataset->title }}</h1>
                    <p>{{ $dataset->summary ?: 'Monthly customs-level import and export values, volumes, partner countries, ports and shipment records by HS code.' }}</p>
                </div>
                <div class="td-stats">
                    <div><b>{{ $s['hs_lines'] ?? 0 }}</b><span>HS lines</span></div>
                    @if(!empty($s['partners']))<div><b>{{ $s['partners'] }}</b><span>partner countries</span></div>@endif
                    <div><b>{{ $s['months'] ?? 0 }}</b><span>months of history</span></div>
                    <div><b>{{ $fmtMonth($s['month_to'] ?? null) }}</b><span>latest free data</span></div>
                </div>
            </div>
        </div>
    </section>

    <div class="td-ticker" aria-label="Latest month by HS line"><div class="td-ticker-in" id="tdTicker"></div></div>

    <div class="td-container td-layout">
        <aside class="td-card td-side">
            <input class="td-search" id="tdSearch" type="search" placeholder="Search HS code or product…" aria-label="Search HS lines">
            <div class="td-seg" role="group" aria-label="Trade flow">
                <button type="button" data-flow="Import" aria-pressed="true">Imports</button>
                <button type="button" data-flow="Export" aria-pressed="false">Exports</button>
            </div>
            <div class="td-list" id="tdList">
                {{-- Filled by the script; this list is for search engines and visitors without JavaScript --}}
                @foreach($payload['lines'] as $l)
                    <div class="td-item"><span><span class="nm">{{ $l['product'] }}</span><br><span class="ct">HS {{ $l['code'] }}</span></span></div>
                @endforeach
            </div>
        </aside>

        <section class="td-main" id="tdMain">
            <div class="td-card">
                <h2 id="tdTitle">{{ $dataset->title }}</h2>
                <p class="td-lede" id="tdLede">Monthly import and export value. The latest months are open; the full history unlocks on request.</p>
                <div class="td-trend">
                    <div>
                        <div class="td-legend"><span><i style="background:var(--td-imp)"></i>Imports</span><span><i style="background:var(--td-exp)"></i>Exports</span><span><i style="background:var(--td-lock)"></i>Locked months</span></div>
                        <div class="td-fig" id="tdTrend"><svg id="tdTrendSvg" role="img" aria-label="Monthly imports and exports"></svg>
                            <div class="td-unlock" id="tdTrendLock" style="display:none"><b id="tdTrendLockTxt"></b><span class="td-tag">Full history, volumes and unit values</span><button type="button" class="td-btn" data-open>Unlock history</button></div>
                        </div>
                    </div>
                    <div class="td-kpis" id="tdKpis"></div>
                </div>
            </div>

            <div class="td-card">
                <h2 id="tdHeatTitle">Seasonality heatmap</h2>
                <p class="td-lede" id="tdHeatLede"></p>
                <div class="td-legend" id="tdHeatLegend"></div>
                <div class="td-fig" id="tdHeat" style="min-height:360px"><svg id="tdHeatSvg" role="img" aria-label="Heatmap of monthly value by HS line"></svg></div>
            </div>

            <div class="td-two">
                <div class="td-card">
                    <h2>HS line mix</h2>
                    <p class="td-lede" id="tdMixLede"></p>
                    <div class="td-fig" id="tdMix" style="min-height:360px"><svg id="tdMixSvg" role="img" aria-label="Treemap of HS line shares"></svg></div>
                </div>
                <div class="td-card">
                    <h2>Trade balance by HS line</h2>
                    <p class="td-lede" id="tdBalLede"></p>
                    <div class="td-rows" id="tdBal"></div>
                </div>
            </div>

            <div class="td-card">
                <h2>Top partner countries</h2>
                <p class="td-lede" id="tdPartLede"></p>
                <div class="td-rows" id="tdPartners"></div>
            </div>

            <div class="td-card" id="tdFlowCard">
                <h2>Partner-to-port flows</h2>
                <p class="td-lede" id="tdFlowLede"></p>
                <div class="td-fig" id="tdFlow" style="min-height:400px"><svg id="tdFlowSvg" role="img" aria-label="Partner countries to ports"></svg></div>
            </div>

            <div class="td-card" id="tdBubCard">
                <h2>Price or volume: what is driving growth</h2>
                <p class="td-lede" id="tdBubLede"></p>
                <div class="td-fig" id="tdBub" style="min-height:380px"><svg id="tdBubSvg" role="img" aria-label="Value change against volume change"></svg></div>
            </div>

            <div class="td-card">
                <h2>Shipment records</h2>
                <p class="td-lede" id="tdShipLede"></p>
                <div class="td-tbl"><table>
                    <thead><tr><th>Date</th><th>Record</th><th>Partner</th><th>Port</th><th>Buyer</th><th>Supplier</th><th class="r">Quantity</th><th class="r">Unit value</th><th class="r">Value (USD)</th><th>Mode</th></tr></thead>
                    <tbody id="tdShip"><tr><td colspan="10">Loading…</td></tr></tbody>
                </table></div>
                <div class="td-pager"><span id="tdPage"></span><span style="display:flex;gap:8px"><button type="button" class="td-btn ghost" id="tdPrev">Previous</button><button type="button" class="td-btn ghost" id="tdNext">Next</button></span></div>
            </div>

            <div class="td-cta">
                <div>
                    <h2>See the other {{ 100 - $dataset->open_percent }}%</h2>
                    <p>Full shipment records, the complete monthly history, partner and port splits, buyer and supplier detail, delivered as an Excel export. Our sales team will contact you within one business day.</p>
                </div>
                <button type="button" class="td-btn" data-open>Request full access</button>
            </div>

            @if(count($others))
                <div class="td-card">
                    <h2>More trade data</h2>
                    <div class="td-grid" style="padding:14px 0 0">
                        @foreach($others as $o)
                            <a href="{{ url('/trade-data/' . $o['slug']) }}" class="td-card td-dcard" style="padding:16px">
                                <div class="td-eyebrow">{{ $o['reporter'] }}</div>
                                <h3 style="font-size:16px">{{ $o['title'] }}</h3>
                                <div class="meta"><span class="td-chip">{{ $o['stats']['hs_lines'] ?? 0 }} HS lines</span></div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    </div>

    <div id="tdModal"></div>
</div>

<script id="tdData" type="application/json">{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/trade-data.js') }}?v={{ filemtime(public_path('js/trade-data.js')) }}" defer></script>
@endsection
