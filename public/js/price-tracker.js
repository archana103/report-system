/* Epignosis Insights — Price Tracker (public pages). No libraries needed. */
(function () {
  'use strict';
  var dataEl = document.getElementById('ptData');
  var app = document.getElementById('ptApp');
  if (!dataEl || !app) return;

  var P = JSON.parse(dataEl.textContent);
  // Commodities loaded so far: the one on screen in full, list entries in short form ("light").
  // Full data for any other commodity is fetched only when the visitor opens or compares it.
  var T = P.trackers || [];
  if (!T.length) return;
  var BY = {}; T.forEach(function (t) { BY[t.slug] = t; });
  var PAGED = !!(P.endpoints && P.endpoints.list);          // hub page: the list comes from the server in pages
  var LIST = PAGED && P.list ? P.list.items.slice() : T.slice();
  var LTOTAL = PAGED && P.list ? P.list.total : T.length, LPAGE = PAGED && P.list ? P.list.page : 1;
  var listReq = 0, searchTimer = null;
  var CUR = P.current_month;
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var CCOL = ['#0783df', '#111827', '#f59e0b', '#16a34a'];
  var HUB = P.mode === 'hub';

  var S = {
    sel: P.selected && BY[P.selected] ? P.selected : T[0].slug,
    reg: 0, range: 12, rangeW: 26, freq: 'monthly', view: 'single', cat: '', q: '', rows: 12,
    cmp: LIST.slice(0, 3).map(function (t) { return t.slug; }),
    loading: null, listBusy: false, listErr: false,
    modal: null, copied: false, busy: false, msg: ''
  };

  // ---------- helpers ----------
  function $(id) { return document.getElementById(id); }
  function short(s, n) { s = String(s || ''); return s.length > n ? s.slice(0, n - 1).replace(/[\s,:;-]+$/, '') + '…' : s; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function mi(m) { var a = m.split('-'); return (+a[0]) * 12 + (+a[1] - 1); }
  function im(i) { return Math.floor(i / 12) + '-' + String(i % 12 + 1).padStart(2, '0'); }
  function lblS(m) { var a = m.split('-'); return MN[+a[1] - 1] + " '" + a[0].slice(2); }
  function lblL(m) { var a = m.split('-'); return MN[+a[1] - 1] + ' ' + a[0]; }
  function money(v, t) { var dp = Math.min(4, Math.max(0, t.dp || 0)); return '$' + Number(v).toLocaleString('en-US', { minimumFractionDigits: dp, maximumFractionDigits: dp }); }
  function pct(a, b) { return (a / b - 1) * 100; }
  function chg(p, plain) {
    if (p === null || p === undefined || isNaN(p)) return '<span class="pt-flat">–</span>';
    var c = Math.abs(p) < 0.05 ? 'flat' : p > 0 ? 'up' : 'down';
    var ar = c === 'flat' ? '■' : c === 'up' ? '▲' : '▼';
    return '<span class="' + (plain ? '' : 'pt-' + c) + '">' + ar + ' ' + Math.abs(p).toFixed(1) + '%</span>';
  }
  // Weeks are identified by their Monday (YYYY-MM-DD); index = weeks since 5 Jan 1970
  function wi(d) { var a = d.split('-'); return Math.floor((Date.UTC(+a[0], +a[1] - 1, +a[2]) / 864e5 + 3) / 7); }
  function iw(i) { return new Date((i * 7 - 3) * 864e5).toISOString().slice(0, 10); }
  function wlS(d) { var a = d.split('-'); return (+a[2]) + ' ' + MN[+a[1] - 1] + " '" + a[0].slice(2); }
  function wlL(d) { var a = d.split('-'); return 'Week of ' + (+a[2]) + ' ' + MN[+a[1] - 1] + ' ' + a[0]; }
  function hasWeekly(s) { return !!(s.weekly && ((s.weekly.points || []).length + (s.weekly.locked_weeks || []).length) > 2); }

  // Everything the single-commodity view needs for the chosen frequency
  function view(s) {
    if (S.freq === 'weekly' && hasWeekly(s)) {
      var w = s.weekly;
      return { weekly: true, pts: w.points || [], locked: w.locked_weeks || [], latest: w.latest_actual, cur: P.current_week,
        idx: wi, key: iw, lS: wlS, lL: wlL, per: 'WoW', back: 52, backName: '52-week', rangeName: '52-week range',
        ranges: [[13, '3M'], [26, '6M'], [52, '1Y'], [0, 'All']], noun: 'week', range: S.rangeW };
    }
    return { weekly: false, pts: s.points, locked: s.locked_months || [], latest: s.latest_actual, cur: CUR,
      idx: mi, key: im, lS: lblS, lL: lblL, per: 'MoM', back: 12, backName: 'YoY', rangeName: '12-month range',
      ranges: [[6, '6M'], [12, '1Y'], [24, '2Y'], [0, 'All']], noun: 'month', range: S.range };
  }
  function vGrowth(V, pts, k) {
    var p = pts[k]; if (!p) return null;
    if (p[2] !== null && p[2] !== undefined) return p[2];
    var q = pts[k - 1]; return q && V.idx(p[0]) - V.idx(q[0]) === 1 ? pct(p[1], q[1]) : null;
  }

  function series(t) { return t.series[Math.min(S.reg, t.series.length - 1)]; }

  // ---------- loading on demand ----------
  function getJson(url) {
    return fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
  }
  // Full data of one commodity (cached in BY once fetched)
  function full(slug) {
    var t = BY[slug];
    if (t && !t.light) return Promise.resolve(t);
    if (!P.endpoints || !P.endpoints.data) return t ? Promise.resolve(t) : Promise.reject(new Error('missing'));
    return getJson(P.endpoints.data.replace('__SLUG__', encodeURIComponent(slug))).then(function (d) { BY[slug] = d; return d; });
  }
  function fullAll(slugs) { return Promise.all(slugs.map(full)); }
  // A list page from the server: search, category and "Show more"
  function loadList(more) {
    if (!PAGED) return renderList();
    var my = ++listReq;
    S.listBusy = true; S.listErr = false; renderList();
    var qs = 'q=' + encodeURIComponent(S.q) + '&category=' + encodeURIComponent(S.cat) + '&page=' + (more ? LPAGE + 1 : 1);
    getJson(P.endpoints.list + '?' + qs).then(function (d) {
      if (my !== listReq) return;                      // an older request finished after a newer one
      d.items.forEach(function (x) { if (!BY[x.slug]) BY[x.slug] = x; });
      LIST = more ? LIST.concat(d.items) : d.items; LTOTAL = d.total; LPAGE = d.page;
      S.listBusy = false; renderList(); renderTicker();
    }).catch(function () { if (my !== listReq) return; S.listBusy = false; S.listErr = true; renderList(); });
  }
  // Commodities offered in Compare and the alert form: the loaded list plus any already chosen
  function pool(extra) {
    var out = LIST.slice(), seen = {};
    out.forEach(function (t) { seen[t.slug] = 1; });
    (extra || []).forEach(function (sl) { if (sl && BY[sl] && !seen[sl]) { out.push(BY[sl]); seen[sl] = 1; } });
    return out;
  }
  function actual(s) { return s.points.filter(function (p) { return p[0] <= CUR; }); }
  function forecast(s) { return s.points.filter(function (p) { return p[0] > CUR; }); }
  function growth(pts, k) {
    var p = pts[k]; if (!p) return null;
    if (p[2] !== null && p[2] !== undefined) return p[2];
    var q = pts[k - 1]; return q && mi(p[0]) - mi(q[0]) === 1 ? pct(p[1], q[1]) : null;
  }
  var FREE_ROWS = 3; // past months/weeks shown in clear to visitors who have not unlocked
  var LOCK = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';

  function spark(pts, w, h) {
    w = w || 74; h = h || 30;
    if (pts.length < 2) return '';
    var v = pts.map(function (p) { return p[1]; }), mn = Math.min.apply(null, v), mx = Math.max.apply(null, v), rg = mx - mn || 1;
    var d = v.map(function (y, i) { return (i / (v.length - 1) * (w - 4) + 2).toFixed(1) + ',' + (h - 3 - (y - mn) / rg * (h - 6)).toFixed(1); }).join(' ');
    var col = v[v.length - 1] >= v[0] ? '#16a34a' : '#dc2626';
    return '<svg width="' + w + '" height="' + h + '" viewBox="0 0 ' + w + ' ' + h + '" aria-hidden="true"><polyline points="' + d + '" fill="none" stroke="' + col + '" stroke-width="1.6" stroke-linejoin="round"/></svg>';
  }

  // ---------- chart ----------
  function drawChart(host, o) {
    var W = Math.max(300, host.clientWidth), H = o.h || 320, m = { l: 66, r: 14, t: 14, b: 30 }, iw = W - m.l - m.r, ih = H - m.t - m.b;
    var n = Math.max(1, o.x1 - o.x0);
    function X(i) { return m.l + (i - o.x0) / n * iw; }
    var vals = [];
    o.series.forEach(function (s) { s.pts.forEach(function (p) { vals.push(p.v); }); });
    var mn = Math.min.apply(null, vals), mx = Math.max.apply(null, vals), pad = (mx - mn) * 0.12 || Math.abs(mx) * 0.05 || 1;
    mn -= pad; mx += pad;
    function Y(v) { return m.t + ih - (v - mn) / (mx - mn) * ih; }
    var raw = (mx - mn) / 5, mag = Math.pow(10, Math.floor(Math.log10(raw)));
    var step = [1, 2, 2.5, 5, 10].map(function (k) { return k * mag; }).filter(function (s) { return s >= raw; })[0];
    var g = '';
    for (var v = Math.ceil(mn / step) * step; v <= mx; v += step) {
      g += '<line x1="' + m.l + '" x2="' + (W - m.r) + '" y1="' + Y(v).toFixed(1) + '" y2="' + Y(v).toFixed(1) + '" stroke="#eef0f3"/><text x="' + (m.l - 8) + '" y="' + (Y(v) + 4).toFixed(1) + '" text-anchor="end" font-size="11.5" fill="#6b7280">' + o.yfmt(v) + '</text>';
    }
    var ks = n > 60 ? 13 : n > 30 ? 6 : n > 18 ? 3 : n > 9 ? 2 : 1, curI = o.cur !== undefined ? o.cur : mi(CUR), xl = o.xl || function (i) { return lblS(im(i)); };
    for (var i = o.x1; i >= o.x0; i -= ks) {
      var anc = X(i) > W - m.r - 22 ? 'end' : 'middle';
      g += '<text x="' + (anc === 'end' ? W - 2 : X(i)).toFixed(1) + '" y="' + (H - 8) + '" text-anchor="' + anc + '" font-size="11.5" fill="' + (i > curI ? '#b45309' : '#6b7280') + '">' + xl(i) + '</text>';
    }
    var lock = '';
    if (o.lockFrom !== null && o.lockFrom !== undefined) {
      var x0 = X(o.lockFrom - 0.5), zw = W - m.r - x0, cx = x0 + zw / 2, wide = zw >= 160, bw = wide ? Math.min(170, zw - 10) : Math.max(0, zw - 10);
      lock = '<g data-act="unlock" style="cursor:pointer"><rect x="' + x0 + '" y="' + m.t + '" width="' + zw + '" height="' + ih + '" fill="url(#ptHatch)" stroke="#cfe5f8" rx="6"/>' +
        (bw >= 56 ? '<rect x="' + (cx - bw / 2) + '" y="' + (m.t + ih / 2 - 30) + '" width="' + bw + '" height="60" rx="10" fill="#fff" stroke="#cfe5f8"/>' +
          '<text x="' + cx + '" y="' + (m.t + ih / 2 - 7) + '" text-anchor="middle" font-size="12" font-weight="700" fill="#0783df">' + esc(wide ? o.lockLabel : 'Locked') + '</text>' +
          '<text x="' + cx + '" y="' + (m.t + ih / 2 + 13) + '" text-anchor="middle" font-size="12" fill="#111827" text-decoration="underline">' + (wide ? 'Request latest price & forecast →' : 'Request →') + '</text>' : '') + '</g>';
    }
    var sv = '';
    o.series.forEach(function (s) {
      if (!s.pts.length) return;
      var d = s.pts.map(function (p, k) { return (k ? 'L' : 'M') + X(p.i).toFixed(1) + ',' + Y(p.v).toFixed(1); }).join('');
      if (s.area && s.pts.length > 1) sv += '<path d="' + d + 'L' + X(s.pts[s.pts.length - 1].i).toFixed(1) + ',' + (m.t + ih) + 'L' + X(s.pts[0].i).toFixed(1) + ',' + (m.t + ih) + 'Z" fill="url(#ptArea)"/>';
      sv += '<path d="' + d + '" fill="none" stroke="' + s.color + '" stroke-width="' + (s.dash ? 2 : 2.4) + '"' + (s.dash ? ' stroke-dasharray="6 4"' : '') + ' stroke-linejoin="round" stroke-linecap="round"/>';
      if (s.dots) s.pts.forEach(function (p) { sv += '<circle cx="' + X(p.i) + '" cy="' + Y(p.v) + '" r="3" fill="#fff" stroke="' + s.color + '" stroke-width="1.6"/>'; });
      if (s.endDot) { var p = s.pts[s.pts.length - 1]; sv += '<circle cx="' + X(p.i) + '" cy="' + Y(p.v) + '" r="4.5" fill="' + s.color + '" stroke="#fff" stroke-width="2"/>'; }
    });
    var ovW = (o.lockFrom !== null && o.lockFrom !== undefined ? X(o.lockFrom - 0.5) : W - m.r) - m.l;
    host.innerHTML = '<svg width="' + W + '" height="' + H + '" role="img" aria-label="' + esc(o.label) + '"><defs>' +
      '<pattern id="ptHatch" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="#f5faff"/><line x1="0" y1="0" x2="0" y2="8" stroke="#dcecfa" stroke-width="3"/></pattern>' +
      '<linearGradient id="ptArea" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#0783df" stop-opacity=".16"/><stop offset="1" stop-color="#0783df" stop-opacity="0"/></linearGradient></defs>' +
      g + sv + '<line class="vl" x1="0" x2="0" y1="' + m.t + '" y2="' + (m.t + ih) + '" stroke="#9ca3af" stroke-dasharray="3 3" visibility="hidden"/>' +
      '<rect class="ov" x="' + m.l + '" y="' + m.t + '" width="' + Math.max(0, ovW) + '" height="' + ih + '" fill="transparent"/>' + lock + '</svg><div class="pt-tip"></div>';
    var ov = host.querySelector('.ov'), vl = host.querySelector('.vl'), tip = host.querySelector('.pt-tip');
    function move(e) {
      var r = host.getBoundingClientRect(), i = Math.round(o.x0 + (e.clientX - r.left - m.l) / iw * n);
      i = Math.max(o.x0, Math.min(o.hoverMax, i));
      var html = o.tip(i);
      if (!html) { tip.style.display = 'none'; vl.setAttribute('visibility', 'hidden'); return; }
      vl.setAttribute('x1', X(i)); vl.setAttribute('x2', X(i)); vl.setAttribute('visibility', 'visible');
      tip.innerHTML = html; tip.style.display = 'block';
      // Beside the hover line (right side, or left near the edge) and near the pointer, always inside the chart
      var tw = tip.offsetWidth, th = tip.offsetHeight, x = X(i), py = e.clientY - r.top;
      var left = x + 14 + tw > W - 4 ? x - 14 - tw : x + 14;
      var top = Math.min(H - th - 4, Math.max(4, py - th / 2));
      tip.style.left = Math.max(2, left) + 'px'; tip.style.top = top + 'px';
    }
    ov.addEventListener('pointermove', move); ov.addEventListener('pointerdown', move);
    ov.addEventListener('pointerleave', function () { tip.style.display = 'none'; vl.setAttribute('visibility', 'hidden'); });
  }

  // ---------- hub: ticker, categories, list ----------
  function renderTicker() {
    var el = $('ptTicker'); if (!el) return;
    var items = LIST.map(function (t) {
      var a = actual(t.series[0]), k = a.length - 1; if (k < 0) return '';
      return '<span class="pt-it">' + esc(short(t.name, 40)) + ' · ' + esc(t.series[0].name) + '<b>' + money(a[k][1], t) + '</b>' + chg(growth(a, k)) + '</span>';
    }).join('');
    el.innerHTML = items + items;
    // constant speed (px per second) no matter how many trackers are listed
    var PX_PER_SEC = 60; // raise to speed up, lower to slow down
    requestAnimationFrame(function () {
      var half = el.scrollWidth / 2;
      if (half > 0) el.style.animationDuration = Math.max(30, Math.round(half / PX_PER_SEC)) + 's';
    });
  }
  function renderCats() {
    var el = $('ptCats'); if (!el) return;
    var cats = [];
    if (P.categories) cats = Object.keys(P.categories);
    else T.forEach(function (t) { if (t.category && cats.indexOf(t.category) < 0) cats.push(t.category); });
    if (cats.length < 2) { el.style.display = 'none'; return; }
    el.innerHTML = [''].concat(cats).map(function (c) { return '<button type="button" class="pt-cat ' + (S.cat === c ? 'sel' : '') + '" data-act="cat" data-v="' + esc(c) + '">' + (c ? esc(c) : 'All') + '</button>'; }).join('');
  }
  function renderList() {
    var el = $('ptList'); if (!el) return;
    var q = S.q.toLowerCase();
    // Hub: the server already filtered LIST. Embed and older pages: filter here.
    var xs = PAGED ? LIST : T.filter(function (t) { return (!S.cat || t.category === S.cat) && (!q || t.name.toLowerCase().indexOf(q) >= 0 || (t.category || '').toLowerCase().indexOf(q) >= 0); });
    if (PAGED && S.listBusy && !xs.length) { el.innerHTML = '<div class="pt-empty">Loading…</div>'; return; }
    if (PAGED && S.listErr && !xs.length) { el.innerHTML = '<div class="pt-empty">The list could not be loaded. <button type="button" class="pt-more" data-act="listretry">Try again</button></div>'; return; }
    var left = PAGED ? LTOTAL - xs.length : 0;
    var foot = !PAGED ? '' : (xs.length ? '<div class="pt-listinfo">Showing ' + xs.length + ' of ' + LTOTAL + '</div>' : '') +
      (left > 0 ? '<button type="button" class="pt-more" data-act="listmore"' + (S.listBusy ? ' disabled' : '') + '>' + (S.listBusy ? 'Loading…' : 'Show ' + Math.min(left, (P.list && P.list.per_page) || 20) + ' more') + '</button>' : '') +
      (S.listErr && xs.length ? '<div class="pt-empty">More could not be loaded. <button type="button" class="pt-more" data-act="listmore">Try again</button></div>' : '');
    el.innerHTML = (xs.length ? xs.map(function (t) {
      var s = t.series[0], a = actual(s), k = a.length - 1;
      return '<a href="' + P.base_url + '/' + t.slug + '" class="pt-item ' + (S.sel === t.slug && S.view === 'single' ? 'sel' : '') + (S.loading === t.slug ? ' loading' : '') + '" data-act="sel" data-v="' + t.slug + '" title="' + esc(t.name) + '">' +
        '<span><span class="pt-nm">' + esc(t.name) + '</span><br><span class="pt-ct">' + esc(s.name) + ' · USD/' + esc(t.unit) + '</span></span>' + spark(a.slice(-12)) +
        '<span>' + (k >= 0 ? '<span class="pt-pr">' + money(a[k][1], t) + '</span> <span class="pt-ch">' + chg(growth(a, k)) + '</span>' : '') + '</span></a>';
    }).join('') : '<div class="pt-empty">No commodities match your search.</div>') + foot;
  }

  // ---------- regions & countries ----------
  // All five regions are always listed. Regions/countries without data open the sample request form.
  function regionList(t) {
    var list = (P.regions || []).map(function (r) { return { key: r.key, name: r.name, countries: r.countries || [] }; });
    t.series.forEach(function (s) { if (!list.some(function (r) { return r.key === s.key; })) list.unshift({ key: s.key, name: s.name, countries: s.country ? [s.country] : [] }); });
    return list;
  }
  function seriesIndex(t, key) { for (var i = 0; i < t.series.length; i++) if (t.series[i].key === key) return i; return -1; }
  function regionBar(t, s) {
    var regs = regionList(t);
    var tabs = '<div class="pt-regions" role="tablist">' + regs.map(function (r) {
      var i = seriesIndex(t, r.key);
      return i >= 0
        ? '<button type="button" class="pt-rtab' + (s.key === r.key ? ' sel' : '') + '" data-act="reg" data-v="' + i + '">' + esc(r.name) + '</button>'
        : '<button type="button" class="pt-rtab nodata" data-act="region-sample" data-v="' + esc(r.name) + '" title="Sample data for ' + esc(r.name) + ' available on request">' + esc(r.name) + ' <span class="pt-rlock" aria-label="sample on request">' + LOCK + '</span></button>';
    }).join('') + '</div>';
    var opts = regs.map(function (r) {
      var i = seriesIndex(t, r.key), featured = i >= 0 ? t.series[i].country : null;
      var cs = r.countries.slice();
      if (featured && cs.indexOf(featured) < 0) cs.unshift(featured);
      if (!cs.length) return '';
      return '<optgroup label="' + esc(r.name) + '">' + cs.map(function (c) {
        var isData = i >= 0 && c === featured;
        return '<option value="' + esc(r.key + '|' + c) + '"' + (isData && r.key === s.key ? ' selected' : '') + '>' + esc(c) + (isData ? ' (prices shown)' : ' (sample on request)') + '</option>';
      }).join('') + '</optgroup>';
    }).join('');
    var sel = opts ? '<label class="pt-country"><span class="pt-clbl">Country</span><select id="ptCountry" aria-label="Country">' + (s.country ? '' : '<option value="" selected>' + esc(s.name) + ' (prices shown)</option>') + opts + '</select></label>' : '';
    return '<div class="pt-regionbar">' + tabs + sel + '</div>';
  }

  // ---------- single commodity ----------
  // Locked for visitors who have not filled the form: the latest month/week, every forecast and the outlook.
  function single() {
    var t = BY[S.sel], s = series(t), V = view(s);
    var a = V.pts.filter(function (p) { return p[0] <= V.cur; }), f = V.pts.filter(function (p) { return p[0] > V.cur; });
    var locked = V.locked, isLocked = !P.unlocked && locked.length > 0, latestK = V.latest;
    var freeA = latestK ? a.filter(function (p) { return p[0] < latestK; }) : a;
    var fk = freeA.length - 1, freeLast = freeA[fk];
    var latestP = latestK ? a.filter(function (p) { return p[0] === latestK; })[0] : null;
    var lk = latestP ? a.indexOf(latestP) : -1;
    var yearAgo = latestP ? a.filter(function (p) { return V.idx(p[0]) === V.idx(latestK) - V.back; })[0] : null;
    var win = (latestP ? a : freeA).slice(-V.back), vals = win.map(function (p) { return p[1]; });
    var lows = Math.min.apply(null, vals), highs = Math.max.apply(null, vals);
    var ol = s.outlook, mLocked = s.locked_months || [], outTo = mLocked.length ? mLocked[mLocked.length - 1] : (s.latest_actual || CUR);

    function kpi(cls, k1, v, s1, lockBtn) {
      return '<div class="pt-kpi ' + cls + '"><div class="k">' + k1 + '</div><div class="v">' + v + '</div><div class="s">' + s1 + '</div>' +
        (lockBtn ? '<button type="button" class="pt-lockbtn" data-act="unlock">' + LOCK + ' Request price</button>' : '') + '</div>';
    }
    var DUMMY = money(freeLast[1], t);   // placeholder under the blur; the real value is not on the page
    var shortL = V.weekly ? function (k) { return 'Wk ' + wlS(k); } : lblL;

    var h = '<div class="pt-card">';
    if (HUB) h += '<div class="pt-tabs"><button type="button" class="pt-tab sel">Price chart</button><button type="button" class="pt-tab" data-act="view" data-v="compare">Compare commodities</button></div>';
    h += '<div class="pt-head"><div><h2>' + esc(t.name) + (HUB ? '' : ' Price Tracker') + '</h2><div class="pt-meta">' + (t.category ? esc(t.category) + ' · ' : '') + 'USD/' + esc(t.unit) + ' · ' + (V.weekly ? 'weekly' : 'monthly') + ' average' + ' · ' + esc(s.name) + (s.country ? ': ' + esc(s.country) : '') + (latestK ? ' · latest: ' + (V.weekly ? wlL(latestK) : lblL(latestK)) : '') + '</div></div>' +
      '<button type="button" class="pt-btn ghost sm" data-act="alert">🔔 Set price alert</button></div>';
    h += regionBar(t, s);
    h += '<div class="pt-controls">' +
      (hasWeekly(s) ? '<div class="pt-seg">' + [['monthly', 'Monthly'], ['weekly', 'Weekly']].map(function (r) { return '<button type="button" class="' + ((V.weekly ? 'weekly' : 'monthly') === r[0] ? 'sel' : '') + '" data-act="freq" data-v="' + r[0] + '">' + r[1] + '</button>'; }).join('') + '</div>' : '') +
      '<div class="pt-seg">' + V.ranges.map(function (r) { return '<button type="button" class="' + (V.range === r[0] ? 'sel' : '') + '" data-act="range" data-v="' + r[0] + '">' + r[1] + '</button>'; }).join('') + '</div></div>';

    h += '<div class="pt-kpis">';
    h += kpi('', shortL(freeLast[0]), money(freeLast[1], t), chg(vGrowth(V, freeA, fk)) + ' <span class="pt-flat" style="font-weight:400">' + V.per + '</span>');
    if (latestK) {
      h += isLocked
        ? kpi('locked', shortL(latestK) + ' · latest', DUMMY, '▲ 0.0% ' + V.per + ' · ▲ 0.0% YoY', true)
        : kpi('', shortL(latestK) + ' · latest', money(latestP[1], t), chg(vGrowth(V, a, lk)) + ' ' + V.per + (yearAgo ? ' · ' + chg(pct(latestP[1], yearAgo[1])) + ' YoY' : ''));
    }
    h += kpi('', V.rangeName, money(lows, t) + ' – ' + money(highs, t).replace('$', ''), '<span class="pt-flat" style="font-weight:400">to ' + shortL(win[win.length - 1][0]) + '</span>');
    h += isLocked
      ? kpi('locked', 'Outlook to ' + lblL(outTo), 'Firming', '▲ 0.0% expected', true)
      : (ol ? kpi('', 'Outlook to ' + lblL(ol.to), esc(ol.label), chg(ol.pct) + ' <span class="pt-flat" style="font-weight:400">' + (ol.basis === 'forecast' ? 'expected' : 'last 3 months') + '</span>') : '');
    h += '</div>';

    h += '<div class="pt-chart" id="ptChart"></div><div class="pt-legend"><span><i style="background:#0783df"></i>' + (V.weekly ? 'Weekly' : 'Monthly') + ' price</span>' +
      (isLocked ? '<span><i class="box" style="background:#dcecfa"></i>Locked: latest ' + V.noun + (locked.length > 1 ? ' and ' + (locked.length - 1) + '-' + V.noun + ' forecast' : '') + '</span>'
        : (f.length ? '<span><i style="background:repeating-linear-gradient(90deg,#f59e0b 0 4px,transparent 4px 7px)"></i>Epignosis forecast</span>' : '')) + '</div></div>';

    var dir = ol ? (ol.label === 'Firming' ? ['#fef3c7', '#92400e'] : ol.label === 'Softening' ? ['#dbeafe', '#1e40af'] : ['#f3f4f6', '#374151']) : null;
    h += '<div class="pt-two" style="margin-top:18px"><div class="pt-card"><h3>What\'s driving prices</h3>' +
      (t.drivers && t.drivers.length ? '<ul class="pt-drivers">' + t.drivers.map(function (d) { return '<li>' + esc(d) + '</li>'; }).join('') + '</ul>' : '<p class="pt-meta">Price drivers will be added with the next update.</p>') +
      '<div class="pt-outlook' + (isLocked ? ' locked' : '') + '"><h3>Analyst outlook</h3>' +
      (isLocked
        ? '<div class="ob"><span class="pt-dir">Firming</span>We expect prices to rise by about 0.0% over the next three months, based on the latest data.</div><button type="button" class="pt-lockbtn" data-act="unlock">' + LOCK + ' Request analyst outlook</button>'
        : (ol ? '<div class="ob"><span class="pt-dir" style="background:' + dir[0] + ';color:' + dir[1] + '">' + esc(ol.label) + '</span>' + esc(ol.text) + '</div>' : '<p class="pt-meta">Outlook will be added with the next update.</p>')) +
      '</div></div>' +
      '<div class="pt-card pt-alert"><h3>Never miss a price move</h3><p>Get the ' + esc(t.name) + ' update in your inbox, or an alert when prices drop below your target.</p><ul><li>Monthly and weekly benchmarks for every region</li><li>Alerts when prices fall below your target or drop by your %</li><li>Analyst commentary and outlook</li></ul>' +
      '<button type="button" class="pt-btn white" data-act="alert">Set up alerts</button></div></div>';

    var rows = [], hist = freeA.slice().reverse(), shown = S.rows ? hist.slice(0, S.rows) : hist;
    if (isLocked && latestK) {
      rows.push('<tr class="lock"><td>' + V.lL(latestK) + ' · latest</td><td class="r"><span class="pt-blur">' + DUMMY + '</span></td><td class="r"><button type="button" class="pt-btn ghost sm" data-act="unlock">' + LOCK + ' Request</button></td></tr>');
    } else if (!isLocked) {
      var af = a.concat(f);
      f.slice().reverse().forEach(function (p) { rows.push('<tr><td>' + V.lL(p[0]) + '<span class="pt-pill">Forecast</span></td><td class="r">' + money(p[1], t) + '</td><td class="r">' + chg(vGrowth(V, af, af.indexOf(p))) + '</td></tr>'); });
      if (latestP) rows.push('<tr><td>' + V.lL(latestK) + ' · latest</td><td class="r">' + money(latestP[1], t) + '</td><td class="r">' + chg(vGrowth(V, a, lk)) + '</td></tr>');
    }
    // Visitors who have not unlocked see only the most recent FREE_ROWS past periods; older rows are masked
    // with a placeholder (the real value is not written into the table).
    shown.forEach(function (p, i) {
      if (isLocked && i >= FREE_ROWS) {
        rows.push('<tr class="lock" data-act="unlock" title="Request access to full price history"><td>' + V.lL(p[0]) + '</td><td class="r"><span class="pt-blur">' + DUMMY + '</span></td><td class="r"><span class="pt-blur">▲ 0.0%</span></td></tr>');
        return;
      }
      rows.push('<tr><td>' + V.lL(p[0]) + '</td><td class="r">' + money(p[1], t) + '</td><td class="r">' + chg(vGrowth(V, freeA, freeA.indexOf(p))) + '</td></tr>');
    });
    h += '<div class="pt-card" style="margin-top:18px"><div class="pt-thead"><h3 style="margin:0">' + (V.weekly ? 'Weekly' : 'Monthly') + ' price history · ' + esc(s.name) + '</h3><span>' + (S.copied ? '<span class="pt-copied">Copied</span>' : '') +
      '<button type="button" class="pt-btn ghost sm" data-act="copy">Copy as CSV</button></span></div>' +
      '<table class="pt-table"><thead><tr><th>' + (V.weekly ? 'Week' : 'Month') + '</th><th class="r">Price (USD/' + esc(t.unit) + ')</th><th class="r">Change ' + V.per + '</th></tr></thead><tbody>' + rows.join('') + '</tbody></table>' +
      (hist.length > shown.length ? '<div class="pt-more"><button type="button" class="pt-btn ghost sm" data-act="more">Show all ' + hist.length + ' ' + V.noun + 's</button></div>' : '') + '</div>';

    h += '<div class="pt-card pt-cta" style="margin-top:18px"><div><h3>' + esc(t.name) + ' Price Tracker: full report</h3><p>' + (t.report_name ? esc(t.report_name) + ': ' : '') + 'all regional series, supply and demand, cost drivers, trade flows and forecasts.</p></div><div class="pt-btns">' +
      '<button type="button" class="pt-btn primary" data-act="sample">Request Sample</button>' +
      (HUB && t.report_url ? '<a class="pt-btn ghost" href="' + esc(t.report_url) + '">View report</a>' : '') + '</div></div>' +
      '<p class="pt-note">Average prices in US dollars, compiled by Epignosis Insights analysts. Months after ' + lblL(CUR) + ' are forecasts.</p>';
    return h;
  }

  function drawSingle() {
    var host = $('ptChart'); if (!host) return;
    var t = BY[S.sel], s = series(t), V = view(s);
    var a = V.pts.filter(function (p) { return p[0] <= V.cur; }), f = V.pts.filter(function (p) { return p[0] > V.cur; }), locked = V.locked;
    var isLocked = !P.unlocked && locked.length > 0;
    var lastI = V.idx(a[a.length - 1][0]);
    var endI = Math.max(lastI, locked.length ? V.idx(locked[locked.length - 1]) : lastI, f.length ? V.idx(f[f.length - 1][0]) : lastI);
    var lockedStart = isLocked && locked.length ? V.idx(locked[0]) : lastI + 1;
    var x0 = V.range ? Math.max(V.idx(a[0][0]), lockedStart - V.range) : V.idx(a[0][0]);
    if (x0 > lastI - 1) x0 = Math.max(V.idx(a[0][0]), lastI - 1);
    var pts = a.filter(function (p) { return V.idx(p[0]) >= x0; }).map(function (p) { return { i: V.idx(p[0]), v: p[1] }; });
    var ser = [{ pts: pts, color: '#0783df', area: true, endDot: true, dots: pts.length <= 14 }];
    if (!isLocked && f.length) ser.push({ pts: [{ i: lastI, v: a[a.length - 1][1] }].concat(f.map(function (p) { return { i: V.idx(p[0]), v: p[1] }; })), color: '#f59e0b', dash: true, dots: f.length <= 14 });
    var all = isLocked ? a : a.concat(f), map = {};
    all.forEach(function (p, k) { map[V.idx(p[0])] = { p: p, prev: all[k - 1] }; });
    var fmtY = function (v) { var dp = t.dp > 2 ? 2 : t.dp; return '$' + Number(v).toLocaleString('en-US', { minimumFractionDigits: dp, maximumFractionDigits: dp }); };
    drawChart(host, {
      x0: x0, x1: endI, series: ser, yfmt: fmtY, label: t.name + ' price chart',
      xl: function (i) { return V.lS(V.key(i)); }, cur: V.idx(V.cur),
      lockFrom: isLocked ? V.idx(locked[0]) : null, lockLabel: locked.length > 1 ? 'Latest price + forecast' : 'Latest price',
      hoverMax: isLocked ? lastI : endI,
      tip: function (i) {
        var e = map[i]; if (!e) return null;
        var g = e.p[2] !== null && e.p[2] !== undefined ? e.p[2] : (e.prev && V.idx(e.p[0]) - V.idx(e.prev[0]) === 1 ? pct(e.p[1], e.prev[1]) : null);
        return V.lL(e.p[0]) + (e.p[0] > V.cur ? ' · forecast' : '') + '<br><b>' + money(e.p[1], t) + '</b> ' + (g !== null ? chg(g) : '');
      }
    });
  }

  // ---------- compare ----------
  function compare() {
    var h = '<div class="pt-card"><div class="pt-tabs"><button type="button" class="pt-tab" data-act="view" data-v="single">Price chart</button><button type="button" class="pt-tab sel">Compare commodities</button></div>' +
      '<div class="pt-head"><div><h2>Compare price trends</h2><div class="pt-meta">Each line starts at 100 at the beginning of the period. First region of each commodity. Choose up to 4.</div></div>' +
      '<div class="pt-seg">' + [[6, '6M'], [12, '1Y'], [24, '2Y'], [0, 'All']].map(function (r) { return '<button type="button" class="' + (S.range === r[0] ? 'sel' : '') + '" data-act="range" data-v="' + r[0] + '">' + r[1] + '</button>'; }).join('') + '</div></div>' +
      '<div class="pt-chips">' + pool(S.cmp.concat([S.sel])).map(function (t) { var k = S.cmp.indexOf(t.slug); return '<button type="button" class="pt-chip ' + (k >= 0 ? 'sel' : '') + '" data-act="cmp" data-v="' + t.slug + '"' + (k < 0 && S.cmp.length >= 4 ? ' disabled' : '') + ' title="' + esc(t.name) + '"><span class="dot" style="' + (k >= 0 ? 'background:' + CCOL[k] : '') + '"></span><span class="nm">' + esc(t.name) + '</span></button>'; }).join('') + '</div>';
    if (!S.cmp.length) return h + '<div class="pt-empty">Pick at least one commodity to compare.</div></div>';
    var rows = S.cmp.map(function (slug, k) {
      var t = BY[slug], a = actual(t.series[0]), last = a[a.length - 1], li = mi(last[0]);
      var start = S.range ? a.filter(function (p) { return mi(p[0]) >= li - S.range; })[0] : a[0];
      return '<tr><td><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' + CCOL[k] + ';margin-right:8px"></span><span title="' + esc(t.name) + '">' + esc(short(t.name, 60)) + '</span> <span class="pt-flat">· ' + esc(t.series[0].name) + '</span></td><td class="r">' + money(last[1], t) + '</td><td class="r">' + chg(growth(a, a.length - 1)) + '</td><td class="r">' + chg(pct(last[1], start[1])) + '</td></tr>';
    }).join('');
    return h + '<div class="pt-chart" id="ptChart"></div><table class="pt-table" style="margin-top:14px"><thead><tr><th>Commodity</th><th class="r">Latest</th><th class="r">MoM</th><th class="r">Over period</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
  }
  function drawCompare() {
    var host = $('ptChart'); if (!host || !S.cmp.length) return;
    var lastI = Math.max.apply(null, S.cmp.map(function (sl) { var a = actual(BY[sl].series[0]); return mi(a[a.length - 1][0]); }));
    var firstI = Math.min.apply(null, S.cmp.map(function (sl) { return mi(actual(BY[sl].series[0])[0][0]); }));
    var x0 = S.range ? Math.max(firstI, lastI - S.range) : firstI;
    var ser = S.cmp.map(function (sl, k) {
      var a = actual(BY[sl].series[0]).filter(function (p) { return mi(p[0]) >= x0; });
      var b = a.length ? a[0][1] : 1;
      return { slug: sl, color: CCOL[k], endDot: true, pts: a.map(function (p) { return { i: mi(p[0]), v: p[1] / b * 100 }; }) };
    });
    drawChart(host, {
      x0: x0, x1: lastI, series: ser, h: 300, yfmt: function (v) { return v.toFixed(0); }, lockFrom: null, hoverMax: lastI, label: 'Price comparison',
      tip: function (i) {
        var out = ser.map(function (s) { var p = s.pts.filter(function (q) { return q.i === i; })[0]; return p ? '<span style="color:' + (s.color === '#111827' ? '#9ca3af' : s.color) + '">●</span> ' + esc(short(BY[s.slug].name, 34)) + ': <b>' + p.v.toFixed(1) + '</b>' : ''; }).filter(Boolean);
        return out.length ? out.join('<br>') + '<br><span style="opacity:.7">' + lblL(im(i)) + '</span>' : null;
      }
    });
  }

  // ---------- Google reCAPTCHA (same keys as the site's other forms) ----------
  var CAPTCHA_KEY = P.recaptcha_site_key || '';
  function loadCaptchaScript() {
    if (!CAPTCHA_KEY || document.getElementById('recaptcha-script')) return;
    var sc = document.createElement('script');
    sc.id = 'recaptcha-script'; sc.src = 'https://www.google.com/recaptcha/api.js'; sc.async = true; sc.defer = true;
    document.head.appendChild(sc);
  }
  function renderCaptcha(tries) {
    var el = $('ptCaptcha'); if (!CAPTCHA_KEY || !el) return;
    if (window.grecaptcha && window.grecaptcha.render) {
      try { S.captchaId = window.grecaptcha.render(el, { sitekey: CAPTCHA_KEY }); } catch (x) { /* already rendered */ }
    } else if ((tries || 0) < 40) {
      setTimeout(function () { renderCaptcha((tries || 0) + 1); }, 250);
    }
  }
  function captchaToken() {
    if (!CAPTCHA_KEY) return '';
    try { return window.grecaptcha ? window.grecaptcha.getResponse(S.captchaId) : ''; } catch (x) { return ''; }
  }
  function resetCaptcha() { try { if (window.grecaptcha && S.captchaId !== undefined) window.grecaptcha.reset(S.captchaId); } catch (x) {} }
  var CAPTCHA_HTML = '<div class="pt-captcha"><div id="ptCaptcha"></div></div>';

  // Request prices for a region/country that is not shown on the website (same fields as the forecast request form)
  function openPriceRequest(name, kind, regionName) {
    S.req = { name: name, kind: kind, region: regionName || (kind === 'region' ? name : '') };
    loadCaptchaScript(); S.modal = 'sample'; renderModal();
  }

  // ---------- price alert conditions ----------
  // S.al = { slug, reg (series index), dir: down|up|any, type: price|pct, basis: month|week, value }
  function alSeries() { var t = BY[S.al.slug]; return t.series[Math.min(S.al.reg, t.series.length - 1)]; }
  function alRegionOptions(t) {
    return t.series.map(function (x, i) { return '<option value="' + esc(x.key) + '"' + (i === S.al.reg ? ' selected' : '') + '>' + esc(x.name + (x.country ? ' · ' + x.country : '')) + '</option>'; }).join('');
  }
  // Last price visitors can see for the chosen basis (the locked latest price is never used here)
  function alLast() {
    var s = alSeries(), wk = S.al.basis === 'week' && hasWeekly(s);
    var pts = (wk ? s.weekly.points || [] : s.points).filter(function (p) { return p[0] <= (wk ? P.current_week : CUR); });
    var p = pts[pts.length - 1];
    return p ? { price: p[1], label: wk ? wlL(p[0]) : lblL(p[0]) } : null;
  }
  function alDefault() {
    if (S.al.type === 'pct') return 5;
    var l = alLast(), t = BY[S.al.slug], dp = Math.min(4, Math.max(0, t.dp || 0));
    return l ? +(l.price * (S.al.dir === 'up' ? 1.05 : 0.95)).toFixed(dp) : '';
  }
  function alSummary() {
    var t = BY[S.al.slug], s = alSeries(), where = s.name + (s.country ? ' (' + s.country + ')' : ''), per = S.al.basis === 'week' ? 'weekly' : 'monthly';
    var v = parseFloat(S.al.value), unit = t.unit ? '/' + t.unit : '';
    if (S.al.dir === 'any') return 'We will email you after every ' + per + ' ' + t.name + ' price update for ' + where + '.';
    if (!(v > 0)) return 'Enter a ' + (S.al.type === 'pct' ? '%' : 'price') + ' to set your alert.';
    var cond = S.al.type === 'price'
      ? (S.al.dir === 'down' ? 'falls to ' + money(v, t) + unit + ' or below' : 'rises to ' + money(v, t) + unit + ' or above')
      : (S.al.dir === 'down' ? 'drops by ' + v + '% or more' : 'rises by ' + v + '% or more') + (S.al.basis === 'week' ? ' week on week' : ' month on month');
    return 'We will email you when the ' + where + ' price ' + cond + ' in a ' + per + ' update.';
  }
  function alertDyn() {
    var t = BY[S.al.slug], s = alSeries(), wk = hasWeekly(s), dn = S.al.dir === 'down', h = '';
    if (!wk) S.al.basis = 'month';
    if (S.al.value === null) S.al.value = alDefault();
    if (S.al.dir !== 'any') {
      h += '<label>Condition</label><div class="pt-seg">' +
        [['price', dn ? 'Falls below a price' : 'Rises above a price'], ['pct', dn ? 'Drops by a %' : 'Rises by a %']].map(function (o) {
          return '<label class="' + (S.al.type === o[0] ? 'on' : '') + '"><input type="radio" name="type" value="' + o[0] + '"' + (S.al.type === o[0] ? ' checked' : '') + '>' + o[1] + '</label>';
        }).join('') + '</div>';
      var isP = S.al.type === 'price';
      h += '<label for="pt-value">' + (isP ? (dn ? 'Alert when price is at or below' : 'Alert when price is at or above') : (dn ? 'Alert when price falls by at least' : 'Alert when price rises by at least')) + '</label>' +
        '<div class="pt-val">' + (isP ? '<span>$</span>' : '<span>' + (dn ? '▼' : '▲') + '</span>') +
        '<input type="number" id="pt-value" name="value" min="0" step="any" inputmode="decimal" value="' + esc(S.al.value) + '" required>' +
        '<span>' + (isP ? esc(t.unit ? 'per ' + t.unit : 'USD') : '%') + '</span></div>';
      var l = alLast(), qk = isP ? (l ? [5, 10, 15].map(function (q) { return [+(l.price * (dn ? 1 - q / 100 : 1 + q / 100)).toFixed(Math.min(4, Math.max(0, t.dp || 0))), (dn ? '−' : '+') + q + '%']; }) : [])
        : [[3, '3%'], [5, '5%'], [10, '10%'], [15, '15%']];
      if (qk.length) h += '<div class="pt-qk">' + (isP ? '<span>vs last price:</span>' : '') + qk.map(function (q) { return '<button type="button" data-act="alq" data-v="' + q[0] + '"' + (+S.al.value === q[0] ? ' class="on"' : '') + '>' + q[1] + '</button>'; }).join('') + '</div>';
      if (l) h += '<p class="pt-al-hint">Last published price: <b>' + money(l.price, t) + (t.unit ? '/' + esc(t.unit) : '') + '</b> (' + esc(l.label) + ')</p>';
    }
    h += '<label>Check on</label><div class="pt-seg">' +
      [['month', 'Monthly prices'], ['week', 'Weekly prices']].map(function (o) {
        var off = o[0] === 'week' && !wk;
        return '<label class="' + (S.al.basis === o[0] ? 'on' : '') + (off ? ' off' : '') + '"' + (off ? ' title="No weekly prices for this region"' : '') + '><input type="radio" name="basis" value="' + o[0] + '"' + (S.al.basis === o[0] ? ' checked' : '') + (off ? ' disabled' : '') + '>' + o[1] + '</label>';
      }).join('') + '</div>';
    h += '<div class="pt-al-sum" id="ptAlSum">🔔 ' + esc(alSummary()) + '</div>';
    return h;
  }
  function alRefresh(full) {
    var form = $('ptAlertForm'); if (!form) return;
    if (full) {
      form.querySelectorAll('input[name=direction]').forEach(function (r) { r.parentNode.className = r.value === S.al.dir ? 'on ' + r.value : ''; });
      $('ptAlDyn').innerHTML = alertDyn();
    } else { $('ptAlSum').textContent = '🔔 ' + alSummary(); }
  }
  function openAlert() {
    var t = BY[S.sel];
    S.al = { slug: t.slug, reg: Math.min(S.reg, t.series.length - 1), dir: 'down', type: 'price', basis: S.freq === 'weekly' && hasWeekly(series(t)) ? 'week' : 'month', value: null };
    loadCaptchaScript(); S.modal = 'alert'; renderModal();
  }

  // ---------- modals ----------
  function field(id, label, type, val, ac) { return '<label for="' + id + '">' + label + '</label><input type="' + type + '" id="' + id + '" name="' + id.replace('pt-', '') + '" value="' + esc(val || '') + '" autocomplete="' + ac + '" required>'; }
  function renderModal() {
    var host = $('ptModal');
    if (!S.modal) { host.innerHTML = ''; return; }
    var t = BY[S.sel], L = P.lead || {}, b = '';
    if (S.modal === 'unlock') {
      var s = series(t), lm = s.locked_months || [];
      b = '<form id="ptUnlockForm" novalidate><h2>Get the latest price and forecast</h2><p class="sub">Share your details and our analyst team will email you the latest ' + esc(t.name) + ' price' + (lm.length > 1 ? ' and the forecast to ' + lblL(lm[lm.length - 1]) : '') + ' within one business day.</p>' +
        field('pt-full_name', 'Full name', 'text', L.name, 'name') + field('pt-work_email', 'Work email', 'email', L.email, 'email') + field('pt-company', 'Company', 'text', L.company, 'organization') +
        '<div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>' +
        '<label class="chk"><input type="checkbox" name="consent" value="1" required> I agree that Epignosis Insights may contact me about this price tracker and related research.</label>' +
        CAPTCHA_HTML + '<div id="ptErr"></div><div class="row"><button type="button" class="pt-btn ghost" data-act="close">Cancel</button><button type="submit" class="pt-btn primary"' + (S.busy ? ' disabled' : '') + '>' + (S.busy ? 'Sending…' : 'Send request') + '</button></div></form>';
    } else if (S.modal === 'alert') {
      var at = BY[S.al.slug] || t;
      b = '<form id="ptAlertForm" novalidate><h2>Set a price alert</h2><p class="sub">Choose your condition. We check every new price and email you when it is met.</p>' +
        '<div class="pt-al-two"><div><label for="pt-tracker">Commodity</label><select id="pt-tracker" name="tracker_id">' + pool([S.sel, at.slug]).map(function (x) { return '<option value="' + x.id + '"' + (x.slug === at.slug ? ' selected' : '') + '>' + esc(short(x.name, 60)) + '</option>'; }).join('') + '</select></div>' +
        '<div><label for="pt-aregion">Region</label><select id="pt-aregion" name="region">' + alRegionOptions(at) + '</select></div></div>' +
        '<label>Alert me when</label><div class="pt-seg" role="radiogroup">' +
        [['down', '▼ Price goes down'], ['up', '▲ Price goes up'], ['any', 'Every update']].map(function (o) {
          return '<label class="' + (S.al.dir === o[0] ? 'on ' + o[0] : '') + '"><input type="radio" name="direction" value="' + o[0] + '"' + (S.al.dir === o[0] ? ' checked' : '') + '>' + o[1] + '</label>';
        }).join('') + '</div>' +
        '<div id="ptAlDyn">' + alertDyn() + '</div>' +
        field('pt-full_name', 'Full name', 'text', L.name, 'name') + field('pt-work_email', 'Work email', 'email', L.email, 'email') + field('pt-company', 'Company', 'text', L.company, 'organization') +
        '<div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>' +
        CAPTCHA_HTML + '<div id="ptErr"></div><div class="row"><button type="button" class="pt-btn ghost" data-act="close">Cancel</button><button type="submit" class="pt-btn primary"' + (S.busy ? ' disabled' : '') + '>' + (S.busy ? 'Saving…' : 'Create alert') + '</button></div></form>';
    } else if (S.modal === 'sample') {
      var R = S.req || { name: '', kind: 'report' };
      var what = R.kind === 'report' ? esc(t.name) + ' prices for all regions and countries'
        : esc(t.name) + ' prices for ' + esc(R.name) + (R.kind === 'country' && R.region ? ' (' + esc(R.region) + ')' : '');
      b = '<form id="ptSampleForm" novalidate><h2>' + (R.kind === 'report' ? 'Request a free sample' : 'Get ' + esc(R.name) + ' prices') + '</h2>' +
        '<p class="sub">' + what + ' are available in the full report. Share your details and our team will send you a free sample.</p>' +
        field('pt-full_name', 'Full name', 'text', L.name, 'name') + field('pt-work_email', 'Work email', 'email', L.email, 'email') + field('pt-company', 'Company', 'text', L.company, 'organization') +
        '<div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>' +
        '<label class="chk"><input type="checkbox" name="consent" value="1" required> I agree that Epignosis Insights may contact me about this price tracker and related research.</label>' +
        CAPTCHA_HTML + '<div id="ptErr"></div><div class="row"><button type="button" class="pt-btn ghost" data-act="close">Cancel</button><button type="submit" class="pt-btn primary">' + (R.kind === 'report' ? 'Request sample' : 'Request prices') + '</button></div></form>';
    } else if (S.modal === 'sampleok') {
      b = '<div class="pt-ok"><div class="big">✓</div><h2>Request received</h2><p class="sub">' + esc(S.msg) + '</p><div class="row" style="justify-content:center"><button type="button" class="pt-btn primary" data-act="close">Done</button></div></div>';
    } else if (S.modal === 'alertok') {
      b = '<div class="pt-ok"><div class="big">✓</div><h2>Alert created</h2><p class="sub">' + esc(S.msg) + '</p><div class="row" style="justify-content:center"><button type="button" class="pt-btn primary" data-act="close">Done</button></div></div>';
    }
    host.innerHTML = '<div class="pt-scrim" data-act="scrim"><div class="pt-modal" role="dialog" aria-modal="true">' + b + '</div></div>';
    S.captchaId = undefined; renderCaptcha(0);
    var f = host.querySelector('input:not([type=hidden]):not([name=website]), select'); if (f) f.focus();
  }
  function post(url, body) {
    var tok = document.querySelector('meta[name="csrf-token"]');
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': tok ? tok.content : '', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, body: j }; }); });
  }
  function showErr(res) {
    resetCaptcha();
    var msgs = res.body && res.body.errors ? Object.keys(res.body.errors).map(function (k) { return res.body.errors[k][0]; })
      : [res.status === 429 ? 'Too many attempts. Please wait a minute and try again.' : (res.body && res.body.message) || 'Something went wrong. Please try again.'];
    var e = $('ptErr'); if (e) e.innerHTML = '<div class="pt-err">' + msgs.map(esc).join('<br>') + '</div>';
  }
  function formData(form) { var o = {}; new FormData(form).forEach(function (v, k) { o[k] = v; }); return o; }
  function toast(msg) { var h = $('ptToast'); h.innerHTML = '<div class="pt-toast">' + esc(msg) + '</div>'; clearTimeout(toast.t); toast.t = setTimeout(function () { h.innerHTML = ''; }, 3200); }

  // ---------- render ----------
  function renderMain() {
    $('ptMain').innerHTML = S.view === 'compare' && HUB ? compare() : single();
    if (S.view === 'compare' && HUB) drawCompare(); else drawSingle();
  }
  function renderAll() { renderTicker(); renderCats(); renderList(); renderMain(); renderModal(); }

  function select(slug, push) {
    if (!BY[slug] || BY[slug].light) {
      // Not loaded in full yet: fetch it, then show it. If that fails, open its page instead.
      S.loading = slug; renderList();
      return full(slug).then(function () { if (S.loading !== slug) return; S.loading = null; select(slug, push); })
        .catch(function () { S.loading = null; location.href = P.base_url + '/' + slug; });
    }
    S.loading = null;
    S.sel = slug; S.reg = 0; S.view = 'single'; S.copied = false; S.rows = 12; if (!hasWeekly(BY[slug].series[0])) S.freq = 'monthly';
    renderList(); renderMain();
    if (HUB && push) {
      try { history.pushState({ slug: slug }, '', P.base_url + '/' + slug); } catch (x) { /* address bar not available */ }
      document.title = BY[slug].name + ' Price Tracker: Monthly Prices, Trend & Forecast | Epignosis Insights';
    }
    if (HUB && window.innerWidth < 1000) $('ptMain').scrollIntoView({ behavior: 'smooth' });
  }

  app.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]'); if (!b || !app.contains(b)) return;
    var a = b.dataset.act, v = b.dataset.v;
    if (a === 'scrim' && e.target !== b) return;
    if (a === 'sel') { e.preventDefault(); return select(v, true); }
    if (a === 'cat') { S.cat = v; renderCats(); return loadList(false); }
    if (a === 'listmore' || a === 'listretry') return loadList(a === 'listmore' && LIST.length > 0);
    if (a === 'reg') { S.reg = +v; S.copied = false; return renderMain(); }
    if (a === 'range') { if (S.view === 'single' && view(series(BY[S.sel])).weekly) S.rangeW = +v; else S.range = +v; return renderMain(); }
    if (a === 'freq') { S.freq = v; S.rows = 12; S.copied = false; return renderMain(); }
    if (a === 'view') {
      if (v !== 'compare') { S.view = v; renderList(); return renderMain(); }
      // Compare needs the full history of each chosen commodity
      b.disabled = true;
      return fullAll(S.cmp).then(function () { S.view = 'compare'; renderList(); renderMain(); })
        .catch(function () { b.disabled = false; S.cmp = S.cmp.filter(function (sl) { return BY[sl] && !BY[sl].light; }); S.view = 'compare'; renderList(); renderMain(); });
    }
    if (a === 'more') { S.rows = 0; return renderMain(); }
    if (a === 'cmp') {
      var k = S.cmp.indexOf(v);
      if (k >= 0) { S.cmp.splice(k, 1); return renderMain(); }
      if (S.cmp.length >= 4) return;
      b.disabled = true;
      return full(v).then(function () { if (S.cmp.indexOf(v) < 0 && S.cmp.length < 4) S.cmp.push(v); renderMain(); }).catch(function () { b.disabled = false; });
    }
    if (a === 'alert') return openAlert();
    if (a === 'alq') { S.al.value = +v; return alRefresh(true); }
    if (a === 'unlock') { loadCaptchaScript(); S.modal = a; return renderModal(); }
    if (a === 'close' || a === 'scrim') { S.modal = null; return renderModal(); }
    if (a === 'copy') return copyCsv();
    if (a === 'country' || a === 'region-sample') return openPriceRequest(v, a === 'country' ? 'country' : 'region');
    if (a === 'sample') {
      var t = BY[S.sel], label = t.report_name || (t.name + ' Price Tracker');
      if (typeof window.openRequestModal === 'function') return window.openRequestModal('Request Sample', label);
      return openPriceRequest('', 'report');
    }
  });
  app.addEventListener('submit', function (e) {
    e.preventDefault();
    if (S.busy) return;
    var form = e.target, d = formData(form), t = BY[S.sel];
    if (CAPTCHA_KEY && /^pt(Unlock|Alert|Sample)Form$/.test(form.id)) {
      d['g-recaptcha-response'] = captchaToken();
      if (!d['g-recaptcha-response']) { $('ptErr').innerHTML = '<div class="pt-err">Please tick "I\'m not a robot".</div>'; return; }
    }
    if (form.id === 'ptUnlockForm') {
      d.consent = form.querySelector('[name=consent]').checked ? 1 : 0;
      d.tracker_id = t.id; d.region = series(t).key;
      S.busy = true; form.querySelector('[type=submit]').disabled = true;
      post(P.endpoints.unlock, d).then(function (res) {
        S.busy = false;
        if (res.status >= 200 && res.status < 300) {
          S.msg = res.body.message || 'Thank you. Our team will email you the latest price and forecast within one business day.';
          P.lead = { name: d.full_name, email: d.work_email, company: d.company }; S.modal = 'sampleok'; renderModal();
        }
        else { form.querySelector('[type=submit]').disabled = false; showErr(res); }
      }).catch(function () { S.busy = false; form.querySelector('[type=submit]').disabled = false; showErr({ status: 0, body: {} }); });
    }
    if (form.id === 'ptSampleForm') {
      var R2 = S.req || { name: '', kind: 'report' };
      d.consent = form.querySelector('[name=consent]').checked ? 1 : 0;
      d.tracker_id = t.id; d.kind = R2.kind; d.target = R2.name; d.region = R2.region || '';
      S.busy = true; form.querySelector('[type=submit]').disabled = true;
      post(P.endpoints.sample, d).then(function (res) {
        S.busy = false;
        if (res.status >= 200 && res.status < 300) {
          S.msg = 'Thank you. Our team will send ' + t.name + ' prices' + (R2.name ? ' for ' + R2.name : '') + ' to ' + d.work_email + ' within one business day.';
          P.lead = { name: d.full_name, email: d.work_email, company: d.company }; S.modal = 'sampleok'; renderModal();
        } else { form.querySelector('[type=submit]').disabled = false; showErr(res); }
      }).catch(function () { S.busy = false; form.querySelector('[type=submit]').disabled = false; showErr({ status: 0, body: {} }); });
    }
    if (form.id === 'ptAlertForm') {
      if (d.direction !== 'any' && !(parseFloat(d.value) > 0)) { $('ptErr').innerHTML = '<div class="pt-err">Enter the ' + (d.type === 'pct' ? '%' : 'price') + ' for your alert.</div>'; return; }
      if (d.direction !== 'any' && d.type === 'pct' && parseFloat(d.value) > 100) { $('ptErr').innerHTML = '<div class="pt-err">A % move must be between 0.1 and 100.</div>'; return; }
      S.busy = true; form.querySelector('[type=submit]').disabled = true;
      post(P.endpoints.alert, d).then(function (res) {
        S.busy = false;
        if (res.status >= 200 && res.status < 300) { S.msg = res.body.message || 'Alert created.'; P.lead = { name: d.full_name, email: d.work_email, company: d.company }; S.modal = 'alertok'; renderModal(); }
        else { form.querySelector('[type=submit]').disabled = false; showErr(res); }
      }).catch(function () { S.busy = false; form.querySelector('[type=submit]').disabled = false; showErr({ status: 0, body: {} }); });
    }
  });
  app.addEventListener('change', function (e) {
    var el = e.target;
    if (el.form && el.form.id === 'ptAlertForm') {
      if (el.id === 'pt-tracker') {
        var nt = null; Object.keys(BY).forEach(function (k) { if (String(BY[k].id) === el.value) nt = BY[k]; }); if (!nt) return;
        el.disabled = true;
        return full(nt.slug).then(function (ft) {
          el.disabled = false;
          S.al.slug = ft.slug; S.al.reg = 0; S.al.value = null;
          $('pt-aregion').innerHTML = alRegionOptions(ft); alRefresh(true);
        }).catch(function () { el.disabled = false; el.value = String(BY[S.al.slug].id); });
      }
      if (el.id === 'pt-aregion') { S.al.reg = Math.max(0, seriesIndex(BY[S.al.slug], el.value)); S.al.value = null; return alRefresh(true); }
      if (el.name === 'direction' || el.name === 'type' || el.name === 'basis') {
        var key = { direction: 'dir', type: 'type', basis: 'basis' }[el.name];
        S.al[key] = el.value;
        if (!(key === 'basis' && S.al.type === 'pct' && S.al.dir !== 'any')) S.al.value = null;   // a % carries over between monthly and weekly
        return alRefresh(true);
      }
      return;
    }
    if (el.id !== 'ptCountry') return;
    var t = BY[S.sel], parts = e.target.value.split('|'), key = parts[0], country = parts.slice(1).join('|');
    var i = seriesIndex(t, key);
    if (i >= 0 && t.series[i].country === country) { S.reg = i; S.copied = false; return renderMain(); }
    // Country without data on the website: open the sample form, keep showing the current country
    e.target.value = series(t).key + '|' + (series(t).country || '');
    var reg = (P.regions || []).filter(function (r) { return r.key === key; })[0];
    openPriceRequest(country, 'country', reg ? reg.name : '');
  });
  app.addEventListener('input', function (e) {
    if (e.target.id !== 'pt-value') return;
    S.al.value = e.target.value; alRefresh(false);
    var q = document.querySelectorAll('#ptAlertForm .pt-qk button'); q.forEach(function (b) { b.classList.toggle('on', +b.dataset.v === +e.target.value); });
  });
  var search = $('ptSearch');
  if (search) search.addEventListener('input', function () {
    S.q = this.value.trim();
    if (!PAGED) return renderList();
    clearTimeout(searchTimer); searchTimer = setTimeout(function () { loadList(false); }, 250);
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && S.modal) { S.modal = null; renderModal(); } });
  window.addEventListener('popstate', function () {
    var slug = location.pathname.replace(/\/+$/, '').split('/').pop();
    select(slug && slug !== 'price-tracker' ? slug : (P.selected || T[0].slug), false);
  });
  var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { if (S.view === 'compare' && HUB) drawCompare(); else drawSingle(); }, 150); });

  function copyCsv() {
    var t = BY[S.sel], s = series(t), V = view(s);
    var a = V.pts.filter(function (p) { return p[0] <= V.cur; }), f = P.unlocked ? V.pts.filter(function (p) { return p[0] > V.cur; }) : [];
    var lines = [(V.weekly ? 'Week starting' : 'Month') + ',' + t.name + ' ' + s.name + ' (USD/' + t.unit + '),Change ' + V.per + ' %'];
    var isLocked = !P.unlocked && V.locked.length > 0, firstFree = isLocked ? Math.max(0, a.length - FREE_ROWS) : 0;
    a.forEach(function (p, k) {
      if (k < firstFree) return;
      var g = vGrowth(V, a, k); lines.push(p[0] + ',' + p[1] + ',' + (g === null ? '' : g.toFixed(2)));
    });
    f.forEach(function (p) { lines.push(p[0] + ' (forecast),' + p[1] + ','); });
    var txt = lines.join('\n');
    function done() { S.copied = true; renderMain(); }
    function fb() { try { var ta = document.createElement('textarea'); ta.value = txt; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); } catch (x) {} done(); }
    try { navigator.clipboard.writeText(txt).then(done).catch(fb); } catch (x) { fb(); }
  }

  renderAll();
})();
