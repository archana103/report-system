<section class="hero-section" style="background: url('{{ asset('assets/images/hero-bg-screenshot.png') }}') no-repeat center center; background-size: cover;">
  <img src="{{ env('AWS_URL') }}/assets/images/hero-cards/card5.png" alt="Monthly Market Insights"
    class="hero-img-card hero-card-left-top" />
  <img src="{{ env('AWS_URL') }}/assets/images/hero-cards/card3.png" alt="Global Market Revenue"
    class="hero-img-card hero-card-left-bottom" />
  <img src="{{ env('AWS_URL') }}/assets/images/hero-cards/card4.png" alt="Market Growth Rate" class="hero-img-card hero-card-right-top" />
  <img src="{{ env('AWS_URL') }}/assets/images/hero-cards/card2.png" alt="Increase in Demand" class="hero-img-card hero-card-right-mid" />
  <img src="{{ env('AWS_URL') }}/assets/images/hero-cards/card1.png" alt="Market Activity Trends"
    class="hero-img-card hero-card-right-bottom" />

  <div class="hero-content">
    <h1>Data-Driven <span>Insights</span> for <span>Smarter Business</span> Decisions</h1>
    <p>Access in-depth market research reports, industry analysis, and future forecasts to stay ahead of the
      competition.</p>
    <div class="hero-stats" aria-label="Epignosis Insights in numbers">
      <div class="hero-stat">
        <strong>500+</strong>
        <span>Reports</span>
      </div>
      <i class="hero-stat-sep" aria-hidden="true"></i>
      <div class="hero-stat">
        <strong>50+</strong>
        <span>Clients</span>
      </div>
    </div>
    <div class="hero-buttons">
      <a href="/reports" class="primary-button">Explore Reports</a>
      <a href="/press-releases" class="secondary-button">Press Release</a>
    </div>
    <div class="feature-pills">
      <span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="icon" aria-hidden="true"
          stroke-linecap="round" stroke-linejoin="round">
          <path d="M4 19V5"></path>
          <path d="M8 17v-5"></path>
          <path d="M12 17V8"></path>
          <path d="M16 17v-7"></path>
          <path d="M20 17v-3"></path>
        </svg>
        Data-Backed Insights
      </span>
      <span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="icon" aria-hidden="true"
          stroke-linecap="round" stroke-linejoin="round">
          <path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"></path>
          <path d="M9.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"></path>
          <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
          <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
        </svg>
        Expert Analysts
      </span>
      <span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="icon" aria-hidden="true"
          stroke-linecap="round" stroke-linejoin="round">
          <path d="M4 21v-7"></path>
          <path d="M4 10V3"></path>
          <path d="M12 21v-9"></path>
          <path d="M12 8V3"></path>
          <path d="M20 21v-5"></path>
          <path d="M20 12V3"></path>
          <path d="M2 14h4"></path>
          <path d="M10 8h4"></path>
          <path d="M18 16h4"></path>
        </svg>
        Custom Research
      </span>
    </div>
  </div>
</section>
<style>
.hero-stats { display: inline-flex; align-items: center; gap: 22px; margin-top: 22px; padding: 10px 26px; border-radius: 999px; background: rgba(255,255,255,.92); border: 1px solid #e3ecf5; box-shadow: 0 8px 30px rgba(15,23,42,.06); }
.hero-stat { display: flex; align-items: baseline; gap: 8px; }
.hero-stat strong { font-size: 26px; font-weight: 700; line-height: 1; color: #0783df; letter-spacing: -.5px; }
.hero-stat span { font-size: 14px; font-weight: 500; color: #36383e; }
.hero-stat-sep { width: 1px; height: 26px; background: #d7e2ee; }
.hero-stats + .hero-buttons { margin-top: 24px; }
html[data-theme="dark"] .hero-stats { background: rgba(17,26,42,.85); border-color: #26344a; box-shadow: none; }
html[data-theme="dark"] .hero-stat span { color: #cbd5e1; }
html[data-theme="dark"] .hero-stat-sep { background: #2c3c55; }
@media (max-width: 560px) {
  .hero-stats { gap: 16px; padding: 8px 18px; }
  .hero-stat strong { font-size: 22px; }
}
</style>
