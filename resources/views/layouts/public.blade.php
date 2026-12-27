<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=G-2V5TKH8CZ4"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag() { dataLayer.push(arguments); }
        gtag('js', new Date());

        gtag('config', 'G-2V5TKH8CZ4');
    </script>
    <meta name="google-site-verification" content="JKuXuLnNmtSufvAAso17wJtjoscQvNJB8sMU3G8JkE4" />
    <meta name="msvalidate.01" content="5367A690C29CDD5F20BB2DF133554081" />
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @unless(str_contains($seo['raw_head'] ?? '', 'hreflang="en"'))
        <link rel="alternate" hreflang="en" href="{{ request()->url() }}" />
    @endunless

    <title>{{ $seo['title'] ?? 'Research Report System' }}</title>

    @if(!empty($seo['description']))
        <meta name="description" content="{{ $seo['description'] }}">
    @endif
    @if(!empty($seo['keywords']))
        <meta name="keywords" content="{{ $seo['keywords'] }}">
    @endif
    @if(!empty($seo['robots']))
        <meta name="robots" content="{{ $seo['robots'] }}">
    @endif
    @if(!empty($seo['canonical']))
        <link rel="canonical" href="{{ $seo['canonical'] }}">
    @endif
    @if(!empty($seo['title']))
        <meta name="title" content="{{ $seo['title'] }}">
    @endif
    @if(!empty($seo['raw_head']))
        {!! $seo['raw_head'] !!}
    @endif

    @if(request()->is('/'))
        <link rel="preload" as="image" href="{{ env('AWS_URL') }}/assets/images/hero-bg-screenshot.png"
            fetchpriority="high">
    @endif

    <link rel="icon" type="image/png" href="/favicon.png?v=3.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <script>
        (function () {
            try {
                var t = localStorage.getItem('ei-theme');
                if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}">
</head>

<body class="home-page " style="font-family: Poppins, sans-serif;">

    @include('partials.header')

    <main class="main-content">
        @yield('content')
    </main>

    @include('partials.footer')

    @include('partials.request-form-modal')

    @include('partials.christmas-offer-popup')
</body>

</html>