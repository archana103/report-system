<header class="site-header">
  <a class="brand" href="/" aria-label="Epignosis Insights home">
    <img src="{{ env('AWS_URL') }}/assets/images/logo.png" alt="Epignosis Insights Logo" class="brand-logo" />
  </a>

  <nav class="main-nav" aria-label="Main navigation">
    <a href="/" class="{{ request()->is('/') ? 'active' : '' }}">Home</a>
    <div class="dropdown-menu-container">
      <a href="/reports" class="dropdown-trigger {{ request()->routeIs('reports.*') || request()->has('type') || request()->has('report_type') ? 'active' : '' }}">
        Reports
        <svg class="chevron-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
      </a>
      <div class="dropdown-menu dropdown-left-align">
        @if(isset($headerReportTypes))
          @foreach($headerReportTypes as $typeItem)
            <a href="{{ url('/reports?type=' . urlencode($typeItem)) }}" class="{{ (request('type') === $typeItem || request('report_type') === $typeItem) ? 'active' : '' }}">{{ $typeItem }}</a>
          @endforeach
        @endif
      </div>
    </div>
    <div class="dropdown-menu-container">
      <a href="/reports" class="dropdown-trigger">
        Industry
        <svg class="chevron-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
      </a>
      <div class="dropdown-menu dropdown-left-align">
        @foreach($headerCategories as $category)
          <a href="{{ url('/industry/' . ($category->slug_url ?: $category->name)) }}">{{ $category->name }}</a>
        @endforeach
      </div>
    </div>
    <div class="dropdown-menu-container">
      <a href="javascript:void(0)" class="dropdown-trigger nav-new {{ request()->is('price-tracker*') || request()->is('trade-data*') || request()->is('arena*') || request()->is('capacity-atlas*') ? 'active' : '' }}">
        Our Solutions<span class="new-badge" aria-label="New feature">NEW</span>
        <svg class="chevron-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
      </a>
      <div class="dropdown-menu dropdown-left-align">
        <a href="{{ url('/price-tracker') }}" class="{{ request()->is('price-tracker*') ? 'active' : '' }}">Price Tracker</a>
        <a href="{{ url('/trade-data') }}" class="{{ request()->is('trade-data*') ? 'active' : '' }}">Trade Data</a>
        <a href="{{ url('/arena') }}" class="{{ request()->is('arena*') ? 'active' : '' }}">Arena</a>
        <a href="{{ url('/capacity-atlas') }}" class="{{ request()->is('capacity-atlas*') ? 'active' : '' }}">Capacity Atlas</a>
      </div>
    </div>
    <a href="/qualitative-services" class="{{ request()->routeIs('qualitative.services') ? 'active' : '' }}">Qualitative Services</a>
    <div class="dropdown-menu-container">
      <a href="javascript:void(0)" class="dropdown-trigger {{ request()->routeIs('press-releases.*') || request()->routeIs('blogs.*') || request()->is('case-studies*') ? 'active' : '' }}">
        Insights
        <svg class="chevron-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
      </a>
      <div class="dropdown-menu dropdown-left-align">
        <a href="/blogs" class="{{ request()->routeIs('blogs.*') ? 'active' : '' }}">Blog</a>
        <a href="/press-releases" class="{{ request()->routeIs('press-releases.*') ? 'active' : '' }}">Press Release</a>
        <a href="/case-studies" class="{{ request()->is('case-studies*') ? 'active' : '' }}">Case Studies</a>
      </div>
    </div>
  </nav>

  <div class="header-actions">
    <div class="top-banner">
      <a href="/about-us">About Us</a>
      <div class="dropdown-menu-container">
        <a href="/services" class="dropdown-trigger">Service</a>
      </div>
      <a href="/contact-us">Contact</a>
    </div>

    <div class="bottom-actions">
      <form class="header-search-container" action="{{ url('/reports') }}" method="GET">
        <label class="header-search">
          <input type="search" name="q" value="{{ request('q') }}" placeholder="Search Report" />
          <button type="submit" class="header-search-submit" aria-label="Search reports"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></button>
        </label>
      </form>
      <button type="button" class="theme-toggle" id="themeToggle" aria-label="Switch to dark mode" title="Toggle light / dark mode">
        <svg class="icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path></svg>
        <svg class="icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"></path></svg>
      </button>
      <a class="call-button" href="tel:+919370865430">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.35 1.9.66 2.8a2 2 0 0 1-.45 2.11L8.05 9.9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.31 1.84.53 2.8.66A2 2 0 0 1 22 16.92Z"></path>
        </svg>
        Call Now
      </a>
    </div>
  </div>
