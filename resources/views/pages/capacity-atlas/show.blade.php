@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/trade-data.css') }}?v={{ filemtime(public_path('css/trade-data.css')) }}">
<link rel="stylesheet" href="{{ asset('css/capacity-atlas.css') }}?v={{ filemtime(public_path('css/capacity-atlas.css')) }}">
@php
    $P = $payload['product'];
    $Y = $payload['years'];
    $L = $payload['last'];
    $E = count($Y) - 1;
    $h = $payload['hero'];
    $c = $payload['counts'];
    $step = $payload['step'];
    $num = fn ($v) => number_format((float) $v, $P['decimals']);
@endphp

<div class="td-page" id="caApp">
    <section class="td-hero">
        <div class="td-container">
            <nav class="td-crumbs" aria-label="Breadcrumb">
                <a href="/">Home</a><span>/</span><a href="/reports">Reports</a><span>/</span><a href="{{ url('/capacity-atlas') }}">Capacity Atlas</a><span>/</span><span>{{ $P['name'] }}</span>
            </nav>
            <div class="td-hero-in">
                <div>
                    <div class="td-eyebrow">Production intelligence{{ $P['vertical'] ? ' · ' . $P['vertical'] : '' }}</div>
                    <h1>{{ $P['short'] }} <span>capacity</span></h1>
                    <p>{{ $P['summary'] ?: 'Where ' . $P['short'] . ' is made: production capacity and output plant by plant across the globe.' }}</p>
                </div>
                <div class="td-stats">
                    <div><b>{{ $num($h['capacity']) }}</b><span>{{ $P['unit'] }}, {{ $Y[$L] }}</span></div>
                    <div><b>{{ $h['plants'] }}</b><span>plants tracked</span></div>
                    <div><b>{{ $h['countries'] }}</b><span>countries</span></div>
                    <div><b>{{ $Y[0] }}–{{ $Y[$E] }}</b><span>{{ $L < $E ? $Y[$L + 1] . '+ forecast' : 'actual' }}</span></div>
                </div>
            </div>
        </div>
    </section>

    <div class="td-container" style="padding-top:22px;padding-bottom:64px">
        @if(count($others))
            <nav class="ca-prods" aria-label="Other Capacity Atlas products">
                <a class="ca-prod" aria-selected="true" aria-current="page" href="{{ url('/capacity-atlas/' . $P['slug']) }}"><small>{{ $P['vertical'] ?: 'Product' }}</small><b>{{ $P['name'] }}</b><span>{{ $h['plants'] }} plants · {{ $h['countries'] }} countries</span></a>
                @foreach(array_slice($others, 0, 3) as $o)
                    <a class="ca-prod" href="{{ url('/capacity-atlas/' . $o['slug']) }}"><small>{{ $o['vertical'] ?: 'Product' }}</small><b>{{ $o['name'] }}</b><span>{{ $o['plants'] }} plants · {{ $o['countries'] }} countries · {{ number_format($o['capacity']) }} {{ $o['unit'] }} in {{ $o['ref_year'] }}</span></a>
                @endforeach
            </nav>
        @endif

        <div class="td-main" style="margin-top:18px">
            <section class="td-card ca-mapcard">
                <div class="ca-maphead">
                    <div>
                        <h2>Where the factories are</h2>
                        <p class="td-lede">Every plant we track, sized by capacity. {{ $c['named'] }} of {{ $c['plants'] }} plants are open in this free view; hover or tap a plant for details.</p>
                    </div>
                    <div class="td-legend" id="caMapLegend"></div>
                </div>
                <div class="ca-mapgrid">
                    <div class="ca-map" id="caMap"><svg id="caMapSvg" role="img" aria-label="World map of {{ $P['short'] }} plants"></svg><div class="ca-tip" id="caTip" hidden></div></div>
                    <aside class="ca-side">
                        <div class="ca-big">
                            <small>Global capacity, {{ $Y[$L] }}</small>
                            <b>{{ $num($h['capacity']) }}</b>
                            <span>{{ $P['unit'] }} across {{ $h['operating'] }} operating plants in {{ $h['countries'] }} countries</span>
                        </div>
                        <h3>Capacity by region</h3>
                        <div id="caRegions"></div>
                        <div id="caPick" class="ca-pick"></div>
                    </aside>
                </div>
            </section>

            <div class="ca-kpis" id="caKpis"></div>

            <section class="td-two">
                <div class="td-card">
                    <h2>Capacity and production, {{ $Y[0] }}–{{ $Y[$E] }}</h2>
                    <p class="td-lede">Global capacity (bars) and production (dots), {{ $P['unit'] }}. 1 year in {{ $step }} is open.</p>
                    <div class="td-legend"><span><i style="background:#cfe6fa"></i>Capacity</span><span><i style="background:#0783df;height:3px"></i>Production</span><span><i style="background:repeating-linear-gradient(45deg,#d5dee9 0 3px,transparent 3px 6px)"></i>Locked</span>@if($L < $E)<span>Shaded years are forecasts</span>@endif</div>
                    <div class="ca-fig" id="caTrend"><svg id="caTrendSvg" role="img" aria-label="Capacity and production by year"></svg></div>
                </div>
                <div class="td-card">
                    <h2>How capacity changes to {{ $Y[$E] }}</h2>
                    <p class="td-lede">From {{ $Y[$L] }} capacity to {{ $Y[$E] }}: new plants, expansions and closures already announced.</p>
                    <div class="ca-fig" id="caWf"><svg id="caWfSvg" role="img" aria-label="Capacity bridge to {{ $Y[$E] }}"></svg></div>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2>Capacity by country</h2>
                    <p class="td-lede">Capacity in {{ $Y[$L] }}, {{ $P['unit'] }}, with the number of plants. 1 in {{ $step }} values open.</p>
                    <div class="ca-bars" id="caCty"></div>
                </div>
                <div class="td-card">
                    <h2>Largest producers</h2>
                    <p class="td-lede">Capacity owned in {{ $Y[$L] }}, {{ $P['unit'] }}. {{ $c['named_companies'] }} of {{ $c['companies'] }} companies named.</p>
                    <div class="ca-bars" id="caCo"></div>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2>Utilisation by region</h2>
                    <p class="td-lede">Production as a share of capacity, by region and year. Darker means plants run closer to full.</p>
                    <div class="ca-heat" id="caHeat"><p class="ca-hint">No production figures for this product.</p></div>
                </div>
                <div class="td-card">
                    <h2>New plants, expansions and closures</h2>
                    <p class="td-lede">Announced and completed changes, {{ $payload['pipeline']['from'] }}–{{ $Y[$E] }}, with capacity added or removed ({{ $P['unit'] }}).</p>
                    <div id="caPipe" class="ca-pipe"></div>
                </div>
            </section>

            <section class="td-card">
                <div class="ca-tblhead">
                    <div>
                        <h2>Plant list</h2>
                        <p class="td-lede" id="caTblLede"></p>
                    </div>
                    <label class="ca-filter">Region <select id="caRegionSel"></select></label>
                </div>
                <div class="td-tbl"><table id="caTbl"></table></div>
                <div class="ca-unlock"><span><b>{{ $c['plants'] - $c['named'] }} of {{ $c['plants'] }} plants and {{ $step - 1 }} in {{ $step }} figures are locked.</b> Owners, exact sites, status, capacity and production come with the full data.</span><button type="button" class="td-btn" data-open>Unlock all plants</button></div>
            </section>

            <div class="td-cta">
                <div>
                    <h2>Get every plant and figure for {{ $P['name'] }}</h2>
                    <p>All {{ $c['plants'] }} plants with owner, exact location, status, capacity and production {{ $Y[0] }}–{{ $Y[$E] }}, the full project pipeline and the Excel data. An analyst will contact you within one business day.</p>
                </div>
                <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
                    <button type="button" class="td-btn" data-open>Request full data</button>
                    @if($P['report_url'])<a href="{{ $P['report_url'] }}" class="ca-report">Read the full market report &rarr;</a>@endif
                </div>
            </div>

            @if(count($others) > 3)
                <div class="td-card">
                    <h2>More products in Capacity Atlas</h2>
                    <div class="ca-grid" style="padding:14px 0 0">
                        @foreach(array_slice($others, 3) as $o)
                            <a href="{{ url('/capacity-atlas/' . $o['slug']) }}" class="td-card ca-pcard" style="padding:16px">
                                <div><div class="td-eyebrow">{{ $o['vertical'] }}</div><h3 style="font-size:16px">{{ $o['name'] }}</h3></div>
                                <p>{{ $o['plants'] }} plants · {{ $o['countries'] }} countries</p>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div id="tdModal"></div>
</div>

<script id="caData" type="application/json">{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/capacity-world.js') }}?v={{ filemtime(public_path('js/capacity-world.js')) }}" defer></script>
<script src="{{ asset('js/capacity-atlas.js') }}?v={{ filemtime(public_path('js/capacity-atlas.js')) }}" defer></script>
@endsection
