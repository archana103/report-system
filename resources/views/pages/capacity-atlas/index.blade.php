@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/trade-data.css') }}?v={{ filemtime(public_path('css/trade-data.css')) }}">
<link rel="stylesheet" href="{{ asset('css/capacity-atlas.css') }}?v={{ filemtime(public_path('css/capacity-atlas.css')) }}">

<div class="td-page">
    <section class="td-hero">
        <div class="td-container">
            <nav class="td-crumbs" aria-label="Breadcrumb">
                <a href="/">Home</a><span>/</span><a href="/reports">Reports</a><span>/</span><span>Capacity Atlas</span>
            </nav>
            <div class="td-hero-in">
                <div>
                    <div class="td-eyebrow">Production intelligence</div>
                    <h1>Capacity <span>Atlas</span></h1>
                    <p>Where products are made: production capacity and output plant by plant across the globe, with owners, locations, utilisation and the new plants, expansions and closures to come.</p>
                </div>
                @if($hero['products'])
                    <div class="td-stats">
                        <div><b>{{ $hero['products'] }}</b><span>{{ $hero['products'] === 1 ? 'product' : 'products' }}</span></div>
                        <div><b>{{ number_format($hero['plants']) }}</b><span>plants tracked</span></div>
                        <div><b>{{ $hero['countries'] }}</b><span>countries</span></div>
                        @if($hero['first'])<div><b>{{ $hero['first'] }}–{{ $hero['last'] }}</b><span>capacity history and forecast</span></div>@endif
                    </div>
                @endif
            </div>
        </div>
    </section>

    @if($everything->count())
        <div class="td-ticker" aria-label="Global capacity by product"><div class="td-ticker-in">
            @foreach([1, 2] as $copy)
                @foreach($everything as $p)
                    <span class="td-it" @if($copy === 2) aria-hidden="true" @endif>{{ $p['short'] }} · {{ $p['ref_year'] }}<b>{{ number_format($p['capacity']) }}</b><span style="color:var(--td-muted)">{{ $p['unit'] }}</span></span>
                @endforeach
            @endforeach
        </div></div>
    @endif

    <div class="td-container">
        <div class="ca-tools">
            <form method="GET" action="{{ url('/capacity-atlas') }}" class="ca-search" role="search">
                <label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" name="q" value="{{ $q }}" placeholder="Search products or industries…" autocomplete="off" aria-label="Search products">
                    @if($q)<a href="{{ url('/capacity-atlas') . ($vertical ? '?vertical=' . urlencode($vertical) : '') }}" class="clr" aria-label="Clear search">&#x2715;</a>@endif
                </label>
                @if($vertical)<input type="hidden" name="vertical" value="{{ $vertical }}">@endif
                <button type="submit" class="td-btn">Search</button>
            </form>
            @if(count($verticals) > 1)
                <nav class="ca-cats" aria-label="Industry">
                    <a href="{{ url('/capacity-atlas') . ($q ? '?q=' . urlencode($q) : '') }}" aria-current="{{ $vertical === '' ? 'true' : 'false' }}">All</a>
                    @foreach($verticals as $v)
                        <a href="{{ url('/capacity-atlas') . '?' . http_build_query(array_filter(['q' => $q ?: null, 'vertical' => $v])) }}" aria-current="{{ $vertical === $v ? 'true' : 'false' }}">{{ $v }}</a>
                    @endforeach
                </nav>
            @endif
        </div>

        @if($products->count())
            <div class="ca-grid">
                @foreach($products as $p)
                    <a href="{{ url('/capacity-atlas/' . $p['slug']) }}" class="td-card ca-pcard">
                        <div>
                            <div class="td-eyebrow">{{ $p['vertical'] ?: 'Product' }}</div>
                            <h3>{{ $p['name'] }}</h3>
                        </div>
                        <div class="cap">{{ number_format($p['capacity']) }}<small>{{ $p['unit'] }} global capacity, {{ $p['ref_year'] }}</small></div>
                        @if($p['summary'])<p>{{ \Illuminate\Support\Str::limit($p['summary'], 150) }}</p>@endif
                        <div class="ca-facts">
                            <div><small>Plants</small><b>{{ $p['plants'] }}</b></div>
                            <div><small>Countries</small><b>{{ $p['countries'] }}</b></div>
                            <div><small>Utilisation</small><b class="ca-x">🔒 XX%</b></div>
                        </div>
                    </a>
                @endforeach
            </div>

            @if($products->hasPages())
                <nav class="td-pagination" aria-label="Capacity Atlas pages" style="display:flex;justify-content:center;flex-wrap:wrap;gap:6px;margin:30px 0 10px">
                    @if($products->onFirstPage())
                        <span class="td-btn ghost" aria-disabled="true" style="opacity:.45">&#8592; Prev</span>
                    @else
                        <a class="td-btn ghost" href="{{ $products->previousPageUrl() }}">&#8592; Prev</a>
                    @endif
                    @php($cur = $products->currentPage())
                    @php($shown = collect([1, $products->lastPage()])->merge(range(max(1, $cur - 1), min($products->lastPage(), $cur + 1)))->unique()->sort()->values())
                    @foreach($shown as $i => $pg)
                        @if($i > 0 && $pg - $shown[$i - 1] > 1)<span class="td-btn ghost" aria-hidden="true" style="border-color:transparent;background:none">&hellip;</span>@endif
                        @if($pg == $cur)
                            <span class="td-btn" aria-current="page">{{ $pg }}</span>
                        @else
                            <a class="td-btn ghost" href="{{ $products->url($pg) }}">{{ $pg }}</a>
                        @endif
                    @endforeach
                    @if($products->hasMorePages())
                        <a class="td-btn ghost" href="{{ $products->nextPageUrl() }}">Next &#8594;</a>
                    @else
                        <span class="td-btn ghost" aria-disabled="true" style="opacity:.45">Next &#8594;</span>
                    @endif
                </nav>
            @endif
        @else
            <div style="padding:60px 20px 40px;text-align:center">
                @if($q || $vertical)
                    <p class="td-lede" style="margin:auto">No product found{{ $q ? ' for “' . $q . '”' : '' }}{{ $vertical ? ' in ' . $vertical : '' }}. Try a different keyword or <a href="{{ url('/capacity-atlas') }}" style="color:#0783df">view all products</a>.</p>
                @else
                    <p class="td-lede" style="margin:auto">Capacity Atlas products are being prepared. Please check back soon, or <a href="/contact-us" style="color:#0783df">contact us</a> about the products you need.</p>
                @endif
            </div>
        @endif

        <div class="td-main" style="padding:26px 0 64px">
            @if(count($map))
                <section class="td-card ca-mapcard">
                    <div class="ca-maphead">
                        <div>
                            <h2>Every plant we track</h2>
                            <p class="td-lede">Plants of every product on one map, coloured by product. Named plants are sized by capacity; locked plants show their country only. Select a plant to open its product.</p>
                        </div>
                        <div class="td-legend" id="caMapLegend"></div>
                    </div>
                    <div class="ca-map" id="caMap" style="margin-top:6px"><svg id="caMapSvg" role="img" aria-label="World map of plants"></svg><div class="ca-tip" id="caTip" hidden></div></div>
                </section>
            @endif

            <section class="td-card">
                <h2>What Capacity Atlas covers</h2>
                <p class="td-lede">Built plant by plant from company filings, project announcements and our analysts' estimates, and updated as plants open, expand or close.</p>
                <div class="ca-how">
                    <div><b>Plants and owners</b>Each plant with its owner, city, exact location, status and start year.</div>
                    <div><b>Capacity and production</b>Yearly capacity and output for every plant, actual years and forecasts.</div>
                    <div><b>Utilisation</b>Production as a share of capacity, by plant, country and region.</div>
                    <div><b>Project pipeline</b>New plants, expansions, debottlenecking and closures, with the capacity added or removed.</div>
                    <div><b>Countries and companies</b>Who makes the most, where, and how that changes to the forecast year.</div>
                    <div><b>Free view</b>About 1 in 5 figures and plant names are open; the full data comes as Excel on request.</div>
                </div>
            </section>

            <section class="td-cta">
                <div>
                    <h2>Need capacity data for your products?</h2>
                    <p>Plant-level capacity and production, owners and sites, the project pipeline and the underlying Excel data. Our analysts can add the products that matter to you.</p>
                </div>
                <a class="td-btn" href="/contact-us">Talk to an analyst</a>
            </section>
        </div>
    </div>
</div>

@if(count($map))
<script id="caHubData" type="application/json">{!! json_encode(['map' => $map, 'base' => url('/capacity-atlas'), 'products' => $everything->map(fn ($p) => ['slug' => $p['slug'], 'name' => $p['name'], 'short' => $p['short']])->values()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/capacity-world.js') }}?v={{ filemtime(public_path('js/capacity-world.js')) }}" defer></script>
<script src="{{ asset('js/capacity-atlas.js') }}?v={{ filemtime(public_path('js/capacity-atlas.js')) }}" defer></script>
@endif
@endsection