</header>
<script>
(function () {
  var btn = document.getElementById('themeToggle');
  if (!btn) return;
  var root = document.documentElement;
  function sync() {
    var dark = root.getAttribute('data-theme') === 'dark';
    btn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
    btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
  }
  sync();
  btn.addEventListener('click', function () {
    var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.classList.add('theme-anim');
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('ei-theme', next); } catch (e) {}
    sync();
    setTimeout(function () { root.classList.remove('theme-anim'); }, 350);
  });
})();
</script>
<style>
.header-search-container { position: relative; max-width: 300px; width: 100%; }
.header-search-submit { border: 0; background: transparent; padding: 0; cursor: pointer; display: flex; }
.header-search.search-active { border-color: #3b82f6; box-shadow: 0 0 0 1px #3b82f6; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
.search-dropdown-menu { position: absolute; top: 100%; right: 0; width: 130%; background: #ffffff; border: 1px solid #e5e7eb; border-top: none; border-radius: 0 0 12px 12px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1); z-index: 100; overflow: hidden; animation: slideDown 0.2s ease-out; }
.search-status { padding: 16px; text-align: center; color: #6b7280; font-size: 14px; background: #f9fafb; }
.search-results-list { display: flex; flex-direction: column; }
.search-result-item { display: flex; align-items: flex-start; gap: 12px; padding: 12px 16px; border-bottom: 1px solid #f3f4f6; color: inherit; text-decoration: none; transition: background-color 0.15s ease; }
.search-result-item:hover { background-color: #f8fafc; }
.search-icon { flex-shrink: 0; width: 36px; height: 42px; background: #eff6ff; color: #3b82f6; border-radius: 6px; display: flex; align-items: center; justify-content: center; }
.search-content h4 { margin: 0; font-size: 13px; font-weight: 500; color: #1f2937; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-align: left; }
.view-all-link { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 12px; background: #f8fafc; color: #2563eb; font-weight: 600; font-size: 13px; text-decoration: none; transition: all 0.2s; }
.view-all-link:hover { background: #eff6ff; color: #1d4ed8; }
.view-all-link svg { width: 16px; height: 16px; }
/* "NEW" badge on Price Tracker */
.main-nav a.nav-new { position: relative; display: inline-flex; align-items: center; gap: 6px; }
.new-badge { display: inline-block; padding: 2px 6px; border-radius: 999px; background: #ef4444; color: #fff; font-size: 9px; font-weight: 700; line-height: 1.2; letter-spacing: .5px; box-shadow: 0 0 0 0 rgba(239,68,68,.6); animation: newPulse 1.6s ease-in-out infinite; }
@keyframes newPulse { 0% { box-shadow: 0 0 0 0 rgba(239,68,68,.6); opacity: 1; } 50% { opacity: .55; } 70% { box-shadow: 0 0 0 7px rgba(239,68,68,0); } 100% { box-shadow: 0 0 0 0 rgba(239,68,68,0); opacity: 1; } }
@media (prefers-reduced-motion: reduce) { .new-badge { animation: none; } }
@keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
/* Keep the main menu on one line (7 items incl. Price Tracker) on laptop screens */
.main-nav > a, .main-nav .dropdown-trigger { white-space: nowrap; }
@media (min-width: 801px) {
  .main-nav { gap: clamp(14px, 1.6vw, 40px); }
}
@media (min-width: 801px) and (max-width: 1440px) {
  .main-nav { font-size: 14px; }
}
/* On smaller laptops drop the NEW badges so the menu stays on one line */
@media (min-width: 801px) and (max-width: 1280px) {
  .main-nav .new-badge { display: none; }
  .main-nav { gap: clamp(10px, 1.2vw, 24px); }
}
</style>
