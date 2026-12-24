@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/trade-data.css') }}?v={{ filemtime(public_path('css/trade-data.css')) }}">
<link rel="stylesheet" href="{{ asset('css/arena.css') }}?v={{ filemtime(public_path('css/arena.css')) }}">
@php($s = $market->stats ?? [])
@php($pm = $payload['market'])
@php($lockedN = $payload['locked']['count'])

<div class="td-page" id="arApp">
    <section class="td-hero">
        <div class="td-container">
            <nav class="td-crumbs" aria-label="Breadcrumb">
                <a href="/">Home</a><span>/</span><a href="/reports">Reports</a><span>/</span><a href="{{ url('/arena') }}">Arena</a><span>/</span><span>{{ $pm['short'] }}</span>
            </nav>
            <div class="td-hero-in">
                <div>
                    <div class="td-eyebrow">Competitive Intelligence{{ $market->geography ? ' · ' . $market->geography : '' }}</div>
                    <h1>{{ $market->name }}</h1>
                    <p>{{ $market->summary ?: 'Who leads the ' . $pm['short'] . ' market, who is gaining and losing share, and how hard the market is to compete in.' }}</p>
                </div>
                <div class="td-stats">
                    <div><b style="color:{{ $band[1] }}">{{ round($s['score'] ?? 0) }}</b><span>intensity, {{ $band[0] }}</span></div>
                    <div><b>{{ $s['companies'] ?? 0 }}</b><span>companies tracked</span></div>
                    <div><b>{{ $s['first_year'] ?? '' }}–{{ $s['last_year'] ?? '' }}</b><span>share history</span></div>
                    @if(!empty($s['size']))<div><b>{{ number_format($s['size']) }}</b><span>market size {{ $s['last_year'] }}, {{ $pm['unit'] }}</span></div>@endif
                </div>
            </div>
        </div>
    </section>

    <div class="td-container" style="padding-top:24px;padding-bottom:64px">
        <div class="td-main" id="arMain">
            <section class="td-card">
                <div class="ar-head">
                    <div class="ar-gauge" id="arGauge" role="img" aria-label="Competitive intensity score {{ round($s['score'] ?? 0) }} out of 100"><svg id="arGaugeSvg"></svg></div>
                    <div>
                        <div class="td-eyebrow">{{ trim(($market->category ?: 'Market') . ($market->geography ? ' · ' . $market->geography : '')) }}</div>
                        <h2 class="ar-htitle" id="arHeadline">{{ $pm['short'] }}: competitive intensity {{ round($s['score'] ?? 0) }} out of 100</h2>
                        <p class="td-lede" id="arHeadLede" style="margin-bottom:0"></p>
                        <div class="ar-kpis" id="arKpis"></div>
                        <div class="ar-range">Compare <select id="arFrom" aria-label="From year"></select> with <select id="arTo" aria-label="To year"></select>
                            @if($pm['report_url'])<a href="{{ $pm['report_url'] }}" style="margin-left:auto;color:var(--td-blue);font-weight:600;text-decoration:none">Read the full market report &rarr;</a>@endif
                        </div>
                    </div>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2>Who gained and who lost</h2>
                    <p class="td-lede" id="arDbLede"></p>
                    <div class="ar-fig" id="arDb"><svg id="arDbSvg" role="img" aria-label="Share change by company"></svg></div>
                </div>
                <div class="td-card">
                    <h2>Where the share went</h2>
                    <p class="td-lede" id="arWfLede"></p>
                    <div class="ar-fig" id="arWf"><svg id="arWfSvg" role="img" aria-label="Share points gained or lost by player group"></svg></div>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2>Share of the market over time</h2>
                    <p class="td-lede">Each band is a company's share of the market, year by year. Small players are grouped as Others{{ $lockedN ? '; locked companies are shown together in grey' : '' }}.</p>
                    <div class="td-legend" id="arArLegend"></div>
                    <div class="ar-fig" id="arAr"><svg id="arArSvg" role="img" aria-label="Market shares over time"></svg></div>
                </div>
                <div class="td-card">
                    <h2>Leaderboard over time</h2>
                    <p class="td-lede">Rank of each company by market share, each year. Lines that cross show a change of position.</p>
                    <div class="ar-fig" id="arBp"><svg id="arBpSvg" role="img" aria-label="Rank of companies over time"></svg></div>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2 id="arCiTitle">What drives the intensity score</h2>
                    <p class="td-lede">Five signals, each scored 0 to 100 (higher means harder to compete), weighted into one score.</p>
                    <div class="ar-comp" id="arComp"></div>
                </div>
                <div class="td-card">
                    <h2>Intensity score over time</h2>
                    <p class="td-lede">How each signal added to the score, year by year. The number on top is the total.</p>
                    <div class="td-legend" id="arStLegend"></div>
                    <div class="ar-fig" id="arSt"><svg id="arStSvg" role="img" aria-label="Intensity score by year and signal"></svg></div>
                </div>
            </section>

            @if(count($payload['map']) > 1)
                <section class="td-card">
                    <h2>Across markets: where is it hardest to compete?</h2>
                    <p class="td-lede">Concentration (how much the leaders hold) against volatility (how much share changes hands each year). Bubble size is market size; colour is the intensity score. This market is outlined; select another bubble to open that market.</p>
                    <div class="ar-fig" id="arMap" style="min-height:420px"><svg id="arMapSvg" role="img" aria-label="Markets by concentration and volatility"></svg></div>
                </section>
            @endif

            <section class="td-two">
                <div class="td-card">
                    <h2>Entries and exits</h2>
                    <p class="td-lede" id="arEvLede"></p>
                    <div id="arEvents"></div>
                </div>
                <div class="td-card">
                    <h2>How the score works</h2>
                    <div class="ar-method" id="arMethod"></div>
                </div>
            </section>

            <section class="td-card">
                <h2>Market share table</h2>
                <p class="td-lede" id="arTblLede"></p>
                <div class="td-tbl"><table id="arTbl"></table></div>
                @if($lockedN)
                    <div class="ar-unlockbar"><span><b>{{ $lockedN }} of {{ $payload['named_count'] }} companies are locked.</b> Names, headquarters and year-by-year shares come with the full data.</span><button type="button" class="td-btn" data-open>Unlock all companies</button></div>
                @endif
            </section>

            <div class="td-cta">
                <div>
                    <h2>See every company in this market</h2>
                    <p>Company-level shares for all {{ $payload['named_count'] }} players, yearly updates, the intensity score by region and the underlying Excel data. An analyst will contact you within one business day.</p>
                </div>
                <button type="button" class="td-btn" data-open>Request full data</button>
            </div>

            @if(count($others))
                <div class="td-card">
                    <h2>More markets in Arena</h2>
                    <div class="ar-grid" style="padding:14px 0 0">
                        @foreach($others as $o)
                            @php([$obl, $obc] = \App\Services\ArenaScoreService::band($o['stats']['score'] ?? null))
                            <a href="{{ url('/arena/' . $o['slug']) }}" class="td-card ar-mcard" style="padding:16px">
                                <div class="top">
                                    <div><div class="td-eyebrow">{{ $o['category'] ?: $o['geography'] }}</div><h3 style="font-size:16px">{{ $o['name'] }}</h3></div>
                                    @if(($o['stats']['score'] ?? null) !== null)<div class="sc"><span class="ar-badge" style="background:{{ $obc }}">{{ round($o['stats']['score']) }}</span><span class="ar-band" style="color:{{ $obc }}">{{ $obl }}</span></div>@endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div id="tdModal"></div>
</div>

<script id="arData" type="application/json">{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/arena.js') }}?v={{ filemtime(public_path('js/arena.js')) }}" defer></script>
@endsection
