{{-- Price tracker inside a report page. Expects $ptTracker (visitor data) and $ptPayload. --}}
<link rel="stylesheet" href="{{ asset('css/price-tracker.css') }}?v={{ filemtime(public_path('css/price-tracker.css')) }}">
<div class="pt-page pt-embed" id="ptApp">
    <section class="pt-main" id="ptMain">
        @include('partials.price-tracker.fallback', ['t' => $ptTracker])
    </section>
    <p class="pt-note"><a href="{{ url('/price-tracker/' . $ptTracker['slug']) }}" style="color:#0783df;font-weight:600">Open in the Price Tracker Hub →</a> compare with other commodities.</p>
    <div id="ptModal"></div>
    <div id="ptToast"></div>
</div>
<script id="ptData" type="application/json">{!! json_encode($ptPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/price-tracker.js') }}?v={{ filemtime(public_path('js/price-tracker.js')) }}" defer></script>
