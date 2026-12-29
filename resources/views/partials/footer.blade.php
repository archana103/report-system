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
      <a href="/trade-data">Trade Data</a>
      <a href="/arena">Arena</a>
      <a href="/capacity-atlas">Capacity Atlas</a>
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

@php
  $waText = "Hi Epignosis Insights, I'd like to know more. (Page: " . url()->current() . ")";
@endphp
<a class="wa-float" href="https://wa.me/919370865430?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener noreferrer" aria-label="Chat with us on WhatsApp">
  <svg viewBox="0 0 32 32" aria-hidden="true">
    <path fill="#fff" d="M16 3C8.8 3 3 8.7 3 15.8c0 2.5.7 4.9 2.1 7L3 29l6.4-2c2 1.1 4.3 1.7 6.6 1.7 7.2 0 13-5.7 13-12.8S23.2 3 16 3Zm0 23.4c-2.1 0-4.1-.6-5.8-1.7l-.4-.2-3.8 1.2 1.2-3.7-.3-.4a10.4 10.4 0 0 1-1.7-5.8C5.2 10 10 5.3 16 5.3S26.8 10 26.8 15.8 22 26.4 16 26.4Z"/>
    <path fill="#fff" d="M21.9 18.5c-.3-.2-1.9-.9-2.2-1-.3-.1-.5-.2-.7.2l-1 1.2c-.2.2-.4.2-.7.1-.3-.2-1.4-.5-2.6-1.6-1-.9-1.6-1.9-1.8-2.2-.2-.3 0-.5.1-.7l.5-.6.3-.5c.1-.2 0-.4 0-.6l-1-2.4c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.2 1.1-1.2 2.8s1.2 3.2 1.4 3.5c.2.2 2.4 3.6 5.8 5 .8.4 1.4.6 1.9.7.8.3 1.6.2 2.2.1.7-.1 1.9-.8 2.2-1.5.3-.7.3-1.4.2-1.5-.1-.2-.3-.3-.6-.4Z"/>
  </svg>
  <span class="wa-label">Chat with us</span>
</a>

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
<style>
.wa-float {
  position: fixed; right: 28px; bottom: 28px; z-index: 9998;
  display: inline-flex; align-items: center; gap: 0;
  height: 54px; min-width: 54px; padding: 0 15px;
  border-radius: 999px; background: #25d366; color: #fff;
  text-decoration: none; font-weight: 600; font-size: 14px;
  box-shadow: 0 8px 24px rgba(37, 211, 102, .35), 0 2px 6px rgba(0,0,0,.15);
  transition: transform .2s ease, box-shadow .2s ease, gap .25s ease;
}
.wa-float svg { width: 24px; height: 24px; flex-shrink: 0; }
.wa-float .wa-label { max-width: 0; overflow: hidden; white-space: nowrap; transition: max-width .3s ease; }
.wa-float:hover { transform: translateY(-2px); gap: 8px; box-shadow: 0 12px 28px rgba(37, 211, 102, .45), 0 2px 6px rgba(0,0,0,.15); }
.wa-float:hover .wa-label { max-width: 120px; }
.wa-float::before {
  content: ""; position: absolute; inset: 0; border-radius: inherit; z-index: -1;
  background: #25d366; animation: waPing 2.4s ease-out infinite;
}
@keyframes waPing { 0% { transform: scale(1); opacity: .5; } 70%, 100% { transform: scale(1.35); opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .wa-float::before { animation: none; } }
/* keep scroll-to-top above the WhatsApp button */
.upscroll-button { bottom: 94px !important; right: 33px !important; }
@media (max-width: 560px) {
  .wa-float { right: 16px; bottom: 16px; height: 50px; min-width: 50px; padding: 0 13px; }
  .upscroll-button { bottom: 78px !important; right: 21px !important; }
}
@media print { .wa-float { display: none; } }
</style>
