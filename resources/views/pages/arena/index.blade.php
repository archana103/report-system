@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/trade-data.css') }}?v={{ filemtime(public_path('css/trade-data.css')) }}">
<link rel="stylesheet" href="{{ asset('css/arena.css') }}?v={{ filemtime(public_path('css/arena.css')) }}">
@php($bandOf = fn ($s) => \App\Services\ArenaScoreService::band($s))

<div class="td-page">
    <section class="td-hero">
        <div class="td-container">
            <nav class="td-crumbs" aria-label="Breadcrumb">
                <a href="/">Home</a><span>/</span><a href="/reports">Reports</a><span>/</span><span>Arena</span>
            </nav>
            <div class="td-hero-in">
                <div>
                    <div class="td-eyebrow">Competitive Intelligence</div>
                    <h1>Epignosis <span>Arena</span></h1>
                    <p>Who is winning and losing market share, where that share went, and how hard each market is to compete in, scored 0 to 100 and tracked year by year.</p>
                </div>
                @if($hero['markets'])
                    <div class="td-stats">
                        <div><b>{{ $hero['markets'] }}</b><span>{{ $hero['markets'] === 1 ? 'market' : 'markets' }}</span></div>
                        <div><b>{{ number_format($hero['companies']) }}</b><span>companies tracked</span></div>
                        @if($hero['first'])<div><b>{{ $hero['first'] }}–{{ $hero['last'] }}</b><span>share history</span></div>@endif
                        @if($hero['avg'] !== null)<div><b>{{ $hero['avg'] }}</b><span>average intensity</span></div>@endif
                    </div>
                @endif
            </div>
        </div>
    </section>

    @if($everything->count())
        <div class="td-ticker" aria-label="Competitive intensity by market"><div class="td-ticker-in">
            @foreach([1, 2] as $copy)
                @foreach($everything as $m)
                    @php($c = $m['stats']['score_change'] ?? null)
                    <span class="td-it" @if($copy === 2) aria-hidden="true" @endif>{{ $m['short'] }} · intensity<b>{{ round($m['stats']['score'] ?? 0) }}</b>@if($c !== null)<span class="{{ $c >= 0 ? 'td-down' : 'td-up' }}">{{ $c >= 0 ? '▲' : '▼' }} {{ number_format(abs($c), 1) }}</span>@endif</span>
                @endforeach
            @endforeach
        </div></div>
    @endif

    <div class="td-container">
        <div class="ar-tools">
            <form method="GET" action="{{ url('/arena') }}" class="ar-search" role="search">
                <label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" name="q" value="{{ $q }}" placeholder="Search markets, industries or countries…" autocomplete="off" aria-label="Search markets">
                    @if($q)<a href="{{ url('/arena') . ($cat ? '?category=' . urlencode($cat) : '') }}" class="clr" aria-label="Clear search">&#x2715;</a>@endif
                </label>
                @if($cat)<input type="hidden" name="category" value="{{ $cat }}">@endif
                <button type="submit" class="td-btn">Search</button>
            </form>
            @if(count($categories) > 1)
                <nav class="ar-cats" aria-label="Industry">
                    <a href="{{ url('/arena') . ($q ? '?q=' . urlencode($q) : '') }}" aria-current="{{ $cat === '' ? 'true' : 'false' }}">All</a>
                    @foreach($categories as $c)
                        <a href="{{ url('/arena') . '?' . http_build_query(array_filter(['q' => $q ?: null, 'category' => $c])) }}" aria-current="{{ $cat === $c ? 'true' : 'false' }}">{{ $c }}</a>
                    @endforeach
                </nav>
            @endif
        </div>

        @if($markets->count())
            <div class="ar-grid">
                @foreach($markets as $m)
                    @php($s = $m['stats'] ?? [])
                    @php([$bl, $bc] = $bandOf($s['score'] ?? null))
                    @php($c = $s['score_change'] ?? null)
                    <a href="{{ url('/arena/' . $m['slug']) }}" class="td-card ar-mcard">
                        <div class="top">
                            <div>
                                <div class="td-eyebrow">{{ trim(($m['category'] ?: 'Market') . ($m['geography'] ? ' · ' . $m['geography'] : '')) }}</div>
                                <h3>{{ $m['name'] }}</h3>
                            </div>
                            @if(($s['score'] ?? null) !== null)
                                <div class="sc">
                                    <span class="ar-badge" style="background:{{ $bc }}">{{ round($s['score']) }}</span>
                                    <span class="ar-band" style="color:{{ $bc }}">{{ $bl }}</span>
                                    @if($c !== null)<span class="ar-ch {{ $c >= 0 ? 'hot' : 'cool' }}">{{ $c >= 0 ? '▲' : '▼' }} {{ number_format(abs($c), 1) }} on {{ ($s['last_year'] ?? 0) - 1 }}</span>@endif
                                </div>
                            @endif
                        </div>
                        @if(($s['score'] ?? null) !== null)
                            <div class="ar-meter" aria-hidden="true"><i style="left:{{ max(0, min(100, $s['score'])) }}%"></i></div>
                        @endif
                        @if($m['summary'])<p>{{ \Illuminate\Support\Str::limit($m['summary'], 150) }}</p>@endif
                        <div class="ar-facts">
                            <div><small>Top 3 share</small><b>{{ isset($s['cr3']) ? number_format($s['cr3'], 1) . '%' : '—' }}</b></div>
                            <div><small>Companies</small><b>{{ $s['companies'] ?? 0 }}</b></div>
                            <div><small>Years</small><b>{{ ($s['first_year'] ?? '') }}–{{ substr((string) ($s['last_year'] ?? ''), 2) }}</b></div>
                        </div>
                    </a>
                @endforeach
            </div>

            @if($markets->hasPages())
                <nav class="td-pagination" aria-label="Arena pages" style="display:flex;justify-content:center;flex-wrap:wrap;gap:6px;margin:30px 0 10px">
                    @if($markets->onFirstPage())
                        <span class="td-btn ghost" aria-disabled="true" style="opacity:.45">&#8592; Prev</span>
                    @else
                        <a class="td-btn ghost" href="{{ $markets->previousPageUrl() }}">&#8592; Prev</a>
                    @endif
                    @php($cur = $markets->currentPage())
                    @php($shown = collect([1, $markets->lastPage()])->merge(range(max(1, $cur - 1), min($markets->lastPage(), $cur + 1)))->unique()->sort()->values())
                    @foreach($shown as $i => $p)
                        @if($i > 0 && $p - $shown[$i - 1] > 1)<span class="td-btn ghost" aria-hidden="true" style="border-color:transparent;background:none">&hellip;</span>@endif
                        @if($p == $cur)
                            <span class="td-btn" aria-current="page">{{ $p }}</span>
                        @else
                            <a class="td-btn ghost" href="{{ $markets->url($p) }}">{{ $p }}</a>
                        @endif
                    @endforeach
                    @if($markets->hasMorePages())
                        <a class="td-btn ghost" href="{{ $markets->nextPageUrl() }}">Next &#8594;</a>
                    @else
                        <span class="td-btn ghost" aria-disabled="true" style="opacity:.45">Next &#8594;</span>
                    @endif
                </nav>
            @endif
        @else
            <div style="padding:60px 20px 40px;text-align:center">
                @if($q || $cat)
                    <p class="td-lede" style="margin:auto">No market found{{ $q ? ' for “' . $q . '”' : '' }}{{ $cat ? ' in ' . $cat : '' }}. Try a different keyword or <a href="{{ url('/arena') }}" style="color:#0783df">view all markets</a>.</p>
                @else
                    <p class="td-lede" style="margin:auto">Arena markets are being prepared. Please check back soon, or <a href="/contact-us" style="color:#0783df">contact us</a> about the markets you compete in.</p>
                @endif
            </div>
        @endif

        <div class="td-main" style="padding:26px 0 64px">
            @if(count($map) > 1)
                <section class="td-card">
                    <h2>Across markets: where is it hardest to compete?</h2>
                    <p class="td-lede">Concentration (how much the leaders hold) against volatility (how much share changes hands each year). Bubble size is market size; colour is the intensity score. Select a bubble to open that market.</p>
                    <div class="ar-fig" id="arMap" style="min-height:440px"><svg id="arMapSvg" role="img" aria-label="Markets by concentration and volatility"></svg></div>
                </section>
            @endif

            <section class="td-card">
                <h2>How the intensity score works</h2>
                <p class="td-lede">Five signals, each scored 0 to 100 (higher means harder to compete), weighted into one score for each market and year.</p>
                <div class="ar-how">
                    <div><b>Leader dominance</b>How much the largest companies hold, measured by the Herfindahl-Hirschman Index (HHI).</div>
                    <div><b>Share volatility</b>How many points of market share change hands from one year to the next.</div>
                    <div><b>Entries and exits</b>New players and exits, against the number of players active.</div>
                    <div><b>Price pressure</b>Falling prices raise the score, from the Epignosis <a href="{{ url('/price-tracker') }}" style="color:#0783df">Price Tracker</a>.</div>
                    <div><b>Import competition</b>Imports as a share of the market, from Epignosis <a href="{{ url('/trade-data') }}" style="color:#0783df">Trade Data</a>.</div>
                    <div><b>Bands</b><span style="color:#16a34a;font-weight:600">Below 40 moderate</span> · <span style="color:#f59e0b;font-weight:600">40–55 elevated</span> · <span style="color:#f97316;font-weight:600">55–70 high</span> · <span style="color:#dc2626;font-weight:600">70+ intense</span></div>
                </div>
            </section>

            <section class="td-cta">
                <div>
                    <h2>Need the markets you compete in?</h2>
                    <p>Company-level shares, yearly updates, intensity scores by region and the underlying Excel data. Our analysts can add the markets that matter to you.</p>
                </div>
                <a class="td-btn" href="/contact-us">Talk to an analyst</a>
            </section>
        </div>
    </div>
</div>

@if(count($map) > 1)
<script id="arMapData" type="application/json">{!! json_encode(['map' => $map, 'base' => url('/arena')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/arena.js') }}?v={{ filemtime(public_path('js/arena.js')) }}" defer></script>
@endif
@endsection
