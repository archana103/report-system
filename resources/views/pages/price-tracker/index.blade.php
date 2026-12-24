@extends('layouts.public')

@section('content')
<link rel="stylesheet" href="{{ asset('css/price-tracker.css') }}?v={{ filemtime(public_path('css/price-tracker.css')) }}">

<div class="pt-page" id="ptApp">
    <section class="pt-hero">
        <div class="pt-container">
            <nav class="pt-crumbs" aria-label="Breadcrumb">
                <a href="/">Home</a><span>/</span><a href="/reports">Reports</a><span>/</span>
                @if($selected && request()->route('slug'))
                    <a href="{{ url('/price-tracker') }}">Price Tracker</a><span>/</span><span>{{ $selected['name'] }}</span>
                @else
                    <span>Price Tracker</span>
                @endif
            </nav>
            <div class="pt-hero-in">
                <div>
                    <div class="pt-eyebrow">Live Price Intelligence</div>
                    <h1>Commodity <span>Price Tracker</span></h1>
                    <p>Monthly price benchmarks by region, with price history, the factors driving prices and forecasts from Epignosis Insights analysts.</p>
                </div>
                @if($hero['commodities'])
                    @php($latest = $hero['latest'])
                    <div class="pt-stats">
                        <div><b>{{ number_format($hero['commodities']) }}</b><span>commodities</span></div>
                        <div><b>{{ number_format($hero['series']) }}</b><span>regional series</span></div>
                        @if($latest)<div><b>{{ \Carbon\Carbon::createFromFormat('Y-m-d', $latest . '-01')->format('M Y') }}</b><span>{{ $unlocked ? 'latest data' : 'latest free data' }}</span></div>@endif
                    </div>
                @endif
            </div>
        </div>
    </section>

    @if($selected)
        <div class="pt-ticker" aria-label="Latest prices"><div class="pt-ticker-in" id="ptTicker"></div></div>

        <div class="pt-container pt-layout">
            <aside class="pt-card pt-side">
                <input class="pt-search" id="ptSearch" type="search" placeholder="Search commodities…" aria-label="Search commodities">
                <div class="pt-cats" id="ptCats"></div>
                <div class="pt-list" id="ptList">
                    {{-- First 20 commodities; the script loads more on request --}}
                    @foreach($list['items'] as $t)
                        <a href="{{ url('/price-tracker/' . $t['slug']) }}" class="pt-item {{ $selected && $selected['slug'] === $t['slug'] ? 'sel' : '' }}">
                            <span><span class="pt-nm">{{ $t['name'] }}</span><br><span class="pt-ct">{{ $t['series'][0]['name'] }} · USD/{{ $t['unit'] }}</span></span>
                        </a>
                    @endforeach
                </div>
            </aside>
            <section class="pt-main" id="ptMain">
                @include('partials.price-tracker.fallback', ['t' => $selected])
            </section>
        </div>
    @else
        <div class="pt-container" style="padding:60px 20px 80px;text-align:center">
            <p class="pt-meta">Price trackers are being prepared. Please check back soon, or <a href="/contact-us" style="color:#0783df">contact us</a> for current prices.</p>
        </div>
    @endif

    <div id="ptModal"></div>
    <div id="ptToast"></div>
</div>

@if($selected)
    <script id="ptData" type="application/json">{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    <script src="{{ asset('js/price-tracker.js') }}?v={{ filemtime(public_path('js/price-tracker.js')) }}" defer></script>
@endif
@endsection
