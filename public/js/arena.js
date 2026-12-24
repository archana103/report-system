/* Epignosis Arena: charts for the hub (/arena) and market pages (/arena/{slug}).
   Data comes from the page (#arData on a market page, #arMapData on the hub). Locked companies
   arrive without names or shares, so nothing locked can be read from this script or the page. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var f1 = function (v) { return (Math.round(v * 10) / 10).toFixed(1); };
  var sgn = function (v) { return (v > 0 ? '+' : v < 0 ? '−' : '') + f1(Math.abs(v)); };
  var band = function (s) { return s >= 70 ? ['Intense', '#dc2626'] : s >= 55 ? ['High', '#f97316'] : s >= 40 ? ['Elevated', '#f59e0b'] : ['Moderate', '#16a34a']; };
  var cut = function (s, n) { s = String(s || ''); return s.length > n ? s.slice(0, n - 1) + '…' : s; };
  var LOCK = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
  var HATCH = '<defs><pattern id="arHatch" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="var(--td-pan)"/><line x1="0" y1="0" x2="0" y2="8" stroke="var(--td-lock)" stroke-width="4"/></pattern></defs>';
  var draws = {};

  // ---------- cross-market map (hub and market pages) ----------
  function mapChart(points, base, current) {
    return function () {
      var s = $('arMapSvg'); if (!s) return;
      var W = s.clientWidth, H = s.clientHeight; if (!W) return;
      var pts = points.filter(function (p) { return p.hhi != null && p.turnover != null; });
      var nar = W < 560, L = 48, R = 16, T = 16, B = 40, iw = W - L - R, ih = H - T - B;
      var xm = Math.max.apply(null, [2600].concat(pts.map(function (p) { return p.hhi; }))) * 1.08;
      var ym = Math.max.apply(null, [6].concat(pts.map(function (p) { return p.turnover; }))) * 1.15;
      var x = function (v) { return L + iw * v / xm; }, y = function (v) { return T + ih * (1 - v / ym); };
      var mxs = Math.max.apply(null, [1].concat(pts.map(function (p) { return p.size || 0; })));
      var rr = function (v) { return 10 + Math.sqrt((v || 0) / mxs) * (nar ? 24 : 38); };
      var xc = x(1500), yc = y(ym / 2);
      var g = '<rect x="' + xc + '" y="' + T + '" width="' + (L + iw - xc) + '" height="' + (yc - T) + '" fill="var(--td-pan)" opacity=".7"/><rect x="' + L + '" y="' + yc + '" width="' + (xc - L) + '" height="' + (T + ih - yc) + '" fill="var(--td-pan)" opacity=".7"/>';
      [0, 1000, 2000, 3000, 4000, 5000].filter(function (v) { return v < xm; }).forEach(function (v) { g += '<line x1="' + x(v) + '" x2="' + x(v) + '" y1="' + T + '" y2="' + (T + ih) + '" stroke="var(--td-line)"/><text x="' + x(v) + '" y="' + (T + ih + 16) + '" text-anchor="middle">' + v.toLocaleString() + '</text>'; });
      var st = ym > 14 ? 4 : 2;
      for (var v = 0; v <= ym; v += st) g += '<line x1="' + L + '" x2="' + (L + iw) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (L - 6) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v + '</text>';
      g += '<line x1="' + xc + '" x2="' + xc + '" y1="' + T + '" y2="' + (T + ih) + '" stroke="var(--td-muted)" stroke-dasharray="4 4"/><line x1="' + L + '" x2="' + (L + iw) + '" y1="' + yc + '" y2="' + yc + '" stroke="var(--td-muted)" stroke-dasharray="4 4"/>';
      var q = function (tx, ty, a, t) { return '<text x="' + tx + '" y="' + ty + '" text-anchor="' + a + '" style="fill:var(--td-ink);font-weight:600">' + t + '</text>'; };
      g += q(L + 8, T + 16, 'start', 'Battleground') + q(L + iw - 8, T + 16, 'end', 'Shake-up') + q(L + 8, T + ih - 8, 'start', 'Open field') + q(L + iw - 8, T + ih - 8, 'end', 'Fortress');
      if (!nar) g += '<text x="' + (L + 8) + '" y="' + (T + 32) + '" style="font-size:11px">many players, share moving fast</text><text x="' + (L + iw - 8) + '" y="' + (T + 32) + '" text-anchor="end" style="font-size:11px">leaders strong but under attack</text><text x="' + (L + 8) + '" y="' + (T + ih - 24) + '" style="font-size:11px">fragmented and stable</text><text x="' + (L + iw - 8) + '" y="' + (T + ih - 24) + '" text-anchor="end" style="font-size:11px">a few leaders, little change</text>';
      g += '<text x="' + (L + iw / 2) + '" y="' + (H - 4) + '" text-anchor="middle">Concentration (HHI, latest year) →</text><text transform="translate(12 ' + (T + ih / 2) + ') rotate(-90)" text-anchor="middle">Share changing hands (pts) →</text>';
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
      pts.forEach(function (p) { var r = rr(p.size); boxes.push([x(p.hhi) - r, y(p.turnover) - r, x(p.hhi) + r, y(p.turnover) + r]); });
      pts.slice().sort(function (a, b) { return (b.size || 0) - (a.size || 0); }).forEach(function (p) {
        var bc = band(p.score)[1], sel = p.slug === current, cx = x(p.hhi), cy = y(p.turnover), r = rr(p.size), nm = cut(p.name, 26), lp = place(cx, cy, r, nm);
        g += '<a href="' + esc(base + '/' + p.slug) + '"><g style="cursor:pointer"><circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="' + bc + '" fill-opacity=".78" stroke="' + (sel ? 'var(--td-ink)' : 'var(--td-card)') + '" stroke-width="' + (sel ? 3 : 1.5) + '"><title>' + esc(p.name) + ': intensity ' + Math.round(p.score) + ', HHI ' + Math.round(p.hhi).toLocaleString() + ', ' + f1(p.turnover) + ' pts changed hands</title></circle>' +
          '<text x="' + lp[0] + '" y="' + lp[1] + '" text-anchor="middle" style="fill:var(--td-ink);font-weight:' + (sel ? 700 : 500) + '">' + esc(nm) + '</text>' +
          '<text x="' + cx + '" y="' + (cy + 5) + '" text-anchor="middle" style="fill:#fff;stroke:none;font:700 13px Poppins,sans-serif">' + Math.round(p.score) + '</text></g></a>';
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
  var Y = D.years, N = Y.length, last = N - 1, A = D.analysis, M = D.market, Wt = D.weights, SC = D.scales;
  var S = { a: 0, b: last };
  var OPEN = D.companies.filter(function (c) { return !c.locked; });
  var LOCKED = D.companies.filter(function (c) { return c.locked; });
  var PAL = ['#0783df', '#111827', '#0ea5a4', '#f59e0b', '#64748b', '#ef7d57', '#6d8cf2', '#a3a3a3'];
  var COL = {}; OPEN.forEach(function (c, i) { COL[c.company] = PAL[i % PAL.length]; });
  var GROUPS = ['Top 3', 'Other global players', 'Regional players', 'Local players', 'Long tail (Others)'];
  var GCOL = { 'Top 3': '#111827', 'Other global players': '#0783df', 'Regional players': '#0ea5a4', 'Local players': '#f59e0b', 'Long tail (Others)': '#94a3b8' };
  var COMPS = [['dominance', 'Leader dominance', 'How much the top players hold (HHI)'], ['volatility', 'Share volatility', 'Share points changing hands per year'], ['churn', 'Entries and exits', 'New players and exits against players active'], ['price', 'Price pressure', 'Falling prices raise the score'], ['imports', 'Import competition', 'Imports as a share of the market']];
  var CCOL = { dominance: '#111827', volatility: '#0783df', churn: '#0ea5a4', price: '#f59e0b', imports: '#ef7d57' };
  var scored = A.filter(function (d) { return d.score != null; });
  var NOW = A[last], PREV = N > 1 ? A[last - 1] : null;
  var sizeTxt = function (v) { return v == null ? '' : Number(v).toLocaleString() + ' ' + M.unit; };

  function groupRes(a, b) {
    var res = D.groups[a] || {};
    return GROUPS.filter(function (g) { return res[g] && res[g].members; }).map(function (g) {
      var r = res[g]; return { k: g, start: r.shares[a], end: r.shares[b], d: r.shares[b] - r.shares[a], members: r.members, open: r.open || [] };
    });
  }

  // ---------- headline, KPIs, year pickers ----------
  function head() {
    var rows = groupRes(S.a, S.b), top = rows.filter(function (r) { return r.k === 'Top 3'; })[0];
    var gain = rows.filter(function (r) { return r.k !== 'Top 3'; }).sort(function (p, q) { return q.d - p.d; })[0];
    if (top && gain) {
      $('arHeadline').textContent = M.short + ': ' + (top.d < 0
        ? gain.k.replace(' (Others)', '') + ' took ' + f1(Math.max(0, gain.d)) + ' points as the top 3 lost ' + f1(-top.d) + ' since ' + Y[S.a]
        : 'the top 3 gained ' + f1(top.d) + ' points of share since ' + Y[S.a]);
    }
    if (NOW.score != null) {
      var bl = band(NOW.score)[0];
      $('arHeadLede').textContent = 'Competitive intensity is ' + Math.round(NOW.score) + ' out of 100 (' + bl.toLowerCase() + ') in ' + Y[last] +
        (PREV && PREV.score != null ? ', ' + (NOW.score >= PREV.score ? 'up' : 'down') + ' ' + f1(Math.abs(NOW.score - PREV.score)) + ' on ' + Y[last - 1] : '') + '.' +
        (NOW.size != null ? ' Market size ' + Y[last] + ': ' + sizeTxt(NOW.size) + '.' : '');
    }
    var a = A[S.a], b = A[S.b];
    var k = function (l, v, c, good) { return '<div class="ar-kpi"><small>' + l + '</small><strong class="td-num">' + v + '</strong>' + (c == null ? '' : '<em class="' + ((c >= 0) === good ? 'td-up' : 'td-down') + '">' + (c >= 0 ? '▲' : '▼') + ' ' + f1(Math.abs(c)) + '</em>') + '</div>'; };
    $('arKpis').innerHTML =
      k('Top 3 share, ' + Y[S.b], f1(b.cr3) + '%', b.cr3 - a.cr3, true) +
      k('HHI, ' + Y[S.b], Math.round(b.hhi).toLocaleString(), null) +
      k('Share changing hands, ' + Y[S.b], b.turnover == null ? '—' : f1(b.turnover) + ' pts', null) +
      k('Active named players', b.players, b.players - a.players, true) +
      k('Price change, ' + Y[S.b], b.price == null ? 'n/a' : sgn(b.price) + '%', null) +
      k('Import share, ' + Y[S.b], b.imports == null ? 'n/a' : f1(b.imports) + '%', b.imports == null || a.imports == null ? null : b.imports - a.imports, false);
  }
  function ranges() {
    $('arFrom').innerHTML = Y.map(function (y, i) { return '<option value="' + i + '"' + (i === S.a ? ' selected' : '') + (i >= S.b ? ' disabled' : '') + '>' + y + '</option>'; }).join('');
    $('arTo').innerHTML = Y.map(function (y, i) { return '<option value="' + i + '"' + (i === S.b ? ' selected' : '') + (i <= S.a ? ' disabled' : '') + '>' + y + '</option>'; }).join('');
  }

  // ---------- gauge ----------
  draws.arGauge = function () {
    var s = $('arGaugeSvg'), W = s.clientWidth, H = s.clientHeight; if (!W || NOW.score == null) return;
    var sc = NOW.score, b = band(sc), cx = W / 2, cy = H - 92, r = Math.min(W / 2 - 30, H - 120), th = 18;
    var pt = function (v, rr) { var a = Math.PI * (1 - v / 100); return [cx + rr * Math.cos(a), cy - rr * Math.sin(a)]; };
    var arc = function (v0, v1, col) { var p0 = pt(v0, r), p1 = pt(v1, r); return '<path d="M' + p0[0] + ',' + p0[1] + 'A' + r + ',' + r + ' 0 0 1 ' + p1[0] + ',' + p1[1] + '" stroke="' + col + '" stroke-width="' + th + '" fill="none"/>'; };
    var g = arc(0, 39.6, '#16a34a') + arc(40.4, 54.6, '#f59e0b') + arc(55.4, 69.6, '#f97316') + arc(70.4, 100, '#dc2626');
    var n = pt(sc, r - th - 14);
    g += '<line x1="' + cx + '" y1="' + cy + '" x2="' + n[0] + '" y2="' + n[1] + '" stroke="var(--td-ink)" stroke-width="4" stroke-linecap="round"/><circle cx="' + cx + '" cy="' + cy + '" r="8" fill="var(--td-ink)"/>';
    [0, 40, 55, 70, 100].forEach(function (v) { var p = pt(v, r + th / 2 + 10); g += '<text x="' + p[0] + '" y="' + (p[1] + 4) + '" text-anchor="middle" style="font-size:11px">' + v + '</text>'; });
    g += '<text x="' + cx + '" y="' + (cy + 44) + '" text-anchor="middle" style="font:800 38px Poppins,sans-serif;fill:var(--td-ink);stroke-width:0">' + Math.round(sc) + '<tspan style="font:500 14px Inter,sans-serif;fill:var(--td-muted)"> / 100</tspan></text>';
    g += '<text x="' + cx + '" y="' + (cy + 64) + '" text-anchor="middle" style="font:600 13px Inter,sans-serif;fill:' + b[1] + ';stroke-width:0">' + b[0] + ' intensity</text>';
    if (scored.length > 1) {
      var sw = Math.min(120, W * .4), sx = cx - sw / 2, sy = cy + 82;
      var lo = Math.min.apply(null, scored.map(function (d) { return d.score; })), hi = Math.max.apply(null, scored.map(function (d) { return d.score; }));
      g += '<polyline points="' + scored.map(function (d, i) { return (sx + sw * i / (scored.length - 1)) + ',' + (sy - ((d.score - lo) / ((hi - lo) || 1)) * 14); }).join(' ') + '" fill="none" stroke="var(--td-blue)" stroke-width="2"/>';
      g += '<text x="' + (sx - 6) + '" y="' + (sy - 2) + '" text-anchor="end" style="font-size:11px">' + scored[0].year + '</text><text x="' + (sx + sw + 6) + '" y="' + (sy - 2) + '" style="font-size:11px">' + scored[scored.length - 1].year + '</text>';
    }
    s.innerHTML = g;
  };

  // ---------- who gained and who lost ----------
  draws.arDb = function () {
    var s = $('arDbSvg'), box = $('arDb'), W = s.clientWidth; if (!W) return;
    var rows = OPEN.map(function (c) { return { c: c, a: c.shares[S.a], b: c.shares[S.b] }; }).sort(function (p, q) { return (q.b - q.a) - (p.b - p.a); });
    var nLock = LOCKED.length, lockRows = Math.min(nLock, 4);
    var rh = 34, T = 24, H = T + (rows.length + lockRows) * rh + (nLock > lockRows ? 22 : 0) + 10; box.style.minHeight = H + 'px';
    var nar = W < 520, L = nar ? 120 : 180, R = 64;
    var mx = Math.ceil(Math.max.apply(null, [5].concat(rows.map(function (r) { return Math.max(r.a, r.b); }))) / 5) * 5, x = function (v) { return L + (W - L - R) * v / mx; };
    var g = HATCH;
    for (var v = 0; v <= mx; v += mx > 20 ? 10 : 5) g += '<line x1="' + x(v) + '" x2="' + x(v) + '" y1="' + (T - 6) + '" y2="' + (H - 6) + '" stroke="var(--td-line)"/><text x="' + x(v) + '" y="' + (T - 10) + '" text-anchor="middle">' + v + '%</text>';
    rows.forEach(function (r, i) {
      var y = T + i * rh + rh / 2, d = r.b - r.a, col = d >= 0 ? 'var(--td-up)' : 'var(--td-down)';
      g += '<text x="' + (L - 10) + '" y="' + (y + 4) + '" text-anchor="end" style="fill:var(--td-ink)">' + esc(cut(r.c.company, nar ? 16 : 26)) + '</text>';
      g += '<line x1="' + x(r.a) + '" x2="' + x(r.b) + '" y1="' + y + '" y2="' + y + '" stroke="' + col + '" stroke-width="5" stroke-linecap="round" opacity=".55"/>';
      g += '<circle cx="' + x(r.a) + '" cy="' + y + '" r="6" fill="var(--td-card)" stroke="var(--td-muted)" stroke-width="2"><title>' + Y[S.a] + ': ' + f1(r.a) + '%</title></circle>';
      g += '<circle cx="' + x(r.b) + '" cy="' + y + '" r="7" fill="' + col + '"><title>' + Y[S.b] + ': ' + f1(r.b) + '%</title></circle>';
      g += '<text x="' + (W - 4) + '" y="' + (y + 4) + '" text-anchor="end" style="fill:' + col + ';font-weight:700">' + sgn(d) + '</text>';
    });
    for (var j = 0; j < lockRows; j++) {
      var y2 = T + (rows.length + j) * rh + rh / 2;
      g += '<a href="#" data-open><g style="cursor:pointer"><text x="' + (L - 10) + '" y="' + (y2 + 4) + '" text-anchor="end">Locked company #' + LOCKED[j].rank_now + '</text>' +
        '<rect x="' + x(0) + '" y="' + (y2 - 6) + '" width="' + (W - L - R) + '" height="12" rx="6" fill="url(#arHatch)" opacity=".7"/>' +
        '<text x="' + (W - 4) + '" y="' + (y2 + 4) + '" text-anchor="end" style="letter-spacing:.1em">XX.X</text></g></a>';
    }
    if (nLock > lockRows) g += '<text x="' + L + '" y="' + (H - 12) + '" style="font-size:11.5px">+ ' + (nLock - lockRows) + ' more locked ' + (nLock - lockRows === 1 ? 'company' : 'companies') + '</text>';
    s.setAttribute('height', H); s.innerHTML = g;
    $('arDbLede').textContent = 'Share in ' + Y[S.a] + ' (hollow dot) and ' + Y[S.b] + ' (solid dot), sorted from biggest gain to biggest loss. Figures are percentage points.' + (nLock ? ' ' + nLock + ' of ' + D.named_count + ' companies are locked.' : '');
  };

  // ---------- where the share went ----------
  draws.arWf = function () {
    var s = $('arWfSvg'), box = $('arWf'), W = s.clientWidth; if (!W) return;
    var rows = groupRes(S.a, S.b);
    var rh = 56, T = 10, H = T + rows.length * rh + 30; box.style.minHeight = H + 'px';
    var nar = W < 520, L = nar ? 132 : 170, R = nar ? 14 : 80;
    var mx = Math.max.apply(null, [1].concat(rows.map(function (r) { return Math.abs(r.d); }))) * 1.1, cx = L + (W - L - R) / 2, x = function (v) { return cx + (W - L - R) / 2 * v / mx; };
    var g = '<line x1="' + cx + '" x2="' + cx + '" y1="' + T + '" y2="' + (H - 24) + '" stroke="var(--td-muted)"/><text x="' + x(-mx * .95) + '" y="' + (H - 6) + '" style="font-size:11px">◀ lost' + (nar ? '' : ' share') + '</text><text x="' + x(mx * .95) + '" y="' + (H - 6) + '" text-anchor="end" style="font-size:11px">gained' + (nar ? '' : ' share') + ' ▶</text>';
    rows.forEach(function (r, i) {
      var y = T + i * rh, col = r.d >= 0 ? 'var(--td-up)' : 'var(--td-down)', x0 = Math.min(x(0), x(r.d)), w = Math.abs(x(r.d) - x(0));
      var who = r.k === 'Long tail (Others)' ? 'Smaller players grouped as Others' : (r.open.length ? r.open.join(', ') : '') + (r.members - r.open.length > 0 ? (r.open.length ? ' + ' : '') + (r.members - r.open.length) + ' locked' : '');
      g += '<rect x="' + (L - 16) + '" y="' + (y + 10) + '" width="6" height="20" rx="2" fill="' + GCOL[r.k] + '"/>';
      g += '<text x="' + (L - 20) + '" y="' + (y + 24) + '" text-anchor="end" style="fill:var(--td-ink);font-weight:600">' + esc(nar ? r.k.replace(' players', '').replace(' (Others)', '') : r.k) + '</text>';
      g += '<rect x="' + x0 + '" y="' + (y + 8) + '" width="' + Math.max(2, w) + '" height="24" rx="4" fill="' + col + '" opacity=".85"><title>' + esc(who) + '</title></rect>';
      var lab = sgn(r.d) + ' pts', room = r.d >= 0 ? true : x(r.d) - 6 - lab.length * 7 > L + 4;
      if (!nar) g += room ? '<text x="' + (r.d >= 0 ? x(r.d) + 6 : x(r.d) - 6) + '" y="' + (y + 25) + '" text-anchor="' + (r.d >= 0 ? 'start' : 'end') + '" style="fill:' + col + ';font-weight:700">' + lab + '</text>'
        : '<text x="' + (x0 + 6) + '" y="' + (y + 25) + '" style="fill:#fff;stroke:none;font-weight:700">' + lab + '</text>';
      g += '<text x="' + (L - 20) + '" y="' + (y + 42) + '" text-anchor="end" style="font-size:11px">' + f1(r.start) + '% → ' + f1(r.end) + '%' + (nar ? '<tspan style="fill:' + col + ';font-weight:700"> ' + sgn(r.d) + '</tspan>' : '') + '</text>';
    });
    s.setAttribute('height', H); s.innerHTML = g;
    var top = rows.filter(function (r) { return r.k === 'Top 3'; })[0];
    var names = top ? (top.open.length ? top.open.join(', ') + (top.members > top.open.length ? ' and ' + (top.members - top.open.length) + ' locked' : '') : top.members + ' locked companies') : '';
    $('arWfLede').textContent = 'Share points gained or lost by each player group between ' + Y[S.a] + ' and ' + Y[S.b] + '. Top 3 means the three largest in ' + Y[S.a] + (names ? ': ' + names : '') + '.';
  };

  // ---------- share of the market over time ----------
  draws.arAr = function () {
    var s = $('arArSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var layers = OPEN.map(function (c) { return { name: c.company, shares: c.shares, fill: COL[c.company], op: .88 }; });
    if (LOCKED.length) layers.push({ name: LOCKED.length + ' locked ' + (LOCKED.length === 1 ? 'company' : 'companies'), shares: D.locked.shares, fill: 'url(#arHatch)', op: 1, locked: true });
    if (D.others) layers.push({ name: D.others.company, shares: D.others.shares, fill: 'var(--ar-others)', op: 1 });
    var L = 36, R = W < 520 ? 10 : 140, T = 8, B = 26, iw = W - L - R, ih = H - T - B;
    var x = function (i) { return L + (N > 1 ? iw * i / (N - 1) : iw / 2); }, y = function (v) { return T + ih * (1 - Math.min(100, v) / 100); };
    var g = HATCH, acc = Y.map(function () { return 0; });
    [0, 25, 50, 75, 100].forEach(function (v) { g += '<line x1="' + L + '" x2="' + (L + iw) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (L - 6) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v + '%</text>'; });
    layers.forEach(function (c) {
      var lo = acc.slice(), hi = acc.map(function (a, i) { return a + (c.shares[i] || 0); }); acc = hi;
      var d = 'M' + Y.map(function (_, i) { return x(i) + ',' + y(hi[i]); }).join('L') + 'L' + Y.map(function (_, i) { var k = N - 1 - i; return x(k) + ',' + y(lo[k]); }).join('L') + 'Z';
      g += '<path d="' + d + '" fill="' + c.fill + '" opacity="' + c.op + '" stroke="var(--td-card)" stroke-width="1"' + (c.locked ? ' data-open style="cursor:pointer"' : '') + '><title>' + esc(c.name) + ': ' + c.shares.map(function (v, i) { return Y[i] + ' ' + f1(v || 0) + '%'; }).join(', ') + '</title></path>';
      var mid = (hi[last] + lo[last]) / 2;
      if (R > 40 && (c.shares[last] || 0) >= 3.5) g += '<text x="' + (L + iw + 6) + '" y="' + (y(mid) + 4) + '" style="fill:var(--td-ink);font-size:11.5px">' + esc(cut(c.name, 18)) + ' ' + f1(c.shares[last]) + '%</text>';
    });
    Y.forEach(function (yy, i) { g += '<text x="' + x(i) + '" y="' + (H - 6) + '" text-anchor="middle">' + yy + '</text>'; });
    s.innerHTML = g;
    $('arArLegend').innerHTML = R > 40 ? '' : layers.map(function (c) { return '<span><i style="background:' + (c.locked ? 'var(--td-lock)' : c.fill) + '"></i>' + esc(c.name) + '</span>'; }).join('');
  };

  // ---------- leaderboard over time ----------
  draws.arBp = function () {
    var s = $('arBpSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var n = Math.max(2, D.named_count), nar = W < 520, L = 28, R = nar ? 96 : 170, T = 14, B = 26, iw = W - L - R, ih = H - T - B;
    var x = function (i) { return L + (N > 1 ? iw * i / (N - 1) : iw / 2); }, y = function (r) { return T + ih * (r - 1) / Math.max(1, n - 1); };
    var g = '';
    for (var r = 1; r <= n; r++) g += '<text x="' + (L - 10) + '" y="' + (y(r) + 4) + '" text-anchor="end">' + r + '</text><line x1="' + L + '" x2="' + (L + iw) + '" y1="' + y(r) + '" y2="' + y(r) + '" stroke="var(--td-line)" stroke-dasharray="2 4"/>';
    OPEN.forEach(function (c) {
      var col = COL[c.company], pts = c.ranks.map(function (rk, i) { return rk ? [x(i), y(rk)] : null; });
      var segs = [], cur = [];
      pts.forEach(function (p) { if (p) cur.push(p); else if (cur.length) { segs.push(cur); cur = []; } }); if (cur.length) segs.push(cur);
      segs.forEach(function (sg) { g += '<polyline points="' + sg.map(function (p) { return p.join(','); }).join(' ') + '" fill="none" stroke="' + col + '" stroke-width="3.5" stroke-linejoin="round"/>'; });
      pts.forEach(function (p, i) { if (p) g += '<circle cx="' + p[0] + '" cy="' + p[1] + '" r="5.5" fill="' + col + '" stroke="var(--td-card)" stroke-width="2"><title>' + esc(c.company) + ', ' + Y[i] + ': rank ' + c.ranks[i] + ', ' + f1(c.shares[i]) + '%</title></circle>'; });
      var lp = pts[last]; if (lp) g += '<text x="' + (lp[0] + 10) + '" y="' + (lp[1] + 4) + '" style="fill:var(--td-ink);font-size:11.5px">' + esc(cut(c.company, nar ? 12 : 22)) + '</text>';
    });
    LOCKED.forEach(function (c) { var yy = y(c.rank_now); g += '<a href="#" data-open><text x="' + (x(last) + 10) + '" y="' + (yy + 4) + '" style="font-size:11.5px;cursor:pointer">Locked</text></a><circle cx="' + x(last) + '" cy="' + yy + '" r="5" fill="var(--td-lock)"/>'; });
    Y.forEach(function (yy, i) { g += '<text x="' + x(i) + '" y="' + (H - 6) + '" text-anchor="middle">' + yy + '</text>'; });
    s.innerHTML = g;
  };

  // ---------- signals ----------
  function comps() {
    var c = NOW.components; if (!c) { $('arComp').innerHTML = '<p class="ar-hint">The score needs at least two years of shares.</p>'; return; }
    var ws = 0; COMPS.forEach(function (k) { if (c[k[0]] != null && Wt[k[0]]) ws += Wt[k[0]]; });
    $('arCiTitle').textContent = 'What drives the score of ' + Math.round(NOW.score);
    $('arComp').innerHTML = COMPS.map(function (k) {
      var v = c[k[0]], na = v == null || !Wt[k[0]];
      return '<div class="ar-crow"><span>' + k[1] + '<small>' + k[2] + '</small></span><div class="tr"><i style="width:' + (na ? 0 : v) + '%;background:' + CCOL[k[0]] + '"></i></div><span class="v td-num">' + (na ? 'n/a' : Math.round(v)) + '</span><span class="w">' + (na ? 'not used' : '× ' + Math.round(Wt[k[0]] / ws * 100) + '% wt') + '</span></div>';
    }).join('') +
      '<p class="ar-hint" style="margin:6px 0 0">Raw values ' + Y[last] + ': HHI ' + Math.round(NOW.hhi).toLocaleString() + ' · ' + f1(NOW.turnover || 0) + ' share points changed hands · ' + NOW.events + ' entries/exits among ' + NOW.players + ' players · prices ' + (NOW.price == null ? 'not available' : sgn(NOW.price) + '%') + ' · imports ' + (NOW.imports == null ? 'not applicable' : f1(NOW.imports) + '% of the market') + '.</p>';
  }
  draws.arSt = function () {
    var s = $('arStSvg'), W = s.clientWidth, H = s.clientHeight; if (!W || !scored.length) return;
    var L = 34, R = 8, T = 22, B = 26, iw = W - L - R, ih = H - T - B, bw = Math.min(70, iw / scored.length * .56), y = function (v) { return T + ih * (1 - v / 100); };
    var g = '';
    [0, 25, 50, 75, 100].forEach(function (v) { g += '<line x1="' + L + '" x2="' + (L + iw) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (L - 6) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v + '</text>'; });
    scored.forEach(function (d, i) {
      var cx = L + iw * (i + .5) / scored.length, ws = 0;
      COMPS.forEach(function (k) { if (d.components[k[0]] != null && Wt[k[0]]) ws += Wt[k[0]]; });
      var acc = 0;
      COMPS.forEach(function (k) {
        var v = d.components[k[0]]; if (v == null || !Wt[k[0]]) return;
        var part = Wt[k[0]] * v / ws;
        g += '<rect x="' + (cx - bw / 2) + '" y="' + y(acc + part) + '" width="' + bw + '" height="' + Math.max(0, y(acc) - y(acc + part)) + '" fill="' + CCOL[k[0]] + '" stroke="var(--td-card)" stroke-width="1"><title>' + k[1] + ', ' + d.year + ': adds ' + f1(part) + ' points</title></rect>';
        acc += part;
      });
      g += '<text x="' + cx + '" y="' + (y(acc) - 6) + '" text-anchor="middle" style="fill:var(--td-ink);font-weight:700">' + Math.round(d.score) + '</text><text x="' + cx + '" y="' + (H - 6) + '" text-anchor="middle">' + d.year + '</text>';
    });
    s.innerHTML = g;
    $('arStLegend').innerHTML = COMPS.filter(function (k) { return Wt[k[0]]; }).map(function (k) { return '<span><i style="background:' + CCOL[k[0]] + '"></i>' + k[1] + '</span>'; }).join('');
  };

  if ($('arMap')) draws.arMap = mapChart(D.map || [], D.endpoints.base, M.slug);

  // ---------- events, method, table ----------
  function events() {
    var ev = D.events, en = ev.filter(function (e) { return e.event === 'Entry'; }).length, ex = ev.length - en;
    $('arEvLede').textContent = ev.length ? en + (en === 1 ? ' entry' : ' entries') + ' and ' + ex + (ex === 1 ? ' exit' : ' exits') + ' since ' + Y[0] + '. Each one adds to the entries and exits signal in its year.' : 'No entries or exits recorded since ' + Y[0] + '.';
    $('arEvents').innerHTML = ev.map(function (e) {
      var col = e.event === 'Entry' ? 'var(--td-up)' : 'var(--td-down)', verb = e.event === 'Entry' ? 'entered' : 'exited';
      return '<div class="ar-ev"><span class="yr">' + e.year + '</span><span class="dot" style="background:' + col + '"></span><span>' +
        (e.locked ? '<span class="ar-lock">' + LOCK + ' Locked company</span> · ' + verb + '<br><a href="#" data-open class="ar-hint" style="color:var(--td-blue)">Unlock the name and details</a>'
          : '<b>' + esc(e.company) + '</b> · ' + verb + (e.note ? '<br><span class="ar-hint">' + esc(e.note) + '</span>' : '')) + '</span></div>';
    }).join('');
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
    $('arTblLede').textContent = 'Share of the ' + M.short + ' market by company (%), with each company\'s group and headquarters. Market size in ' + M.unit + '.' + (LOCKED.length ? ' Rows marked locked open with the full data.' : '');
    var tdNum = function (v) { return '<td class="r td-num">' + (v == null ? '—' : f1(v)) + '</td>'; };
    var h = '<thead><tr><th>#</th><th>Company</th><th>Group</th>' + Y.map(function (y) { return '<th class="r">' + y + '</th>'; }).join('') + '<th class="r">Change</th></tr></thead><tbody>';
    D.companies.forEach(function (c) {
      if (c.locked) {
        h += '<tr class="ar-locked"><td>' + c.rank_now + '</td><td><span class="ar-lock">' + LOCK + ' Locked company</span></td><td class="ar-x">XXXX</td>' + Y.map(function () { return '<td class="r ar-x">XX.X</td>'; }).join('') + '<td class="r ar-x">XX.X</td></tr>';
      } else {
        var d = c.shares[last] - c.shares[0];
        h += '<tr class="open"><td>' + c.rank_now + '</td><td>' + esc(c.company) + (c.hq ? '<br><span class="ar-hint">' + esc(c.hq) + '</span>' : '') + '</td><td>' + esc(c.group) + '</td>' + c.shares.map(tdNum).join('') + '<td class="r td-num ' + (d >= 0 ? 'td-up' : 'td-down') + '" style="font-weight:700">' + sgn(d) + '</td></tr>';
      }
    });
    if (D.others) h += '<tr><td></td><td>' + esc(D.others.company) + '</td><td>Others</td>' + D.others.shares.map(tdNum).join('') + '<td></td></tr>';
    h += '<tr><td></td><td><b>Market size</b></td><td class="ar-hint">' + esc(M.unit) + '</td>' + A.map(function (a) { return '<td class="r td-num"><b>' + (a.size == null ? '—' : Number(a.size).toLocaleString()) + '</b></td>'; }).join('') + '<td></td></tr></tbody>';
    $('arTbl').innerHTML = h;
  }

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

  $('arFrom').addEventListener('change', function () { S.a = +this.value; head(); ranges(); draws.arDb(); draws.arWf(); });
  $('arTo').addEventListener('change', function () { S.b = +this.value; head(); ranges(); draws.arDb(); draws.arWf(); });

  head(); ranges(); comps(); events(); method(); table();
  observe();
})();
