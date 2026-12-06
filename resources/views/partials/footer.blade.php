<footer class="site-footer">
  <div class="sf-container sf-main">
    {{-- Brand + newsletter --}}
    <div class="sf-col sf-brand">
      <a class="sf-logo" href="/" aria-label="Epignosis Insights home">
        <img src="{{ env('AWS_URL') }}/assets/images/logo.png" alt="Epignosis Insights Logo" />
      </a>
      <p class="sf-tagline">Delivering data-driven insights to support smarter business decisions.</p>
      <form id="newsletter-form" class="sf-form" method="POST" action="/newsletter">
        @csrf
        <input type="email" name="email" placeholder="Email address" aria-label="Email address" required />
        <button type="submit">Subscribe</button>
      </form>
      <p id="newsletter-message" class="sf-form-msg" style="display: none;"></p>
    </div>

    {{-- Quick links --}}
    <nav class="sf-col sf-links" aria-label="Footer navigation">
      <h4>Company</h4>
      <a href="/">Home</a>
      <a href="/about-us">About Us</a>
      <a href="/reports">Reports</a>
      <a href="/price-tracker">Price Tracker</a>
      <a href="/blogs">Blogs</a>
    </nav>
    <nav class="sf-col sf-links" aria-label="More links">
      <h4>Resources</h4>
      <a href="/qualitative-services">Qualitative Services</a>
      <a href="/press-releases">Press Releases</a>
      <a href="/faq">FAQ</a>
      <a href="/contact-us">Contact</a>
    </nav>

    {{-- Contact + payments --}}
    <div class="sf-col sf-contact">
      <h4>Get in touch</h4>
      <p>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.1-7-11.5a7 7 0 0 1 14 0C19 14.9 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
        <span>703 Kumar Corporate Building, Pune-411028, India</span>
      </p>
      <p>
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
        <a href="mailto:sales@epignosisinsights.com">sales@epignosisinsights.com</a>
      </p>
      <p>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.35 1.9.66 2.8a2 2 0 0 1-.45 2.11L8.05 9.9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.31 1.84.53 2.8.66A2 2 0 0 1 22 16.92Z"/></svg>
        <a href="tel:+919370865430">+91 9370865430</a>
      </p>
      <div class="sf-payments" aria-label="Payment partners">
        <img src="{{ env('AWS_URL') }}/assets/images/bank_images/visa.png" alt="Visa" loading="lazy" />
        <img src="{{ env('AWS_URL') }}/assets/images/bank_images/paypal.png" alt="PayPal" loading="lazy" />
        <img src="{{ env('AWS_URL') }}/assets/images/bank_images/mastercard.png" alt="Mastercard" loading="lazy" />
        <img src="{{ env('AWS_URL') }}/assets/images/bank_images/discover.png" alt="Discover" loading="lazy" />
        <img src="{{ env('AWS_URL') }}/assets/images/bank_images/wire_transfer.png" alt="Wire Transfer" loading="lazy" />
        <img src="{{ env('AWS_URL') }}/assets/images/bank_images/american.png" alt="American Express" loading="lazy" />
      </div>
    </div>
  </div>

  <div class="sf-bottom">
    <div class="sf-container sf-bottom-row">
      <p>© {{ date('Y') }} epignosisinsights. All rights reserved.</p>
      <div class="sf-social">
        <a href="https://www.facebook.com/people/Epignosis-Insights/61591089437924/" target="_blank" rel="noopener noreferrer" aria-label="Facebook">
          <img src="{{ env('AWS_URL') }}/assets/images/footer_icons/facebook.png" alt="" />
        </a>
        <a href="https://www.linkedin.com/company/epignosis-insights/" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn">
          <img src="{{ env('AWS_URL') }}/assets/images/footer_icons/linkedin.png" alt="" />
        </a>
        <a href="https://x.com/epignosisinsigh" target="_blank" rel="noopener noreferrer" aria-label="X">
          <img src="{{ env('AWS_URL') }}/assets/images/footer_icons/x.png" alt="" />
        </a>
        <a href="https://www.instagram.com/epignosisinsights/" target="_blank" rel="noopener noreferrer" aria-label="Instagram">
          <img src="{{ env('AWS_URL') }}/assets/images/footer_icons/instagram.png" alt="" />
        </a>
      </div>
      <div class="sf-legal">
        <a href="/terms-and-conditions">Terms &amp; Conditions</a>
        <a href="/privacy-policy">Privacy Policy</a>
      </div>
    </div>
  </div>
</footer>

<button id="scrollToTopBtn" class="upscroll-button" aria-label="Scroll to top" style="display: none;">
  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width: 22px; height: 22px" stroke-width="2">
    <path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18"></path>
  </svg>
</button>

<script src="{{ asset('js/public.js') }}"></script>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var btn = document.getElementById("scrollToTopBtn");
  if (!btn) return;
  window.addEventListener("scroll", function () {
    btn.style.display = window.scrollY > 300 ? "flex" : "none";
  });
  btn.addEventListener("click", function () {
    window.scrollTo({ top: 0, behavior: "smooth" });
  });
});
</script>
