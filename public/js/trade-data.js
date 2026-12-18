/* Epignosis Insights — Trade Data portal (public page).
   Reads the JSON in #tdData. Locked figures arrive as null from the server and are shown as XXXX. */
(function () {
  'use strict';
  var el = document.getElementById('tdData');
  if (!el) return;
  var P = JSON.parse(el.textContent);
  var $ = function (id) { return document.getElementById(id); };
  var LINES = P.lines, MONTHS = P.months, N = MONTHS.length;
  var BY = {}; LINES.forEach(function (l) { BY[l.code] = l; });
  var REPORTER = P.dataset.reporter;
  var S = { hs: null, flow: 'Import', page: 1, q: '' };

  // ---------- helpers ----------
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var LOCK = '<svg viewBox="0 0 12 12" aria-hidden="true"><rect x="2" y="5" width="8" height="6" rx="1" fill="currentColor"/><path d="M4 5V3.5a2 2 0 0 1 4 0V5" fill="none" stroke="currentColor" stroke-width="1.4"/></svg>';
  var M = '<span class="td-mask" title="Locked: request full access">' + LOCK + 'XXXX</span>';
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var ml = function (m) { return MN[+m.slice(5, 7) - 1] + ' ' + m.slice(2, 4); };
  var mlong = function (m) { return MN[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4); };
  function usd(v) {
    if (v == null) return '';
    var a = Math.abs(v), s = v < 0 ? '−' : '';
    if (a >= 1e9) return s + '$' + (a / 1e9).toFixed(2) + ' bn';
    if (a >= 1e6) return s + '$' + (a / 1e6).toFixed(1) + ' m';
    if (a >= 1e3) return s + '$' + (a / 1e3).toFixed(0) + ' k';
    return s + '$' + a.toFixed(0);
  }
  var short = function (v) { return usd(v).replace(' ', ''); };
  var fmt = function (n, d) { return n == null ? '' : Number(n).toLocaleString('en-US', { maximumFractionDigits: d == null ? 2 : d }); };
  var col = function () { return S.flow === 'Import' ? 'var(--td-imp)' : 'var(--td-exp)'; };
  var ser = function (hs, f) { return ((P.series[hs] || {})[f]) || []; };
  var lastIdx = N - 1;
  var mom = function (a) { var x = a[lastIdx], y = a[lastIdx - 1]; return x != null && y ? (x / y - 1) * 100 : null; };
  var chg = function (c, word) { return c == null ? '' : '<em class="' + (c >= 0 ? 'td-up' : 'td-down') + '">' + (c >= 0 ? '▲' : '▼') + ' ' + Math.abs(c).toFixed(1) + '%' + (word ? ' ' + word : '') + '</em>'; };
  var HATCH = '<defs><pattern id="tdHz" width="18" height="12" patternUnits="userSpaceOnUse"><rect width="16" height="10" rx="1.5" fill="var(--td-lock)" opacity=".6"/></pattern>' +
    '<pattern id="tdHd" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="var(--td-pan)"/><rect width="3" height="8" fill="var(--td-lock)"/></pattern></defs>';

  // Start on the line in the address (#hs-847150), else the largest import line
  (function () {
    var h = (location.hash.match(/^#hs-(\d+)/) || [])[1];
    var first = ((P.mix.Import || P.mix.Export || [])[0] || {}).code || (LINES[0] || {}).code;
    S.hs = h && BY[h] ? h : first;
  })();

  // ---------- ticker ----------
  (function () {
    var items = LINES.map(function (l) {
      var a = ser(l.code, 'Import'), v = a[lastIdx];
      if (v == null) return '';
      return '<span class="td-it">' + esc(l.product) + ' · Imports ' + ml(MONTHS[lastIdx]) + '<b>' + usd(v) + '</b>' + (mom(a) == null ? '' : '<span class="' + (mom(a) >= 0 ? 'td-up' : 'td-down') + '">' + (mom(a) >= 0 ? '▲' : '▼') + ' ' + Math.abs(mom(a)).toFixed(1) + '%</span>') + '</span>';
    }).join('');
    $('tdTicker').innerHTML = items + items;
  })();

  // ---------- sidebar ----------
  function side() {
    var q = S.q.toLowerCase();
    var html = LINES.filter(function (l) { return !q || l.code.indexOf(q) >= 0 || l.product.toLowerCase().indexOf(q) >= 0; }).map(function (l) {
      var a = ser(l.code, S.flow), v = a[lastIdx], c = mom(a);
      return '<button type="button" class="td-item' + (l.code === S.hs ? ' sel' : '') + '" data-hs="' + esc(l.code) + '">' +
        '<span><span class="nm">' + esc(l.product) + '</span><br><span class="ct">HS ' + esc(l.code) + ' · ' + (l.open ? '<span class="op">Full sample</span>' : '<span class="lk">' + LOCK + 'Partly locked</span>') + '</span></span>' +
        '<span><span class="pr td-num">' + (v != null ? usd(v) : '') + '</span><br><span class="ch">' + (c == null ? '' : '<span class="' + (c >= 0 ? 'td-up' : 'td-down') + '">' + (c >= 0 ? '▲' : '▼') + ' ' + Math.abs(c).toFixed(1) + '%</span>') + '</span></span></button>';
    }).join('');
    $('tdList').innerHTML = html || '<p class="td-tag" style="padding:10px">No HS line matches your search.</p>';
  }

  // ---------- trend ----------
  function kpis() {
    var l = BY[S.hs], im = ser(S.hs, 'Import'), ex = ser(S.hs, 'Export');
    var year = MONTHS[lastIdx].slice(0, 4), ytdIdx = MONTHS.map(function (m, i) { return m.slice(0, 4) === year ? i : -1; }).filter(function (i) { return i >= 0; });
    var ytd = function (a) { var t = 0, ok = true; ytdIdx.forEach(function (i) { if (a[i] == null) ok = false; else t += a[i]; }); return ok ? usd(t) : null; };
    var period = MN[+MONTHS[ytdIdx[0]].slice(5, 7) - 1] + '–' + MN[+MONTHS[lastIdx].slice(5, 7) - 1] + ' ' + year;
    var yi = ytd(im), ye = ytd(ex);
    $('tdKpis').innerHTML =
      '<div class="td-kpi i"><small>Imports, ' + mlong(MONTHS[lastIdx]) + '</small><strong class="td-num">' + (im[lastIdx] != null ? usd(im[lastIdx]) : M) + '</strong>' + chg(mom(im), 'vs ' + MN[+MONTHS[lastIdx - 1 < 0 ? 0 : lastIdx - 1].slice(5, 7) - 1]) + '</div>' +
      '<div class="td-kpi e"><small>Exports, ' + mlong(MONTHS[lastIdx]) + '</small><strong class="td-num">' + (ex[lastIdx] != null ? usd(ex[lastIdx]) : M) + '</strong>' + chg(mom(ex), 'vs ' + MN[+MONTHS[lastIdx - 1 < 0 ? 0 : lastIdx - 1].slice(5, 7) - 1]) + '</div>' +
      '<div class="td-kpi"><small>Imports, ' + period + '</small><strong>' + (yi ? '<span class="td-num">' + yi + '</span>' : M) + '</strong></div>' +
      '<div class="td-kpi"><small>Exports, ' + period + '</small><strong>' + (ye ? '<span class="td-num">' + ye + '</span>' : M) + '</strong></div>';
    var bal = (ex[lastIdx] || 0) - (im[lastIdx] || 0);
    $('tdTitle').textContent = l.product + ': ' + REPORTER + ' ran a ' + (bal >= 0 ? 'surplus' : 'deficit') + ' of ' + usd(Math.abs(bal)) + ' in ' + mlong(MONTHS[lastIdx]);
    var openFrom = l.open ? 0 : P.open_from;
    $('tdLede').textContent = 'HS ' + l.code + (l.unit ? ', unit ' + l.unit : '') + '. Import and export value per month. ' +
      (l.open ? 'This line is a free sample: every month is open.' : mlong(MONTHS[openFrom]) + ' – ' + mlong(MONTHS[lastIdx]) + ' is open; ' + mlong(MONTHS[0]) + ' – ' + mlong(MONTHS[openFrom - 1] || MONTHS[0]) + ' unlocks on request.');
  }

  var draws = {};
  draws.tdTrend = function () {
    var s = $('tdTrendSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var l = BY[S.hs], im = ser(S.hs, 'Import'), ex = ser(S.hs, 'Export'), openFrom = l.open ? 0 : P.open_from;
    var narrow = W < 520, L = narrow ? 52 : 60, R = narrow ? 66 : 84, T = 16, B = 30, iw = W - L - R, ih = H - T - B;
    var vals = im.concat(ex).filter(function (v) { return v != null; }), mx = Math.max.apply(null, vals.concat([1])) * 1.15;
    var x = function (i) { return L + (N > 1 ? iw * i / (N - 1) : iw / 2); }, y = function (v) { return T + ih * (1 - v / mx); };
    var g = HATCH;
    var x0 = openFrom > 0 ? x(openFrom) - iw / Math.max(1, N - 1) / 2 : L;
    if (openFrom > 0) g += '<rect x="' + L + '" y="' + T + '" width="' + Math.max(0, x0 - L) + '" height="' + ih + '" fill="url(#tdHz)"/>';
    [0, .25, .5, .75, 1].forEach(function (f) { var v = mx * f; g += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (L - 8) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + (v ? short(v) : '0') + '</text>'; });
    var stp = Math.max(1, Math.ceil(N / (narrow ? 4 : 8)));
    MONTHS.forEach(function (m, i) { if ((lastIdx - i) % stp === 0) g += '<text x="' + x(i) + '" y="' + (H - 8) + '" text-anchor="middle">' + ml(m) + '</text>'; });
    function line(a, c) {
      var pts = []; a.forEach(function (v, i) { if (v != null) pts.push([x(i), y(v)]); });
      if (!pts.length) return '';
      var d = 'M' + pts.map(function (p) { return p[0].toFixed(1) + ',' + p[1].toFixed(1); }).join('L');
      var out = '<path d="' + d + 'L' + pts[pts.length - 1][0] + ',' + (T + ih) + 'L' + pts[0][0] + ',' + (T + ih) + 'Z" fill="' + c + '" opacity=".08"/><path d="' + d + '" fill="none" stroke="' + c + '" stroke-width="2.5" stroke-linejoin="round"/>';
      if (pts.length <= 14) out += pts.map(function (p) { return '<circle cx="' + p[0] + '" cy="' + p[1] + '" r="3.5" fill="var(--td-card)" stroke="' + c + '" stroke-width="2"/>'; }).join('');
      var lp = pts[pts.length - 1];
      return out + '<text x="' + (lp[0] + 8) + '" y="' + (lp[1] + 4) + '" style="fill:' + c + ';font-weight:600">' + short(a[lastIdx]) + '</text>';
    }
    s.innerHTML = g + line(im, 'var(--td-imp)') + line(ex, 'var(--td-exp)');
    var u = $('tdTrendLock'), lockedMonths = openFrom;
    $('tdTrendLockTxt').textContent = lockedMonths + ' of ' + N + ' months locked';
    u.style.left = ((L + x0) / 2) + 'px'; u.style.top = (T + ih / 2) + 'px';
    u.style.display = openFrom > 0 && (x0 - L) > 200 ? 'flex' : 'none';
  };

  // ---------- heatmap ----------
  var heatCol = function (z) { var a = Math.min(1, Math.abs(z) / 15); return 'color-mix(in srgb,' + (z >= 0 ? 'var(--td-heat-up)' : 'var(--td-heat-down)') + ' ' + Math.round(12 + a * 78) + '%,var(--td-card))'; };
  function heatHead() {
    $('tdHeatTitle').textContent = S.flow + ' seasonality heatmap';
    $('tdHeatLede').textContent = 'Each cell compares a month\'s ' + S.flow.toLowerCase() + ' value with that HS line\'s average month in ' + P.heat_base + '. Open months and free sample lines are coloured; the rest unlock on request.';
    $('tdHeatLegend').innerHTML = '<span><i style="background:' + heatCol(-15) + '"></i>15% or more below average</span><span><i style="background:' + heatCol(0) + '"></i>At average</span><span><i style="background:' + heatCol(15) + '"></i>15% or more above</span><span><i style="background:var(--td-lock)"></i>Locked</span>';
  }
  draws.tdHeat = function () {
    var s = $('tdHeatSvg'), box = $('tdHeat'), W = s.clientWidth; if (!W) return;
    var narrow = W < 620, rh = 30, T = 24, L = narrow ? 104 : 190;
    var H = T + rh * LINES.length + 6; box.style.minHeight = H + 'px';
    var cw = (W - L - 4) / Math.max(1, N), g = HATCH;
    var stp = Math.max(1, Math.ceil(N / Math.max(2, Math.floor((W - L) / 56))));
    MONTHS.forEach(function (m, i) { if ((lastIdx - i) % stp === 0) g += '<text x="' + (i === lastIdx ? W - 2 : L + cw * i + cw / 2) + '" y="14" text-anchor="' + (i === lastIdx ? 'end' : 'middle') + '">' + ml(m) + '</text>'; });
    LINES.forEach(function (l, j) {
      var yy = T + j * rh, z = ((P.heat[l.code] || {})[S.flow]) || [];
      var name = narrow && l.product.length > 14 ? l.product.slice(0, 13) + '…' : (l.product.length > 26 ? l.product.slice(0, 25) + '…' : l.product);
      g += '<g data-hs="' + esc(l.code) + '" style="cursor:pointer"><text x="' + (L - 8) + '" y="' + (yy + rh / 2 + 4) + '" text-anchor="end" style="' + (l.code === S.hs ? 'fill:var(--td-ink);font-weight:600' : '') + '">' + esc(name) + '</text>';
      for (var i = 0; i < N; i++) {
        var v = z[i];
        g += '<rect x="' + (L + cw * i + 1) + '" y="' + (yy + 1) + '" width="' + Math.max(1, cw - 2) + '" height="' + (rh - 2) + '" rx="2" fill="' + (v == null ? 'url(#tdHd)' : heatCol(v)) + '"><title>' + esc(l.product) + ', ' + mlong(MONTHS[i]) + ': ' + (v == null ? 'locked' : (v >= 0 ? '+' : '') + v + '% against average') + '</title></rect>';
        if (v != null && cw > 32) g += '<text x="' + (L + cw * i + cw / 2) + '" y="' + (yy + rh / 2 + 4) + '" text-anchor="middle" style="fill:var(--td-ink);stroke:none;font-size:10.5px">' + (v >= 0 ? '+' : '') + Math.round(v) + '</text>';
      }
      g += '</g>';
    });
    s.setAttribute('height', H);
    s.innerHTML = g;
  };

  // ---------- treemap ----------
  function squarify(items, x, y, w, h, out) {
    if (!items.length || w <= 0 || h <= 0) return;
    var side = Math.min(w, h), row = [], best = Infinity, i = 0;
    while (i < items.length) {
      var r = row.concat([items[i]]), S2 = r.reduce(function (a, o) { return a + o.a; }, 0);
      var worst = Math.max.apply(null, r.map(function (o) { return Math.max(side * side * o.a / (S2 * S2), S2 * S2 / (side * side * o.a)); }));
      if (worst > best) break; best = worst; row = r; i++;
    }
    var Sm = row.reduce(function (a, o) { return a + o.a; }, 0);
    if (w >= h) { var rw = Sm / h, yy = y; row.forEach(function (o) { out.push({ o: o, x: x, y: yy, w: rw, h: o.a / rw }); yy += o.a / rw; }); squarify(items.slice(i), x + rw, y, w - rw, h, out); }
    else { var rh = Sm / w, xx = x; row.forEach(function (o) { out.push({ o: o, x: xx, y: y, w: o.a / rh, h: rh }); xx += o.a / rh; }); squarify(items.slice(i), x, y + rh, w, h - rh, out); }
  }
  draws.tdMix = function () {
    var s = $('tdMixSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var mix = (P.mix[S.flow] || []).filter(function (m) { return m.share > 0; }), tot = mix.reduce(function (a, m) { return a + m.share; }, 0) || 1;
    var items = mix.map(function (m) { return { m: m, a: m.share / tot * W * H }; }), out = [];
    squarify(items, 0, 0, W, H, out);
    s.innerHTML = HATCH + out.map(function (t) {
      var m = t.o.m, l = BY[m.code] || { product: m.code }, open = m.value != null, sel = m.code === S.hs;
      var big = t.w > 110 && t.h > 46, mid = t.w > 56 && t.h > 24;
      var nm = l.product.length > Math.floor(t.w / 7.5) ? l.product.slice(0, Math.max(4, Math.floor(t.w / 7.5) - 1)) + '…' : l.product;
      return '<g data-hs="' + esc(m.code) + '" style="cursor:pointer"><rect x="' + (t.x + 1) + '" y="' + (t.y + 1) + '" width="' + Math.max(0, t.w - 2) + '" height="' + Math.max(0, t.h - 2) + '" rx="4" fill="' + (open ? col() : 'url(#tdHd)') + '" stroke="' + (sel ? 'var(--td-blue)' : 'none') + '" stroke-width="2.5"><title>' + esc(l.product) + ' (HS ' + esc(m.code) + ')' + (open ? ': ' + usd(m.value) + ', ' + m.share + '%' : ': locked') + '</title></rect>' +
        (big ? '<text x="' + (t.x + 10) + '" y="' + (t.y + 22) + '" style="fill:' + (open ? '#fff' : 'var(--td-ink)') + ';stroke:none;font-weight:600">' + esc(nm) + '</text><text x="' + (t.x + 10) + '" y="' + (t.y + 40) + '" style="fill:' + (open ? '#fff' : 'var(--td-muted)') + ';stroke:none">' + (open ? usd(m.value) + ' · ' + m.share + '%' : 'HS ' + esc(m.code) + ' · XXXX') + '</text>'
          : mid ? '<text x="' + (t.x + 8) + '" y="' + (t.y + 18) + '" style="fill:' + (open ? '#fff' : 'var(--td-ink)') + ';stroke:none;font-size:11px">' + esc(m.code) + '</text>' : '') + '</g>';
    }).join('');
    var w = P.window;
    $('tdMixLede').textContent = 'Share of ' + S.flow.toLowerCase() + ' value by HS line, ' + (w ? mlong(w[0]) + ' – ' + mlong(w[1]) : '') + '. Free sample lines show their value; select a tile to load a line.';
  };

  // ---------- trade balance ----------
  function balance() {
    var rows = LINES.map(function (l) { return { l: l, b: P.balance[l.code] }; });
    rows.sort(function (a, b) { return (a.b == null) - (b.b == null) || (a.b || 0) - (b.b || 0); });
    var mx = Math.max.apply(null, rows.map(function (r) { return Math.abs(r.b || 0); }).concat([1]));
    $('tdBal').innerHTML = rows.map(function (r) {
      var o = r.b != null, w = o ? Math.abs(r.b) / mx * 100 : 0;
      return '<div class="td-drow"><span>' + esc(r.l.product.length > 22 ? r.l.product.slice(0, 21) + '…' : r.l.product) + ' <span class="td-tag">' + esc(r.l.code) + '</span></span>' +
        (o ? '<div class="l">' + (r.b < 0 ? '<div class="b" style="width:' + w + '%;background:var(--td-imp)"></div>' : '') + '</div><div class="r">' + (r.b >= 0 ? '<div class="b" style="width:' + w + '%;background:var(--td-exp)"></div>' : '') + '</div>' : '<div class="lk"></div>') +
        '<span class="v">' + (o ? '<span class="td-num">' + (r.b < 0 ? '−' : '+') + usd(Math.abs(r.b)) + '</span>' : M) + '</span></div>';
    }).join('');
    var w = P.window;
    $('tdBalLede').textContent = 'Exports minus imports, ' + (w ? mlong(w[0]) + ' – ' + mlong(w[1]) : '') + '. Deficit to the left, surplus to the right. Free sample lines are open.';
  }

  // ---------- partners ----------
  function partners() {
    var list = ((P.partners[S.hs] || {})[S.flow]) || [], l = BY[S.hs];
    var period = P.dataset.partner_period ? ', ' + P.dataset.partner_period : '';
    if (!list.length) { $('tdPartners').innerHTML = '<p class="td-tag">No partner data for this line and flow.</p>'; $('tdPartLede').textContent = ''; return; }
    var openN = list.filter(function (p) { return p.value != null; }).length;
    $('tdPartLede').textContent = (S.flow === 'Import' ? 'Where ' + REPORTER + ' buys ' : 'Where ' + REPORTER + ' sells ') + l.product.toLowerCase() + ' (HS ' + l.code + ')' + period + '. ' + (l.open ? 'Every partner is open on this sample line.' : openN + ' of ' + list.length + ' partner values are open.');
    $('tdPartners').innerHTML = list.map(function (p, i) {
      var o = p.value != null, w = o ? p.pct : Math.max(18, 88 - i * 6);
      return '<div class="td-row"><span>' + (i + 1) + '. ' + esc(p.country) + '</span><div class="bar' + (o ? '' : ' lk') + '" style="width:' + w + '%;' + (o ? 'background:' + col() : '') + '"></div><span class="v">' + (o ? '<span class="td-num">' + usd(p.value) + '</span>' : M) + '</span></div>';
    }).join('');
  }

  // ---------- partner -> port Sankey ----------
  draws.tdFlow = function () {
    var F = P.flows[S.flow], card = $('tdFlowCard');
    if (!F) { card.style.display = 'none'; return; }
    card.style.display = '';
    var s = $('tdFlowSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var narrow = W < 620, Lm = narrow ? 92 : 170, Rm = narrow ? 104 : 210, gap = 8, nw = 12, T = 8;
    var nL = F.partners.length, nR = F.ports.length, k = (H - T * 2 - gap * (Math.max(nL, nR) - 1)) / 100;
    var place = function (arr) { var y = T, o = {}; arr.forEach(function (n) { o[n.name] = { y: y, h: Math.max(1, n.share * k), off: 0 }; y += n.share * k + gap; }); return o; };
    var lp = place(F.partners), rp = place(F.ports), x0 = Lm + nw, x1 = W - Rm, xm = (x0 + x1) / 2, top = (F.partners[0] || {}).name;
    var g = '', lab = '';
    F.partners.forEach(function (pn) {
      F.links.filter(function (lk) { return lk.from === pn.name; }).sort(function (a, b) { return F.ports.findIndex(function (p) { return p.name === a.to; }) - F.ports.findIndex(function (p) { return p.name === b.to; }); }).forEach(function (lk) {
        var A = lp[lk.from], B = rp[lk.to]; if (!A || !B) return;
        var h = lk.share * k, y0 = A.y + A.off, y1 = B.y + B.off; A.off += h; B.off += h;
        var o = lk.from === top;
        g += '<path d="M' + x0 + ',' + y0 + 'C' + xm + ',' + y0 + ' ' + xm + ',' + y1 + ' ' + x1 + ',' + y1 + 'L' + x1 + ',' + (y1 + h) + 'C' + xm + ',' + (y1 + h) + ' ' + xm + ',' + (y0 + h) + ' ' + x0 + ',' + (y0 + h) + 'Z" fill="' + (o ? col() : 'var(--td-lock)') + '" opacity="' + (o ? .5 : .45) + '"><title>' + esc(lk.from) + ' → ' + esc(lk.to) + (o ? ': ' + lk.share + '% of value' : ': locked') + '</title></path>';
      });
    });
    F.partners.forEach(function (pn, i) {
      var A = lp[pn.name]; g += '<rect x="' + Lm + '" y="' + A.y + '" width="' + nw + '" height="' + A.h + '" fill="' + (i === 0 ? col() : 'var(--td-muted)') + '"/>';
      if (A.h > 9 || i === 0) lab += '<text x="' + (Lm - 8) + '" y="' + (A.y + A.h / 2 + 4) + '" text-anchor="end" style="fill:var(--td-ink)">' + esc(narrow && pn.name.length > 12 ? pn.name.slice(0, 11) + '…' : pn.name) + (!narrow && pn.value != null ? ' · ' + short(pn.value) : '') + '</text>';
    });
    F.ports.forEach(function (pt, i) {
      var B = rp[pt.name]; g += '<rect x="' + x1 + '" y="' + B.y + '" width="' + nw + '" height="' + B.h + '" fill="' + (i === 0 ? 'var(--td-ink)' : 'var(--td-muted)') + '"/>';
      if (B.h > 9 || i === 0) lab += '<text x="' + (x1 + nw + 8) + '" y="' + (B.y + B.h / 2 + 4) + '" style="fill:var(--td-ink)">' + esc(narrow && pt.name.length > 12 ? pt.name.slice(0, 11) + '…' : pt.name) + (!narrow ? ' · ' + (pt.value != null ? short(pt.value) : 'XXXX') : '') + '</text>';
    });
    s.innerHTML = g + lab;
    $('tdFlowLede').textContent = 'Value of ' + S.flow.toLowerCase() + ' shipments from the largest partner countries to ' + REPORTER + '\'s ports, across all HS lines (' + fmt(F.shipments, 0) + ' records). The largest partner\'s lanes and the busiest port are open; the rest unlock on request.';
  };

  // ---------- price vs volume ----------
  draws.tdBub = function () {
    var G = P.growth[S.flow] || {}, codes = Object.keys(G).filter(function (c) { return G[c].value != null && G[c].volume != null; }), card = $('tdBubCard');
    if (!codes.length) { card.style.display = 'none'; return; }
    card.style.display = '';
    var s = $('tdBubSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var ext = Math.max(4, Math.max.apply(null, codes.map(function (c) { return Math.max(Math.abs(G[c].value), Math.abs(G[c].volume)); }))) * 1.3;
    var L = 52, R = 20, T = 18, B = 40, iw = W - L - R, ih = H - T - B;
    var x = function (v) { return L + iw * (v + ext) / (2 * ext); }, y = function (v) { return T + ih * (1 - (v + ext) / (2 * ext)); };
    var mv = Math.max.apply(null, codes.map(function (c) { return G[c].size; }).concat([1])), rr = function (v) { return 8 + Math.sqrt(v / mv) * (W < 520 ? 24 : 38); };
    var g = '';
    [-1, -.5, 0, .5, 1].forEach(function (f) { var v = Math.round(ext * f); g += '<line x1="' + x(v) + '" x2="' + x(v) + '" y1="' + T + '" y2="' + (T + ih) + '" stroke="var(--td-line)"/><text x="' + x(v) + '" y="' + (H - 22) + '" text-anchor="middle">' + (v > 0 ? '+' : '') + v + '%</text><line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (L - 6) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + (v > 0 ? '+' : '') + v + '%</text>'; });
    g += '<line x1="' + x(0) + '" x2="' + x(0) + '" y1="' + T + '" y2="' + (T + ih) + '" stroke="var(--td-muted)"/><line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(0) + '" y2="' + y(0) + '" stroke="var(--td-muted)"/>';
    g += '<line x1="' + x(-ext) + '" y1="' + y(-ext) + '" x2="' + x(ext) + '" y2="' + y(ext) + '" stroke="var(--td-muted)" stroke-dasharray="4 4"/>';
    if (W >= 620) g += '<text x="' + x(-ext * .45) + '" y="' + (y(-ext * .45) - 10) + '" text-anchor="end">Price-led growth above this line</text>';
    var gw = P.growth_window;
    g += '<text x="' + (W / 2) + '" y="' + (H - 4) + '" text-anchor="middle">Volume change, ' + (gw ? mlong(gw[0]) + ' – ' + mlong(gw[1]) : 'latest months') + ' against a year earlier</text>';
    codes.sort(function (a, b) { return G[b].size - G[a].size; }).forEach(function (c) {
      var o = G[c], l = BY[c], cx = x(o.volume), cy = y(o.value), r = rr(o.size), right = cx > W * .62;
      g += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="' + col() + '" fill-opacity=".75" stroke="var(--td-card)" stroke-width="1.5"><title>' + esc(l.product) + ': value ' + o.value + '%, volume ' + o.volume + '%</title></circle>';
      g += '<text x="' + (right ? cx - r - 6 : cx + r + 6) + '" y="' + (cy + 4) + '" text-anchor="' + (right ? 'end' : 'start') + '" style="fill:var(--td-ink);font-weight:600">' + esc(l.product.length > 20 ? l.product.slice(0, 19) + '…' : l.product) + ' ' + (o.value >= 0 ? '+' : '') + o.value + '%</text>';
    });
    s.innerHTML = g;
    var locked = LINES.length - codes.length;
    $('tdBubLede').textContent = 'Each bubble is an HS line, sized by ' + S.flow.toLowerCase() + ' value. Across: change in volume; up: change in value. A bubble above the dashed line grew on price rather than volume.' + (locked > 0 ? ' Free sample lines are shown; ' + locked + ' more line' + (locked > 1 ? 's unlock' : ' unlocks') + ' on request.' : '');
  };

  // ---------- shipments ----------
  var shipReq = 0;
  function ships() {
    var id = ++shipReq, l = BY[S.hs];
    $('tdShip').innerHTML = '<tr><td colspan="10">Loading…</td></tr>';
    var url = P.endpoints.shipments + '?hs=' + encodeURIComponent(S.hs) + '&flow=' + S.flow + '&page=' + S.page;
    fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (id !== shipReq) return;
      var c = function (v, o) { return o ? '<span class="td-num">' + v + '</span>' : M; };
      $('tdShip').innerHTML = d.rows.length ? d.rows.map(function (r) {
        var o = r.open;
        return '<tr class="' + (o ? 'open' : '') + '"><td class="td-num">' + esc(r.date) + '</td><td>' + esc(r.record || '—') + '</td><td>' + esc(r.partner || '—') + '</td><td>' + (o ? esc(r.port || '—') : M) + '</td><td>' + c(esc(r.buyer || '—'), o) + '</td><td>' + c(esc(r.supplier || '—'), o) + '</td>' +
          '<td class="r">' + c(fmt(r.quantity, 2) + ' ' + esc(r.unit || ''), o) + '</td><td class="r">' + c('$' + fmt(r.unit_value, 2), o) + '</td><td class="r">' + c('$' + fmt(r.value, 0), o) + '</td><td>' + (o ? esc(r.mode || '—') : M) + '</td></tr>';
      }).join('') : '<tr><td colspan="10">No shipment records for this HS line and flow. Request a custom pack to get them.</td></tr>';
      S.page = d.page;
      $('tdPage').textContent = d.total ? 'Page ' + d.page + ' of ' + d.pages : '';
      $('tdPrev').disabled = d.page <= 1; $('tdNext').disabled = d.page >= d.pages;
      $('tdShipLede').textContent = fmt(d.total, 0) + ' ' + S.flow.toLowerCase() + ' records for HS ' + l.code + '. ' + (d.open_line ? 'This line is a free sample: every record is open.' : 'Every ' + ordinal(P.step) + ' record is open in full.');
    }).catch(function () { if (id === shipReq) $('tdShip').innerHTML = '<tr><td colspan="10">Shipment records could not be loaded. Please refresh the page.</td></tr>'; });
  }
  function ordinal(n) { return n === 1 ? '' : n === 2 ? 'second' : n === 3 ? 'third' : n === 4 ? 'fourth' : n === 5 ? 'fifth' : n + 'th'; }

  // ---------- render ----------
  function redraw() { Object.keys(draws).forEach(function (k) { draws[k](); }); }
  function all() {
    document.querySelectorAll('.td-seg button').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.flow === S.flow ? 'true' : 'false'); });
    side(); kpis(); heatHead(); balance(); partners(); redraw(); ships();
  }
  function pick(hs) {
    if (!BY[hs] || hs === S.hs) return;
    S.hs = hs; S.page = 1;
    try { history.replaceState(null, '', '#hs-' + hs); } catch (x) { /* ignore */ }
    all();
  }

  if ('ResizeObserver' in window) {
    var ro = new ResizeObserver(function (es) { es.forEach(function (e) { var f = draws[e.target.id]; if (f) f(); }); });
    Object.keys(draws).forEach(function (k) { ro.observe($(k)); });
  } else {
    window.addEventListener('resize', redraw);
  }
  $('tdList').addEventListener('click', function (e) { var b = e.target.closest('[data-hs]'); if (b) pick(b.dataset.hs); });
  ['tdMix', 'tdHeat'].forEach(function (id) { $(id).addEventListener('click', function (e) { var g = e.target.closest('[data-hs]'); if (g) pick(g.getAttribute('data-hs')); }); });
  $('tdSearch').addEventListener('input', function () { S.q = this.value.trim(); side(); });
  document.querySelectorAll('.td-seg button').forEach(function (b) { b.addEventListener('click', function () { if (S.flow !== b.dataset.flow) { S.flow = b.dataset.flow; S.page = 1; all(); } }); });
  $('tdPrev').addEventListener('click', function () { if (S.page > 1) { S.page--; ships(); } });
  $('tdNext').addEventListener('click', function () { S.page++; ships(); });

  // ---------- request form ----------
  var CAPTCHA_KEY = P.recaptcha_site_key || '', captchaId;
  function loadCaptcha() {
    if (!CAPTCHA_KEY) return;
    var render = function () { if (window.grecaptcha && window.grecaptcha.render && $('tdCaptcha')) { try { captchaId = window.grecaptcha.render('tdCaptcha', { sitekey: CAPTCHA_KEY }); } catch (x) { /* already rendered */ } } else setTimeout(render, 300); };
    if (!document.getElementById('recaptcha-script')) { var sc = document.createElement('script'); sc.id = 'recaptcha-script'; sc.src = 'https://www.google.com/recaptcha/api.js'; sc.async = true; sc.defer = true; document.head.appendChild(sc); }
    render();
  }
  function openForm() {
    var l = BY[S.hs];
    $('tdModal').innerHTML = '<div class="td-overlay" id="tdOv"><div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="tdMT">' +
      '<div class="td-mhead"><h3 id="tdMT">Request full trade data</h3><p>Tell us what you need. A trade data specialist will contact you with pricing and a sample Excel export.</p><button type="button" class="x" aria-label="Close" data-close>&times;</button></div>' +
      '<form class="td-form" id="tdForm" novalidate>' +
      '<label class="td-f">Full name *<input name="full_name" required maxlength="255" autocomplete="name"></label>' +
      '<label class="td-f">Work email *<input name="work_email" type="email" required maxlength="255" autocomplete="email"></label>' +
      '<label class="td-f">Company *<input name="company" required maxlength="255" autocomplete="organization"></label>' +
      '<label class="td-f">Phone *<input name="phone" type="tel" required maxlength="40" autocomplete="tel"></label>' +
      '<label class="td-f">Country *<input name="country" required maxlength="100" autocomplete="country-name"></label>' +
      '<div class="td-f">Usage *<div class="td-radio"><label><input type="radio" name="usage" value="Business" checked> Business</label><label><input type="radio" name="usage" value="Personal"> Personal</label></div></div>' +
      '<label class="td-f w">Select subject *<select name="subject">' + P.subjects.map(function (s) { return '<option>' + esc(s) + '</option>'; }).join('') + '</select></label>' +
      '<label class="td-f w">HS codes of interest<input name="hs_interest" maxlength="255" value="' + esc(l.code + ' (' + l.product + '), ' + S.flow.toLowerCase() + 's') + '"></label>' +
      '<label class="td-f w">Specific data requirement *<textarea name="requirement" required maxlength="3000" placeholder="Countries, period, buyer or supplier detail, delivery format"></textarea></label>' +
      '<input class="td-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">' +
      (CAPTCHA_KEY ? '<div class="td-f w"><div id="tdCaptcha"></div></div>' : '') +
      '<label class="td-chk"><input type="checkbox" name="consent" value="1"> I agree that Epignosis Insights may contact me about this request.</label>' +
      '<p class="td-err" id="tdErr" role="alert"></p>' +
      '<div class="td-acts"><button type="button" class="td-btn ghost" data-close>Cancel</button><button type="submit" class="td-btn" id="tdGo">Request access</button></div>' +
      '</form></div></div>';
    loadCaptcha();
    setTimeout(function () { var f = document.querySelector('#tdForm input[name=full_name]'); if (f) f.focus(); }, 30);
    $('tdForm').addEventListener('submit', send);
  }
  function closeForm() { $('tdModal').innerHTML = ''; }
  function send(e) {
    e.preventDefault();
    var f = e.target, err = $('tdErr'), v = function (n) { return (f.elements[n].value || '').trim(); };
    if (!v('full_name') || !v('company') || !v('phone') || !v('country') || !v('requirement')) { err.textContent = 'Please fill in every field marked *.'; return; }
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v('work_email'))) { err.textContent = 'Please enter a valid work email.'; return; }
    if (!f.elements.consent.checked) { err.textContent = 'Please tick the box so our team can contact you.'; return; }
    var body = { full_name: v('full_name'), work_email: v('work_email'), company: v('company'), phone: v('phone'), country: v('country'),
      usage: f.querySelector('input[name=usage]:checked').value, subject: v('subject'), hs_interest: v('hs_interest'), requirement: v('requirement'),
      consent: 1, website: v('website'), dataset_id: P.dataset.id, viewed_hs: S.hs, viewed_flow: S.flow };
    if (CAPTCHA_KEY) { try { body['g-recaptcha-response'] = window.grecaptcha ? window.grecaptcha.getResponse(captchaId) : ''; } catch (x) { body['g-recaptcha-response'] = ''; } }
    err.textContent = ''; var go = $('tdGo'); go.disabled = true; go.textContent = 'Sending…';
    var tok = document.querySelector('meta[name="csrf-token"]');
    fetch(P.endpoints.request, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': tok ? tok.content : '', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) {
          var first = res.j && res.j.errors ? Object.values(res.j.errors)[0][0] : (res.j && res.j.message) || 'Something went wrong. Please try again.';
          err.textContent = first; go.disabled = false; go.textContent = 'Request access';
          try { if (window.grecaptcha && captchaId !== undefined) window.grecaptcha.reset(captchaId); } catch (x) { /* ignore */ }
          return;
        }
        document.querySelector('.td-modal').innerHTML = '<div class="td-done"><h3>Request Submitted Successfully!</h3><p>' + esc(res.j.message || 'Thank you. Our team will contact you within one business day.') + '</p><p style="margin-top:16px"><button type="button" class="td-btn" data-close>Back to the data</button></p></div>';
      })
      .catch(function () { err.textContent = 'Your request could not be sent. Please check your connection and try again.'; go.disabled = false; go.textContent = 'Request access'; });
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-open]')) { e.preventDefault(); openForm(); }
    else if (e.target.closest('[data-close]') || e.target.id === 'tdOv') closeForm();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && $('tdOv')) closeForm(); });

  all();
})();
