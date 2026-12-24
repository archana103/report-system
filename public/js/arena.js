/* Epignosis Arena: charts for the hub (/arena) and market pages (/arena/{slug}).
   Free view: the page receives the intensity score, its band, the names of up to 20% of the
   companies and the bubble positions for the cross-market chart. Everything else is drawn as a locked
   placeholder; the real figures are never sent to the browser. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var band = function (s) { return s >= 70 ? ['Intense', '#dc2626'] : s >= 55 ? ['High', '#f97316'] : s >= 40 ? ['Elevated', '#f59e0b'] : ['Moderate', '#16a34a']; };
  var cut = function (s, n) { s = String(s || ''); return s.length > n ? s.slice(0, n - 1) + '…' : s; };
  var LOCK = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
  var HATCH = '<defs><pattern id="arHatch" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="var(--td-pan)"/><line x1="0" y1="0" x2="0" y2="8" stroke="var(--td-lock)" stroke-width="4"/></pattern></defs>';
  var X = 'XX.X';
  var f1 = function (v) { return (Math.round(v * 10) / 10).toFixed(1); };
  var sgn = function (v) { return (v > 0 ? '+' : v < 0 ? '−' : '') + f1(Math.abs(v)); };
  var num = function (v) { return Number(v).toLocaleString('en-US', { maximumFractionDigits: 1 }); };
  var draws = {};

  // ---------- cross-market chart: positions arrive as fractions, so no HHI, turnover or size is shown ----------
  function mapChart(points, base, current) {
    return function () {
      var s = $('arMapSvg'); if (!s) return;
      var W = s.clientWidth, H = s.clientHeight; if (!W) return;
      var nar = W < 560, L = 30, R = 16, T = 16, B = 34, iw = W - L - R, ih = H - T - B;
      var x = function (f) { return L + iw * f; }, y = function (f) { return T + ih * (1 - f); };
      var rr = function (f) { return 10 + (f || 0) * (nar ? 24 : 38); };
      var xc = x(points.length ? points[0].xc : 0.5), yc = y(0.5);
      var g = '<rect x="' + xc + '" y="' + T + '" width="' + (L + iw - xc) + '" height="' + (yc - T) + '" fill="var(--td-pan)" opacity=".7"/><rect x="' + L + '" y="' + yc + '" width="' + (xc - L) + '" height="' + (T + ih - yc) + '" fill="var(--td-pan)" opacity=".7"/>';
      g += '<rect x="' + L + '" y="' + T + '" width="' + iw + '" height="' + ih + '" fill="none" stroke="var(--td-line)"/>';
      g += '<line x1="' + xc + '" x2="' + xc + '" y1="' + T + '" y2="' + (T + ih) + '" stroke="var(--td-muted)" stroke-dasharray="4 4"/><line x1="' + L + '" x2="' + (L + iw) + '" y1="' + yc + '" y2="' + yc + '" stroke="var(--td-muted)" stroke-dasharray="4 4"/>';
      var q = function (tx, ty, a, t) { return '<text x="' + tx + '" y="' + ty + '" text-anchor="' + a + '" style="fill:var(--td-ink);font-weight:600">' + t + '</text>'; };
      g += q(L + 8, T + 16, 'start', 'Battleground') + q(L + iw - 8, T + 16, 'end', 'Shake-up') + q(L + 8, T + ih - 8, 'start', 'Open field') + q(L + iw - 8, T + ih - 8, 'end', 'Fortress');
      if (!nar) g += '<text x="' + (L + 8) + '" y="' + (T + 32) + '" style="font-size:11px">many players, share moving fast</text><text x="' + (L + iw - 8) + '" y="' + (T + 32) + '" text-anchor="end" style="font-size:11px">leaders strong but under attack</text><text x="' + (L + 8) + '" y="' + (T + ih - 24) + '" style="font-size:11px">fragmented and stable</text><text x="' + (L + iw - 8) + '" y="' + (T + ih - 24) + '" text-anchor="end" style="font-size:11px">a few leaders, little change</text>';
      g += '<text x="' + (L + iw / 2) + '" y="' + (H - 6) + '" text-anchor="middle">Concentration →</text><text transform="translate(12 ' + (T + ih / 2) + ') rotate(-90)" text-anchor="middle">Share changing hands →</text>';
      var boxes = [];
      var place = function (cx, cy, r, txt) {
        var w = txt.length * 6.6, tries = [[cx, cy + r + 14], [cx, cy - r - 6], [cx + r + w / 2 + 6, cy + 4], [cx - r - w / 2 - 6, cy + 4]];
        for (var i = 0; i < tries.length; i++) {
          var tx = tries[i][0], ty = tries[i][1], bx = [tx - w / 2, ty - 11, tx + w / 2, ty + 3];
          if (bx[0] < L || bx[2] > L + iw) continue;
          if (!boxes.some(function (o) { return !(bx[2] < o[0] || bx[0] > o[2] || bx[3] < o[1] || bx[1] > o[3]); })) { boxes.push(bx); return tries[i]; }
        }
        return tries[0];
      };
      points.forEach(function (p) { var r = rr(p.r); boxes.push([x(p.x) - r, y(p.y) - r, x(p.x) + r, y(p.y) + r]); });
      points.slice().sort(function (a, b) { return (b.r || 0) - (a.r || 0); }).forEach(function (p) {
        var bc = band(p.score)[1], sel = p.slug === current, cx = x(p.x), cy = y(p.y), r = rr(p.r), nm = cut(p.name, 26), lp = place(cx, cy, r, nm);
        g += '<a href="' + esc(base + '/' + p.slug) + '"><g style="cursor:pointer"><circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="' + bc + '" fill-opacity=".78" stroke="' + (sel ? 'var(--td-ink)' : 'var(--td-card)') + '" stroke-width="' + (sel ? 3 : 1.5) + '"><title>' + esc(p.name) + ': intensity ' + p.score + ' (' + band(p.score)[0].toLowerCase() + ')</title></circle>' +
          '<text x="' + lp[0] + '" y="' + lp[1] + '" text-anchor="middle" style="fill:var(--td-ink);font-weight:' + (sel ? 700 : 500) + '">' + esc(nm) + '</text>' +
          '<text x="' + cx + '" y="' + (cy + 5) + '" text-anchor="middle" style="fill:#fff;stroke:none;font:700 13px Poppins,sans-serif">' + p.score + '</text></g></a>';
      });
      s.innerHTML = g;
    };
  }

  function observe() {
    if ('ResizeObserver' in window) {
      var ro = new ResizeObserver(function (es) { es.forEach(function (e) { var f = draws[e.target.id]; if (f) f(); }); });
      Object.keys(draws).forEach(function (k) { if ($(k)) ro.observe($(k)); });
    } else {
      window.addEventListener('resize', function () { Object.keys(draws).forEach(function (k) { draws[k](); }); });
    }
    Object.keys(draws).forEach(function (k) { draws[k](); });
  }

  // ---------- hub page ----------
  var hub = $('arMapData');
  if (hub) {
    var H0 = JSON.parse(hub.textContent);
    draws.arMap = mapChart(H0.map, H0.base, null);
    observe();
    return;
  }

  var el = $('arData');
  if (!el) return;
  var D = JSON.parse(el.textContent);
  var Y = D.years, N = Y.length, last = N - 1, M = D.market, Wt = D.weights, SC = D.scales;
  var NAMED = D.companies.filter(function (c) { return !c.locked; });
  var COMPS = [['dominance', 'Leader dominance', 'How much the top players hold (HHI)'], ['volatility', 'Share volatility', 'Share points changing hands per year'], ['churn', 'Entries and exits', 'New players and exits against players active'], ['price', 'Price pressure', 'Falling prices raise the score'], ['imports', 'Import competition', 'Imports as a share of the market']];
  var CCOL = { dominance: '#111827', volatility: '#0783df', churn: '#0ea5a4', price: '#f59e0b', imports: '#ef7d57' };
  var xAxis = function (x, H) { return Y.map(function (yy, i) { return '<text x="' + x(i) + '" y="' + (H - 6) + '" text-anchor="middle">' + yy + '</text>'; }).join(''); };

  // ---------- KPIs: 1 in 5 open ----------
  function kpis() {
    var lk = LOCK.replace('<svg', '<svg width="12" height="12"');
    $('arKpis').innerHTML = D.kpis.map(function (k) {
      return '<div class="ar-kpi"><small>' + esc(k.label) + '</small>' + (k.value == null ? '<strong class="ar-x">' + lk + ' ' + X + '</strong>' : '<strong class="td-num">' + num(k.value) + esc(k.unit) + '</strong>') + '</div>';
    }).join('');
  }

  // ---------- gauge (the one open figure) ----------
  draws.arGauge = function () {
    var s = $('arGaugeSvg'), W = s.clientWidth, H = s.clientHeight; if (!W || D.score == null) return;
    var sc = D.score, b = band(sc), cx = W / 2, cy = H - 80, r = Math.min(W / 2 - 30, H - 110), th = 18;
    var pt = function (v, rr) { var a = Math.PI * (1 - v / 100); return [cx + rr * Math.cos(a), cy - rr * Math.sin(a)]; };
    var arc = function (v0, v1, col) { var p0 = pt(v0, r), p1 = pt(v1, r); return '<path d="M' + p0[0] + ',' + p0[1] + 'A' + r + ',' + r + ' 0 0 1 ' + p1[0] + ',' + p1[1] + '" stroke="' + col + '" stroke-width="' + th + '" fill="none"/>'; };
    var g = arc(0, 39.6, '#16a34a') + arc(40.4, 54.6, '#f59e0b') + arc(55.4, 69.6, '#f97316') + arc(70.4, 100, '#dc2626');
    var n = pt(sc, r - th - 14);
    g += '<line x1="' + cx + '" y1="' + cy + '" x2="' + n[0] + '" y2="' + n[1] + '" stroke="var(--td-ink)" stroke-width="4" stroke-linecap="round"/><circle cx="' + cx + '" cy="' + cy + '" r="8" fill="var(--td-ink)"/>';
    [0, 40, 55, 70, 100].forEach(function (v) { var p = pt(v, r + th / 2 + 10); g += '<text x="' + p[0] + '" y="' + (p[1] + 4) + '" text-anchor="middle" style="font-size:11px">' + v + '</text>'; });
    g += '<text x="' + cx + '" y="' + (cy + 44) + '" text-anchor="middle" style="font:800 38px Poppins,sans-serif;fill:var(--td-ink);stroke-width:0">' + sc + '<tspan style="font:500 14px Inter,sans-serif;fill:var(--td-muted)"> / 100</tspan></text>';
    g += '<text x="' + cx + '" y="' + (cy + 66) + '" text-anchor="middle" style="font:600 13px Inter,sans-serif;fill:' + b[1] + ';stroke-width:0">' + b[0] + ' intensity, ' + Y[last] + '</text>';
    s.innerHTML = g;
  };

  // ---------- locked placeholders ----------
  draws.arDb = function () {
    var s = $('arDbSvg'), box = $('arDb'), W = s.clientWidth; if (!W) return;
    var rows = Math.min(D.companies.length, 8), rh = 32, T = 24, H = Math.max(300, T + rows * rh + 10); box.style.minHeight = H + 'px';
    var L = W < 520 ? 120 : 170, R = 56, x = function (f) { return L + (W - L - R) * f; };
    var mxv = Math.max.apply(null, [5].concat(D.moves.filter(Boolean).map(function (m) { return Math.max(m.a, m.b) * 1.3; })));
    var g = HATCH;
    [0, .25, .5, .75, 1].forEach(function (f) { g += '<line x1="' + x(f) + '" x2="' + x(f) + '" y1="' + (T - 6) + '" y2="' + (H - 6) + '" stroke="var(--td-line)"/>'; });
    D.companies.slice(0, rows).forEach(function (c, i) {
      var y = T + i * rh + rh / 2;
      g += '<text x="' + (L - 10) + '" y="' + (y + 4) + '" text-anchor="end"' + (c.locked ? '' : ' style="fill:var(--td-ink)"') + '>' + esc(c.locked ? 'Locked company' : cut(c.company, W < 520 ? 16 : 24)) + '</text>';
      var mv = D.moves[c.rank - 1];
      if (mv) {
        var d = mv.b - mv.a, col = d >= 0 ? 'var(--td-up)' : 'var(--td-down)', sx = function (v) { return x(.04 + .92 * v / mxv); };
        g += '<line x1="' + sx(mv.a) + '" x2="' + sx(mv.b) + '" y1="' + y + '" y2="' + y + '" stroke="' + col + '" stroke-width="5" stroke-linecap="round" opacity=".55"/>';
        g += '<circle cx="' + sx(mv.a) + '" cy="' + y + '" r="6" fill="var(--td-card)" stroke="var(--td-muted)" stroke-width="2"><title>' + Y[0] + ': ' + f1(mv.a) + '%</title></circle><circle cx="' + sx(mv.b) + '" cy="' + y + '" r="7" fill="' + col + '"><title>' + Y[last] + ': ' + f1(mv.b) + '%</title></circle>';
        g += '<text x="' + (W - 4) + '" y="' + (y + 4) + '" text-anchor="end" style="fill:' + col + ';font-weight:700">' + sgn(d) + '</text>';
      } else {
        g += '<rect x="' + x(.08) + '" y="' + (y - 6) + '" width="' + (x(.92) - x(.08)) + '" height="12" rx="6" fill="url(#arHatch)" opacity=".8"/>';
        g += '<text x="' + (W - 4) + '" y="' + (y + 4) + '" text-anchor="end" style="letter-spacing:.1em">' + X + '</text>';
      }
    });
    s.setAttribute('height', H); s.innerHTML = g;
  };
  draws.arWf = function () {
    var s = $('arWfSvg'), box = $('arWf'), W = s.clientWidth; if (!W) return;
    var groups = ['Top 3', 'Other global players', 'Regional players', 'Local players', 'Long tail (Others)'];
    var rh = 54, T = 10, H = T + groups.length * rh + 20; box.style.minHeight = H + 'px';
    var nar = W < 520, L = nar ? 110 : 170, cx = L + (W - L - 20) / 2;
    var g = HATCH + '<line x1="' + cx + '" x2="' + cx + '" y1="' + T + '" y2="' + (H - 14) + '" stroke="var(--td-muted)"/>';
    groups.forEach(function (k, i) {
      var y = T + i * rh;
      g += '<text x="' + (L - 14) + '" y="' + (y + 24) + '" text-anchor="end" style="fill:var(--td-ink);font-weight:600">' + esc(nar ? k.replace(' players', '').replace(' (Others)', '') : k) + '</text>';
      var gr = D.groups[i];
      if (gr) {
        var d = gr.end - gr.start, col = d >= 0 ? 'var(--td-up)' : 'var(--td-down)', half = (W - L - 20) / 2, w = Math.max(2, half * Math.min(1, Math.abs(d) / 10));
        g += '<text x="' + (L - 14) + '" y="' + (y + 40) + '" text-anchor="end" style="font-size:11px">' + f1(gr.start) + '% → ' + f1(gr.end) + '%</text>';
        g += '<rect x="' + (d >= 0 ? cx : cx - w) + '" y="' + (y + 10) + '" width="' + w + '" height="22" rx="4" fill="' + col + '" opacity=".85"/>';
        g += '<text x="' + (d >= 0 ? cx + w + 6 : cx - w - 6) + '" y="' + (y + 26) + '" text-anchor="' + (d >= 0 ? 'start' : 'end') + '" style="fill:' + col + ';font-weight:700">' + sgn(d) + ' pts</text>';
      } else {
        g += '<text x="' + (L - 14) + '" y="' + (y + 40) + '" text-anchor="end" style="font-size:11px;letter-spacing:.08em">' + X + '% → ' + X + '%</text>';
        g += '<rect x="' + (cx - (W - L - 20) * .3) + '" y="' + (y + 10) + '" width="' + (W - L - 20) * .6 + '" height="22" rx="4" fill="url(#arHatch)" opacity=".8"/>';
      }
    });
    s.setAttribute('height', H); s.innerHTML = g;
  };
  draws.arAr = function () {
    var s = $('arArSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var L = 36, R = 10, T = 8, B = 26, iw = W - L - R, ih = H - T - B;
    var x = function (i) { return L + (N > 1 ? iw * i / (N - 1) : iw / 2); }, y = function (v) { return T + ih * (1 - v / 100); };
    var g = HATCH;
    [0, 25, 50, 75, 100].forEach(function (v) { g += '<line x1="' + L + '" x2="' + (L + iw) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (L - 6) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v + '%</text>'; });
    g += '<rect x="' + L + '" y="' + y(100) + '" width="' + iw + '" height="' + ih + '" fill="url(#arHatch)" opacity=".8"/>';
    s.innerHTML = g + xAxis(x, H);
  };
  draws.arBp = function () {
    var s = $('arBpSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var n = Math.max(2, D.named_count), nar = W < 520, L = 28, R = nar ? 96 : 170, T = 14, B = 26, iw = W - L - R, ih = H - T - B;
    var x = function (i) { return L + (N > 1 ? iw * i / (N - 1) : iw / 2); }, y = function (r) { return T + ih * (r - 1) / Math.max(1, n - 1); };
    var g = '';
    for (var r = 1; r <= n; r++) g += '<text x="' + (L - 10) + '" y="' + (y(r) + 4) + '" text-anchor="end">' + r + '</text><line x1="' + L + '" x2="' + (L + iw) + '" y1="' + y(r) + '" y2="' + y(r) + '" stroke="var(--td-line)" stroke-dasharray="2 4"/>';
    // Only the latest rank of the named companies is shown; earlier years are locked
    if (last > 0) g += HATCH + '<a href="#" data-open><rect x="' + (x(0) - 8) + '" y="' + (T - 8) + '" width="' + (x(last - 1) - x(0) + 16) + '" height="' + (ih + 16) + '" rx="8" fill="url(#arHatch)" opacity=".75" style="cursor:pointer"/>' +
      '<text x="' + ((x(0) + x(last - 1)) / 2) + '" y="' + (T + ih / 2 + 4) + '" text-anchor="middle" style="fill:var(--td-ink);font-weight:600;cursor:pointer">🔒 Earlier ranks locked</text></a>';
    D.companies.forEach(function (c) {
      var yy = y(c.rank);
      g += '<circle cx="' + x(last) + '" cy="' + yy + '" r="' + (c.locked ? 5 : 6.5) + '" fill="' + (c.locked ? 'var(--td-lock)' : '#0783df') + '"/>';
      g += c.locked ? '<a href="#" data-open><text x="' + (x(last) + 10) + '" y="' + (yy + 4) + '" style="font-size:11.5px;cursor:pointer">Locked</text></a>'
        : '<text x="' + (x(last) + 10) + '" y="' + (yy + 4) + '" style="fill:var(--td-ink);font-size:11.5px;font-weight:600">' + esc(cut(c.company, nar ? 12 : 22)) + '</text>';
    });
    s.innerHTML = g + xAxis(x, H);
  };
  draws.arSt = function () {
    var s = $('arStSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var yrs = Y.slice(1), L = 34, R = 8, T = 22, B = 26, iw = W - L - R, ih = H - T - B, bw = Math.min(70, iw / Math.max(1, yrs.length) * .56), y = function (v) { return T + ih * (1 - v / 100); };
    var g = HATCH;
    [0, 25, 50, 75, 100].forEach(function (v) { g += '<line x1="' + L + '" x2="' + (L + iw) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (L - 6) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v + '</text>'; });
    yrs.forEach(function (yy, i) {
      var cx = L + iw * (i + .5) / yrs.length, v = D.history[i], top = v == null ? 55 : v;
      g += '<rect x="' + (cx - bw / 2) + '" y="' + y(top) + '" width="' + bw + '" height="' + (y(0) - y(top)) + '" rx="3" fill="' + (v == null ? 'url(#arHatch)' : band(v)[1]) + '" opacity="' + (v == null ? .8 : .85) + '"/>';
      g += '<text x="' + cx + '" y="' + (y(top) - 6) + '" text-anchor="middle" style="fill:var(--td-ink);font-weight:700">' + (v == null ? 'XX' : Math.round(v)) + '</text><text x="' + cx + '" y="' + (H - 6) + '" text-anchor="middle">' + yy + '</text>';
    });
    s.innerHTML = g;
  };

  // ---------- signals: names and weights (the method), values locked ----------
  function comps() {
    var ws = 0; COMPS.forEach(function (k) { ws += Wt[k[0]] || 0; });
    $('arComp').innerHTML = COMPS.map(function (k, i) { return [k, D.signals[i]]; }).filter(function (p) { return Wt[p[0][0]]; }).map(function (p) {
      var k = p[0], v = p[1];
      var bar = v == null ? '<i style="width:100%;background:repeating-linear-gradient(90deg,var(--td-lock) 0 10px,transparent 10px 13px)"></i>' : '<i style="width:' + v + '%;background:' + CCOL[k[0]] + '"></i>';
      return '<div class="ar-crow"><span>' + k[1] + '<small>' + k[2] + '</small></span><div class="tr">' + bar + '</div><span class="v ' + (v == null ? 'ar-x">XX' : 'td-num">' + Math.round(v)) + '</span><span class="w">× ' + Math.round(Wt[k[0]] / ws * 100) + '% wt</span></div>';
    }).join('') + '<p class="ar-hint" style="margin:6px 0 0">The other signals\' scores and the raw values behind them (HHI, share points changing hands, entries and exits, price change, import share) come with the full data. <a href="#" data-open style="color:var(--td-blue)">Unlock</a></p>';
  }
  function events() {
    var ev = D.events.length ? D.events : [null, null, null];
    $('arEvents').innerHTML = ev.map(function (e) {
      if (!e) return '<div class="ar-ev"><span class="yr ar-x">XXXX</span><span class="dot" style="background:var(--td-lock)"></span><span><span class="ar-lock">' + LOCK + ' Locked company</span> · entered or exited<br><span class="ar-hint">Details come with the full data.</span></span></div>';
      var col = e.event === 'Entry' ? 'var(--td-up)' : 'var(--td-down)', verb = e.event === 'Entry' ? 'entered' : 'exited';
      return '<div class="ar-ev"><span class="yr">' + e.year + '</span><span class="dot" style="background:' + col + '"></span><span>' + (e.company ? '<b>' + esc(e.company) + '</b>' : '<span class="ar-lock">' + LOCK + ' Locked company</span>') + ' · ' + verb + '<br><span class="ar-hint">' + esc(e.note || 'Name and details come with the full data.') + '</span></span></div>';
    }).join('') + '<p style="margin:10px 0 0"><button type="button" class="td-btn ghost" data-open>Unlock entries and exits</button></p>';
  }
  function method() {
    var lines = [
      ['Leader dominance (' + Wt.dominance + '%)', 'Herfindahl-Hirschman Index of named companies. ' + Number(SC.dominance).toLocaleString() + ' or more scores 100.'],
      ['Share volatility (' + Wt.volatility + '%)', 'Half the sum of every company\'s share change on the year before. ' + SC.volatility + ' points or more scores 100.'],
      ['Entries and exits (' + Wt.churn + '%)', 'Entries plus exits in the year divided by active named players. ' + Math.round(SC.churn * 100) + '% or more scores 100.'],
      ['Price pressure (' + Wt.price + '%)', 'From the Price Tracker: no change scores 50; a fall of ' + SC.price + '% or more scores 100; a rise of ' + SC.price + '% or more scores 0.'],
      ['Import competition (' + Wt.imports + '%)', 'From Trade Data: imports as a share of the market. ' + SC.imports + '% or more scores 100. Left out, and weights rescaled, where imports do not apply.'],
      ['Bands', 'Below 40 moderate · 40–55 elevated · 55–70 high · 70 and above intense.']];
    $('arMethod').innerHTML = lines.map(function (l) { return '<div><b>' + l[0] + '</b>' + l[1] + '</div>'; }).join('');
  }
  function table() {
    var cell = function (v, big) { return v == null ? '<td class="r ar-x">' + X + '</td>' : '<td class="r td-num" style="background:var(--td-blue-soft);font-weight:600">' + (big ? Number(v).toLocaleString() : f1(v)) + '</td>'; };
    var h = '<thead><tr><th>#</th><th>Company</th>' + Y.map(function (y) { return '<th class="r">' + y + '</th>'; }).join('') + '<th class="r">Change</th></tr></thead><tbody>';
    var ri = 0;
    D.companies.forEach(function (c) {
      var row = D.table[ri++].map(function (v) { return cell(v); }).join('');
      h += c.locked
        ? '<tr class="ar-locked"><td>' + c.rank + '</td><td><span class="ar-lock">' + LOCK + ' Locked company</span></td>' + row + '<td class="r ar-x">' + X + '</td></tr>'
        : '<tr class="open"><td>' + c.rank + '</td><td><b>' + esc(c.company) + '</b></td>' + row + '<td class="r ar-x">' + X + '</td></tr>';
    });
    if (D.has_others) h += '<tr class="ar-locked"><td></td><td>Others</td>' + D.table[ri++].map(function (v) { return cell(v); }).join('') + '<td></td></tr>';
    h += '<tr class="ar-locked"><td></td><td><b>Market size</b> <span class="ar-hint">' + esc(M.unit) + '</span></td>' + D.table[ri].map(function (v) { return cell(v, true); }).join('') + '<td></td></tr></tbody>';
    $('arTbl').innerHTML = h;
  }

  if ($('arMap')) draws.arMap = mapChart(D.map || [], D.endpoints.base, M.slug);

  // ---------- request form ----------
  var CAPTCHA_KEY = D.recaptcha_site_key || '', captchaId;
  function loadCaptcha() {
    if (!CAPTCHA_KEY) return;
    var render = function () { if (window.grecaptcha && window.grecaptcha.render && $('arCaptcha')) { try { captchaId = window.grecaptcha.render('arCaptcha', { sitekey: CAPTCHA_KEY }); } catch (x) { /* already rendered */ } } else setTimeout(render, 300); };
    if (!document.getElementById('recaptcha-script')) { var sc = document.createElement('script'); sc.id = 'recaptcha-script'; sc.src = 'https://www.google.com/recaptcha/api.js'; sc.async = true; sc.defer = true; document.head.appendChild(sc); }
    render();
  }
  function openForm() {
    $('tdModal').innerHTML = '<div class="td-overlay" id="tdOv"><div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="arMT">' +
      '<div class="td-mhead"><h3 id="arMT">Request full market data</h3><p>' + esc(M.name) + ': every company, share history and the Excel data. An analyst will contact you within one business day.</p><button type="button" class="x" aria-label="Close" data-close>&times;</button></div>' +
      '<form class="td-form" id="arForm" novalidate>' +
      '<label class="td-f">Full name *<input name="full_name" required maxlength="255" autocomplete="name"></label>' +
      '<label class="td-f">Work email *<input name="work_email" type="email" required maxlength="255" autocomplete="email"></label>' +
      '<label class="td-f">Company *<input name="company" required maxlength="255" autocomplete="organization"></label>' +
      '<label class="td-f">Phone *<input name="phone" type="tel" required maxlength="40" autocomplete="tel"></label>' +
      '<label class="td-f">Country *<input name="country" required maxlength="100" autocomplete="country-name"></label>' +
      '<label class="td-f">Select subject *<select name="subject">' + D.subjects.map(function (s) { return '<option>' + esc(s) + '</option>'; }).join('') + '</select></label>' +
      '<label class="td-f w">Specific requirement *<textarea name="requirement" required maxlength="3000" placeholder="Companies, regions or years you need, how you will use the data, delivery format"></textarea></label>' +
      '<input class="td-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">' +
      (CAPTCHA_KEY ? '<div class="td-f w"><div id="arCaptcha"></div></div>' : '') +
      '<label class="td-chk"><input type="checkbox" name="consent" value="1"> I agree that Epignosis Insights may contact me about this request.</label>' +
      '<p class="td-err" id="arErr" role="alert"></p>' +
      '<div class="td-acts"><button type="button" class="td-btn ghost" data-close>Cancel</button><button type="submit" class="td-btn" id="arGo">Request data</button></div>' +
      '</form></div></div>';
    loadCaptcha();
    setTimeout(function () { var f = document.querySelector('#arForm input[name=full_name]'); if (f) f.focus(); }, 30);
    $('arForm').addEventListener('submit', send);
  }
  function closeForm() { $('tdModal').innerHTML = ''; }
  function send(e) {
    e.preventDefault();
    var f = e.target, err = $('arErr'), v = function (n) { return (f.elements[n].value || '').trim(); };
    if (!v('full_name') || !v('company') || !v('phone') || !v('country') || !v('requirement')) { err.textContent = 'Please fill in every field marked *.'; return; }
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v('work_email'))) { err.textContent = 'Please enter a valid work email.'; return; }
    if (!f.elements.consent.checked) { err.textContent = 'Please tick the box so our team can contact you.'; return; }
    var body = { full_name: v('full_name'), work_email: v('work_email'), company: v('company'), phone: v('phone'), country: v('country'),
      subject: v('subject'), requirement: v('requirement'), consent: 1, website: v('website'), market_id: M.id };
    if (CAPTCHA_KEY) { try { body['g-recaptcha-response'] = window.grecaptcha ? window.grecaptcha.getResponse(captchaId) : ''; } catch (x) { body['g-recaptcha-response'] = ''; } }
    err.textContent = ''; var go = $('arGo'); go.disabled = true; go.textContent = 'Sending…';
    var tok = document.querySelector('meta[name="csrf-token"]');
    fetch(D.endpoints.request, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': tok ? tok.content : '', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) {
          var first = res.j && res.j.errors ? Object.values(res.j.errors)[0][0] : (res.j && res.j.message) || 'Something went wrong. Please try again.';
          err.textContent = first; go.disabled = false; go.textContent = 'Request data';
          try { if (window.grecaptcha && captchaId !== undefined) window.grecaptcha.reset(captchaId); } catch (x) { /* ignore */ }
          return;
        }
        document.querySelector('.td-modal').innerHTML = '<div class="td-done"><h3>Request Submitted Successfully!</h3><p>' + esc(res.j.message || 'Thank you. Our team will contact you within one business day.') + '</p><p style="margin-top:16px"><button type="button" class="td-btn" data-close>Back to the market</button></p></div>';
      })
      .catch(function () { err.textContent = 'Your request could not be sent. Please check your connection and try again.'; go.disabled = false; go.textContent = 'Request data'; });
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-open]')) { e.preventDefault(); openForm(); }
    else if (e.target.closest('[data-close]') || e.target.id === 'tdOv') closeForm();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && $('tdOv')) closeForm(); });

  kpis(); comps(); events(); method(); table();
  observe();
})();
