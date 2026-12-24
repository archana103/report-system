@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/trade-data.css') }}?v={{ filemtime(public_path('css/trade-data.css')) }}">
<link rel="stylesheet" href="{{ asset('css/arena.css') }}?v={{ filemtime(public_path('css/arena.css')) }}">
@php($pm = $payload['market'])
@php([$bl, $bc] = $payload['band'])
@php($years = $payload['years'])
@php($y0 = reset($years))
@php($y1 = end($years))
@php($lockedN = count(array_filter($payload['companies'], fn ($c) => $c['locked'])))
@php($veil = '<div class="ar-veil"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg><b>Locked</b><button type="button" class="td-btn" data-open>Unlock this data</button></div>')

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
                    @if($payload['score'] !== null)<div><b style="color:{{ $bc }}">{{ $payload['score'] }}</b><span>intensity, {{ $bl }}</span></div>@endif
                    <div><b>{{ $payload['named_count'] }}</b><span>companies tracked</span></div>
                    <div><b>{{ $y0 }}–{{ $y1 }}</b><span>share history</span></div>
                </div>
            </div>
        </div>
    </section>

    <div class="td-container" style="padding-top:24px;padding-bottom:64px">
        <div class="td-main" id="arMain">
            <section class="td-card">
                <div class="ar-head">
                    <div class="ar-gauge" id="arGauge" role="img" aria-label="Competitive intensity score {{ $payload['score'] }} out of 100"><svg id="arGaugeSvg"></svg></div>
                    <div>
                        <div class="td-eyebrow">{{ trim(($market->category ?: 'Market') . ($market->geography ? ' · ' . $market->geography : '')) }}</div>
                        <h2 class="ar-htitle">{{ $pm['short'] }}: competitive intensity {{ $payload['score'] }} out of 100, {{ strtolower($bl) }}</h2>
                        <p class="td-lede" style="margin-bottom:0">The score combines five signals: how much the leaders hold, how much share changes hands, entries and exits, price pressure and import competition. This free view shows 1 figure in every {{ (int) round(100 / $payload['open_percent']) }} ({{ $payload['open_percent'] }}%); every company's figures and the full {{ $y0 }}–{{ $y1 }} history come with the full data.</p>
                        <div class="ar-kpis" id="arKpis"></div>
                        <div class="ar-range">
                            <button type="button" class="td-btn" data-open>Unlock all figures</button>
                            @if($pm['report_url'])<a href="{{ $pm['report_url'] }}" style="margin-left:auto;color:var(--td-blue);font-weight:600;text-decoration:none">Read the full market report &rarr;</a>@endif
                        </div>
                    </div>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2>Who gained and who lost</h2>
                    <p class="td-lede">Share in {{ $y0 }} and {{ $y1 }} for each of the {{ $payload['named_count'] }} companies, from biggest gain to biggest loss.</p>
                    <div class="ar-fig" id="arDb"><svg id="arDbSvg" role="img" aria-label="Share change by company"></svg></div><p class="ar-hint" style="margin:8px 0 0">1 in {{ (int) round(100 / $payload['open_percent']) }} figures shown. <a href="#" data-open style="color:var(--td-blue);font-weight:600">Unlock the rest</a></p>
                </div>
                <div class="td-card">
                    <h2>Where the share went</h2>
                    <p class="td-lede">Share points gained or lost by the top 3, other global, regional and local players and the long tail, {{ $y0 }} to {{ $y1 }}.</p>
                    <div class="ar-fig" id="arWf"><svg id="arWfSvg" role="img" aria-label="Share by player group"></svg></div><p class="ar-hint" style="margin:8px 0 0">1 in {{ (int) round(100 / $payload['open_percent']) }} figures shown. <a href="#" data-open style="color:var(--td-blue);font-weight:600">Unlock the rest</a></p>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2>Share of the market over time</h2>
                    <p class="td-lede">Each company's share of the market, year by year, {{ $y0 }} to {{ $y1 }}.</p>
                    <div class="ar-fig" id="arAr"><svg id="arArSvg" role="img" aria-label="Market shares over time (locked)"></svg>{!! $veil !!}</div>
                </div>
                <div class="td-card">
                    <h2>Leaderboard over time</h2>
                    <p class="td-lede">Rank of each company by market share, each year. Lines that cross show a change of position.</p>
                    <div class="ar-fig" id="arBp"><svg id="arBpSvg" role="img" aria-label="Rank of companies over time"></svg></div>
                </div>
            </section>

            <section class="td-two">
                <div class="td-card">
                    <h2>What drives the score of {{ $payload['score'] }}</h2>
                    <p class="td-lede">Five signals, each scored 0 to 100 (higher means harder to compete), weighted into one score.</p>
                    <div class="ar-comp" id="arComp"></div>
                </div>
                <div class="td-card">
                    <h2>Intensity score over time</h2>
                    <p class="td-lede">How each signal added to the score, year by year.</p>
                    <div class="ar-fig" id="arSt"><svg id="arStSvg" role="img" aria-label="Intensity score by year"></svg></div><p class="ar-hint" style="margin:8px 0 0">1 in {{ (int) round(100 / $payload['open_percent']) }} figures shown. <a href="#" data-open style="color:var(--td-blue);font-weight:600">Unlock the rest</a></p>
                </div>
            </section>

            @if(count($payload['map']) >= 1)
                <section class="td-card">
                    <h2>Across markets: where is it hardest to compete?</h2>
                    <p class="td-lede">Concentration (how much the leaders hold) against volatility (how much share changes hands each year). Bubble size is market size; colour and number are the intensity score. This market is outlined; select another bubble to open that market.</p>
                    <div class="ar-fig" id="arMap" style="min-height:420px"><svg id="arMapSvg" role="img" aria-label="Markets by concentration and volatility"></svg></div>
                    @if(count($payload['map']) === 1)<p class="ar-hint" style="margin:8px 0 0">Other markets will appear on this chart as they are added to Arena.</p>@endif
                </section>
            @endif

            <section class="td-two">
                <div class="td-card">
                    <h2>Entries and exits</h2>
                    <p class="td-lede">Companies that entered or left the market since {{ $y0 }}, with the year and what happened.</p>
                    <div id="arEvents"></div>
                </div>
                <div class="td-card">
                    <h2>How the score works</h2>
                    <div class="ar-method" id="arMethod"></div>
                </div>
            </section>

            <section class="td-card">
                <h2>Market share table</h2>
                <p class="td-lede">Share of the {{ $pm['short'] }} market by company (%), {{ $y0 }}–{{ $y1 }}, with market size in {{ $pm['unit'] }}.</p>
                <div class="td-tbl"><table id="arTbl"></table></div>
                <div class="ar-unlockbar"><span><b>{{ $lockedN }} of {{ $payload['named_count'] }} company names and {{ (int) round(100 / $payload['open_percent']) - 1 }} in {{ (int) round(100 / $payload['open_percent']) }} figures are locked.</b> Every share, the market size and the full history come with the data.</span><button type="button" class="td-btn" data-open>Unlock all companies</button></div>
            </section>

            <div class="td-cta">
                <div>
                    <h2>See every company in this market</h2>
                    <p>Company-level shares for all {{ $payload['named_count'] }} players, {{ $y0 }}–{{ $y1 }}, market size, the five signals behind the score and the underlying Excel data. An analyst will contact you within one business day.</p>
                </div>
                <button type="button" class="td-btn" data-open>Request full data</button>
            </div>

            @if(count($others))
                <div class="td-card">
                    <h2>More markets in Arena</h2>
                    <div class="ar-grid" style="padding:14px 0 0">
                        @foreach($others as $o)
                            <a href="{{ url('/arena/' . $o['slug']) }}" class="td-card ar-mcard" style="padding:16px">
                                <div class="top">
                                    <div><div class="td-eyebrow">{{ $o['category'] ?: $o['geography'] }}</div><h3 style="font-size:16px">{{ $o['name'] }}</h3></div>
                                    @if($o['score'] !== null)<div class="sc"><span class="ar-badge" style="background:{{ $o['band'][1] }}">{{ $o['score'] }}</span><span class="ar-band" style="color:{{ $o['band'][1] }}">{{ $o['band'][0] }}</span></div>@endif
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
