/* Epignosis Capacity Atlas: map and charts on the public pages.
   The server sends only the free view: a locked figure arrives as null and a locked plant arrives with its
   country and a rounded location only, so nothing here can reveal the hidden data. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var X = 'XX.X';
  var LOCK = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
  var STATUS = { 'Operating': 'var(--ca-op)', 'Under construction': 'var(--ca-uc)', 'Planned': 'var(--ca-pl)', 'Idle': 'var(--ca-cl)', 'Closed': 'var(--ca-cl)' };
  var HATCH = '<defs><pattern id="caH" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="var(--td-pan)"/><line x1="0" y1="0" x2="0" y2="8" stroke="var(--td-lock)" stroke-width="4"/></pattern></defs>';

  // ---------- world map (Equal Earth projection; land outline in capacity-world.js) ----------
  var A1 = 1.340264, A2 = -0.081106, A3 = 0.000893, A4 = 0.003796, M = Math.sqrt(3) / 2;
  function proj(lon, lat) {
    var l = lon * Math.PI / 180, th = Math.asin(M * Math.sin(lat * Math.PI / 180)), t2 = th * th, t6 = t2 * t2 * t2;
    var x = l * Math.cos(th) / (M * (A1 + 3 * A2 * t2 + t6 * (7 * A3 + 9 * A4 * t2))), y = th * (A1 + A2 * t2 + t6 * (A3 + A4 * t2));
    return [WORLD.tx + WORLD.scale * x, WORLD.ty - WORLD.scale * y];
  }
  /** Draws dots on the map. points: {lat, lon, open, r (0..1), color}; info(p) gives the tooltip HTML. */
  function drawMap(points, info, onPick) {
    var svg = $('caMapSvg'), box = $('caMap'), tip = $('caTip');
    if (!svg || !window.WORLD) return;
    var top = proj(0, 84)[1] - 6, bot = proj(0, -57)[1] + 6;
    var order = points.map(function (p, i) { return i; }).sort(function (a, b) { return (points[a].open - points[b].open) || ((points[b].r || 0) - (points[a].r || 0)); });
    var dots = order.map(function (i) {
      var p = points[i], xy = proj(p.lon, p.lat);
      if (!p.open) return '<circle class="dot" data-i="' + i + '" tabindex="0" cx="' + xy[0].toFixed(1) + '" cy="' + xy[1].toFixed(1) + '" r="4.5" fill="var(--td-lock)" stroke="var(--td-muted)" stroke-width="1"/>';
      var r = 5 + 15 * (p.r || 0);
      return '<circle class="dot" data-i="' + i + '" tabindex="0" cx="' + xy[0].toFixed(1) + '" cy="' + xy[1].toFixed(1) + '" r="' + r.toFixed(1) + '" fill="' + (p.color || 'var(--ca-op)') + '" fill-opacity=".8" stroke="#fff" stroke-width="1.5"' + (p.future ? ' stroke-dasharray="3 2"' : '') + '/>';
    }).join('');
    svg.setAttribute('viewBox', '0 ' + top.toFixed(0) + ' ' + WORLD.W + ' ' + (bot - top).toFixed(0));
    svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
    svg.innerHTML = '<path d="' + WORLD.land + '" fill="var(--ca-land)" stroke="var(--ca-coast)" stroke-width=".6"/>' + dots;
    box.style.aspectRatio = (WORLD.W / (bot - top)).toFixed(3);
    var show = function (el) {
      var p = points[+el.dataset.i], b = box.getBoundingClientRect(), r = el.getBoundingClientRect();
      tip.innerHTML = info(p); tip.hidden = false;
      var x = r.left + r.width / 2 - b.left, y = r.top - b.top;
      tip.style.left = Math.min(b.width - 250, Math.max(6, x - 120)) + 'px';
      tip.style.top = (y > 120 ? y - tip.offsetHeight - 8 : y + r.height + 8) + 'px';
      el.setAttribute('stroke-width', '3');
    };
    var hide = function (el) { tip.hidden = true; el.setAttribute('stroke-width', points[+el.dataset.i].open ? '1.5' : '1'); };
    Array.prototype.forEach.call(svg.querySelectorAll('.dot'), function (el) {
      el.addEventListener('mouseenter', function () { show(el); });
      el.addEventListener('mouseleave', function () { hide(el); });
      el.addEventListener('focus', function () { show(el); });
      el.addEventListener('blur', function () { hide(el); });
      if (onPick) {
        el.addEventListener('click', function () { onPick(points[+el.dataset.i]); });
        el.addEventListener('keydown', function (e) { if (e.key === 'Enter') onPick(points[+el.dataset.i]); });
      }
    });
  }

  // ======================= hub page =======================
  var hub = $('caHubData');
  if (hub) {
    var H = JSON.parse(hub.textContent), COLORS = ['#0783df', '#f59e0b', '#0ea5a4', '#8b5cf6', '#ef4444', '#16a34a', '#ec4899', '#64748b'];
    var pts = H.map.map(function (p) { return { lat: p.lat, lon: p.lon, open: p.open, r: p.r, country: p.country, name: p.name, company: p.company, p: p.p, color: COLORS[p.p % COLORS.length] }; });
    drawMap(pts, function (p) {
      var prod = H.products[p.p] || {};
      return p.open ? '<b>' + esc(p.name) + '</b><span>' + esc(p.company) + ' · ' + esc(p.country) + '</span><br><span>' + esc(prod.name) + '</span>'
        : '<b>Locked plant</b><span>' + esc(prod.name) + ' · ' + esc(p.country) + '</span><br><span>Open the product for details.</span>';
    }, function (p) { var prod = H.products[p.p]; if (prod) location.href = H.base + '/' + prod.slug; });
    $('caMapLegend').innerHTML = H.products.map(function (p, i) { return '<span><i class="ca-legend-dot" style="background:' + COLORS[i % COLORS.length] + '"></i>' + esc(p.short) + '</span>'; }).join('') +
      '<span><i class="ca-legend-dot" style="background:var(--td-lock);border:1px solid var(--td-muted)"></i>Locked plant</span>';
    return;
  }

  // ======================= product page =======================
  var node = $('caData');
  if (!node) return;
  var D = JSON.parse(node.textContent), P = D.product, Y = D.years, L = D.last, E = Y.length - 1, STEP = D.step;
  var dec = P.decimals || 0;
  var num = function (v) { return Number(v).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec }); };
  var S = { region: 'All', rows: 12 };

  function kpis() {
    $('caKpis').innerHTML = D.kpis.map(function (k) {
      return k.value !== null
        ? '<div class="ca-kpi"><small>' + esc(k.label) + '</small><strong class="td-num">' + esc(k.value) + '</strong><em>' + esc(k.sub) + '</em></div>'
        : '<div class="ca-kpi"><small>' + esc(k.label) + '</small><strong class="ca-x">' + LOCK.replace('<svg', '<svg width="12" height="12"') + ' ' + X + '</strong><em>' + esc(k.sub) + '</em></div>';
    }).join('');
  }

  function regions() {
    $('caRegions').innerHTML = D.regions.map(function (r) {
      return r.cap !== null
        ? '<div class="ca-reg"><span>' + esc(r.name) + ' <small>· ' + r.plants + ' plants</small></span><b class="td-num">' + num(r.cap) + '</b><div class="tr"><i style="width:' + r.w + '%"></i></div></div>'
        : '<div class="ca-reg"><span>' + esc(r.name) + ' <small>· ' + r.plants + ' plants</small></span><b class="ca-x">' + X + '</b><div class="tr ca-hatch"></div></div>';
    }).join('');
  }

  function plantInfo(p) {
    return p.open
      ? '<b>' + esc(p.name) + '</b><span>' + esc(p.company) + ' · ' + esc(p.city ? p.city + ', ' : '') + esc(p.country) + '</span><br><span>' + esc(p.status) + (p.start ? ', since ' + p.start : '') + '</span><br>Capacity ' + Y[L] + ': <b style="display:inline">' + (p.cap_l ? num(p.cap_l) : '—') + '</b> · ' + Y[E] + ': <b style="display:inline">' + num(p.cap_e) + '</b> ' + esc(P.unit)
      : '<b>Locked plant</b><span>' + esc(p.country) + '</span><br><span>Name, owner, exact site, status and capacity come with the full data.</span>';
  }
  function pick(p) {
    $('caPick').innerHTML = p.open
      ? '<div class="card"><b>' + esc(p.name) + '</b><br>' + esc(p.company) + ' · ' + esc(p.city ? p.city + ', ' : '') + esc(p.country) + '<br><span class="ca-status"><i style="background:' + (STATUS[p.status] || 'var(--ca-cl)') + '"></i>' + esc(p.status) + '</span>' + (p.start ? ' · since ' + p.start : '') +
        '<br>Capacity ' + Y[L] + ': <b>' + (p.cap_l ? num(p.cap_l) : '—') + '</b> · ' + Y[E] + ': <b>' + num(p.cap_e) + '</b> ' + esc(P.unit) +
        (p.prod_l !== null ? '<br>Utilisation ' + Y[L] + ': <b>' + (p.cap_l ? Math.round(p.prod_l / p.cap_l * 100) + '%' : '—') + '</b>' : '') + '</div>'
      : '<div class="card"><span class="ca-lock">' + LOCK + ' Locked plant</span> in ' + esc(p.country) + '<br>Name, owner, exact site, status and capacity come with the full data.<br><button type="button" class="td-btn" data-open style="margin-top:8px;min-height:36px;padding:6px 14px">Unlock this plant</button></div>';
  }
  function map() {
    drawMap(D.plants.map(function (p) { return Object.assign({}, p, { color: STATUS[p.status] }); }), plantInfo, pick);
    var used = {};
    D.plants.forEach(function (p) { if (p.open) used[p.status] = true; });
    $('caMapLegend').innerHTML = Object.keys(STATUS).filter(function (k) { return used[k]; }).map(function (k) { return '<span><i class="ca-legend-dot" style="background:' + STATUS[k] + '"></i>' + k + '</span>'; }).join('') +
      '<span><i class="ca-legend-dot" style="background:var(--td-lock);border:1px solid var(--td-muted)"></i>Locked plant</span>';
  }

  var draws = {};
  draws.caTrend = function () {
    var s = $('caTrendSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var n = Y.length, cap = D.trend.cap, prod = D.trend.prod, mx = D.trend.max;
    var Lm = 56, R = 10, T = 26, B = 28, iw = W - Lm - R, ih = H - T - B;
    var y = function (v) { return T + ih * (1 - v / mx); }, bw = Math.min(46, iw / n * .62), cx = function (i) { return Lm + iw * (i + .5) / n; };
    var g = HATCH;
    if (L < n - 1) g += '<rect x="' + (Lm + iw * (L + 1) / n) + '" y="' + T + '" width="' + (iw * (n - L - 1) / n) + '" height="' + ih + '" fill="var(--td-pan)" opacity=".7"/><text x="' + (Lm + iw * (L + 1) / n + 6) + '" y="' + (T + 12) + '">forecast</text>';
    for (var k = 0; k <= 4; k++) { var v = mx * k / 4; g += '<line x1="' + Lm + '" x2="' + (Lm + iw) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="var(--td-line)"/><text x="' + (Lm - 6) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + num(Math.round(v)) + '</text>'; }
    Y.forEach(function (yr, i) {
      if (cap[i] !== null) {
        g += '<rect x="' + (cx(i) - bw / 2) + '" y="' + y(cap[i]) + '" width="' + bw + '" height="' + (y(0) - y(cap[i])) + '" rx="4" fill="#cfe6fa"><title>Capacity ' + yr + ': ' + num(cap[i]) + '</title></rect>';
        if (prod[i] !== null) g += '<circle cx="' + cx(i) + '" cy="' + y(prod[i]) + '" r="6" fill="#0783df" stroke="var(--td-card)" stroke-width="2"><title>Production ' + yr + ': ' + num(prod[i]) + '</title></circle>';
        g += '<text x="' + cx(i) + '" y="' + (y(cap[i]) - 8) + '" text-anchor="middle" style="fill:var(--td-ink);font-weight:700">' + num(cap[i]) + '</text>';
      } else {
        var h = ih * .55;
        g += '<rect x="' + (cx(i) - bw / 2) + '" y="' + (T + ih - h) + '" width="' + bw + '" height="' + h + '" rx="4" fill="url(#caH)" opacity=".85"/>' + (iw / n > 34 ? '<text x="' + cx(i) + '" y="' + (T + ih - h - 8) + '" text-anchor="middle">XX</text>' : '');
      }
      g += '<text x="' + cx(i) + '" y="' + (H - 8) + '" text-anchor="middle">' + yr + '</text>';
    });
    s.innerHTML = g;
  };

  draws.caWf = function () {
    var s = $('caWfSvg'), W = s.clientWidth, H = s.clientHeight; if (!W) return;
    var br = D.bridge, n = br.length, a = br[0].value, b = br[n - 1].value;
    var Lm = 10, R = 10, T = 28, B = 44, iw = W - Lm - R, ih = H - T - B;
    var mx = Math.max(a || 0, b || 0) * 1.12 || 1, y = function (v) { return T + ih * (1 - v / mx); }, bw = Math.min(70, iw / n * .6), cx = function (i) { return Lm + iw * (i + .5) / n; };
    var lo = Math.min(a, b) * .96, hi = Math.max(a, b) * 1.02, g = HATCH;
    br.forEach(function (it, i) {
      if (it.value !== null) {
        g += '<rect x="' + (cx(i) - bw / 2) + '" y="' + y(it.value) + '" width="' + bw + '" height="' + (y(0) - y(it.value)) + '" rx="5" fill="#0783df"/><text x="' + cx(i) + '" y="' + (y(it.value) - 8) + '" text-anchor="middle" style="fill:var(--td-ink);font-weight:700">' + num(it.value) + '</text>';
      } else {
        var t = y(hi), h = y(lo) - y(hi);
        g += '<rect x="' + (cx(i) - bw / 2) + '" y="' + t + '" width="' + bw + '" height="' + h + '" rx="5" fill="url(#caH)" opacity=".85"/><text x="' + cx(i) + '" y="' + (t - 8) + '" text-anchor="middle">' + (it.kind === 'step' ? '± XX' : 'XX') + '</text>';
      }
      var words = it.label.split(' '), half = Math.ceil(words.length / 2);
      g += '<text x="' + cx(i) + '" y="' + (H - 24) + '" text-anchor="middle" style="fill:var(--td-ink)">' + esc(words.slice(0, half).join(' ')) + '</text><text x="' + cx(i) + '" y="' + (H - 8) + '" text-anchor="middle" style="fill:var(--td-ink)">' + esc(words.slice(half).join(' ')) + '</text>';
    });
    var d = D.bridge_change;
    if (d !== null && a) g += '<text x="' + (W - 4) + '" y="16" text-anchor="end" style="fill:' + (d >= 0 ? 'var(--td-up)' : 'var(--td-down)') + ';font-weight:700">' + (d >= 0 ? '+' : '−') + num(Math.abs(d)) + ' (' + (d / a * 100).toFixed(1) + '%)</text>';
    s.innerHTML = g;
  };

  function bars(el, rows, lockedName) {
    $(el).innerHTML = rows.length ? rows.map(function (r, i) {
      var nm = r.name !== null ? esc(r.name) : '<span class="ca-lock">' + LOCK + ' ' + lockedName + '</span>';
      return r.cap !== null
        ? '<div class="ca-bar"><span class="n">' + (i + 1) + '</span><span>' + nm + '<small>' + esc(r.sub) + '</small></span><div class="tr"><i style="width:' + r.w + '%"></i></div><span class="v">' + num(r.cap) + '<small>' + r.share.toFixed(1) + '%</small></span></div>'
        : '<div class="ca-bar"><span class="n">' + (i + 1) + '</span><span>' + nm + '<small>' + esc(r.sub) + '</small></span><div class="tr ca-hatch"></div><span class="v ca-x">' + X + '</span></div>';
    }).join('') : '<p class="ca-hint">No capacity in ' + Y[L] + '.</p>';
  }

  function heat() {
    if (!D.heat.length || D.heat.every(function (r) { return r.cells.every(function (c) { return c.none; }); })) return;
    var rows = D.heat.map(function (r) {
      return '<tr><th>' + esc(r.name) + '</th>' + r.cells.map(function (c, i) {
        var f = i > L ? ' f' : '';
        if (c.none) return '<td class="' + f + '" style="background:var(--td-pan)">–</td>';
        if (c.v === null) return '<td class="ca-hatch' + f + '"></td>';
        var u = c.v / 100, t = Math.max(0, Math.min(1, (u - .5) / .5)), dark = t > .55;
        return '<td class="' + f + '" style="background:rgba(7,131,223,' + (.12 + .85 * t).toFixed(2) + ');color:' + (dark ? '#fff' : 'var(--td-ink)') + '" title="' + esc(r.name) + ' ' + Y[i] + ': ' + c.v.toFixed(1) + '%">' + Math.round(c.v) + '%</td>';
      }).join('') + '</tr>';
    }).join('');
    $('caHeat').innerHTML = '<table><thead><tr><th></th>' + Y.map(function (y) { return '<th>' + y + '</th>'; }).join('') + '</tr></thead><tbody>' + rows + '</tbody></table>';
  }

  function pipe() {
    var COL = { 'New plant': 'var(--td-up)', 'Expansion': 'var(--ca-op)', 'Debottlenecking': 'var(--ca-pl)', 'Conversion': 'var(--ca-uc)', 'Closure': 'var(--td-down)' };
    var items = D.pipeline.items, more = D.pipeline.total - items.length;
    $('caPipe').innerHTML = (items.length ? items.map(function (x) {
      if (!x.open) return '<div class="ca-ev"><span class="yr">' + x.year + '</span><span class="dot" style="background:var(--td-lock)"></span><span><span class="ca-lock">' + LOCK + ' Locked project</span><small>' + esc(x.country) + '</small></span><span class="v ca-x">± ' + X + '</span></div>';
      var who = x.plant ? '<b>' + esc(x.plant) + '</b>' : '<span class="ca-lock">' + LOCK + ' Locked plant</span>';
      return '<div class="ca-ev"><span class="yr">' + x.year + '</span><span class="dot" style="background:' + (COL[x.type] || 'var(--ca-op)') + '"></span><span>' + who + ' · ' + esc(x.type.toLowerCase()) + '<small>' + esc(x.city ? x.city + ', ' : '') + esc(x.country) + ' · ' + esc(x.status) + '</small></span><span class="v" style="color:' + (x.change >= 0 ? 'var(--td-up)' : 'var(--td-down)') + '">' + (x.change >= 0 ? '+' : '−') + num(Math.abs(x.change)) + '</span></div>';
    }).join('') : '<p class="ca-hint">No projects in this period.</p>') +
      '<p style="margin:12px 0 0;display:flex;gap:12px;align-items:center;flex-wrap:wrap"><button type="button" class="td-btn ghost" data-open>Unlock the full pipeline</button>' + (more > 0 ? '<span class="ca-x" style="font-size:13px;letter-spacing:0">+ ' + more + ' more projects</span>' : '') + '</p>';
  }

  function table() {
    var sel = $('caRegionSel');
    if (!sel.options.length) {
      sel.innerHTML = '<option>All</option>' + D.regions.map(function (r) { return '<option>' + esc(r.name) + '</option>'; }).join('');
      sel.value = S.region;
    }
    var rows = D.plants.filter(function (p) { return S.region === 'All' || p.region === S.region; });
    var shown = rows.slice(0, S.rows);
    var th = '<thead><tr><th>#</th><th>Plant</th><th>Company</th><th>Location</th><th>Status</th><th class="r">Start</th><th class="r">Capacity ' + Y[L] + '</th><th class="r">Capacity ' + Y[E] + '</th><th class="r">Production ' + Y[L] + '</th><th class="r">Utilisation</th></tr></thead>';
    var body = shown.map(function (p) {
      return p.open
        ? '<tr class="open"><td>' + p.rank + '</td><td><b>' + esc(p.name) + '</b></td><td>' + esc(p.company) + '</td><td>' + esc(p.city ? p.city + ', ' : '') + esc(p.country) + '</td><td><span class="ca-status"><i style="background:' + (STATUS[p.status] || 'var(--ca-cl)') + '"></i>' + esc(p.status) + '</span></td><td class="r">' + (p.start || '—') + '</td><td class="r td-num">' + (p.cap_l ? num(p.cap_l) : '—') + '</td><td class="r td-num">' + num(p.cap_e) + '</td><td class="r td-num">' + (p.prod_l ? num(p.prod_l) : '—') + '</td><td class="r td-num">' + (p.cap_l && p.prod_l !== null ? Math.round(p.prod_l / p.cap_l * 100) + '%' : '—') + '</td></tr>'
        : '<tr class="ca-locked"><td>' + p.rank + '</td><td><span class="ca-lock">' + LOCK + ' Locked plant</span></td><td class="ca-x">XXXX</td><td>' + esc(p.country) + '</td><td class="ca-x">XXXX</td><td class="r ca-x">XXXX</td><td class="r ca-x">' + X + '</td><td class="r ca-x">' + X + '</td><td class="r ca-x">' + X + '</td><td class="r ca-x">XX%</td></tr>';
    }).join('');
    $('caTbl').innerHTML = th + '<tbody>' + body + '</tbody>';
    var more = rows.length - shown.length;
    $('caTblLede').textContent = rows.length + ' plants' + (S.region === 'All' ? '' : ' in ' + S.region) + ', largest first. Capacity and production in ' + P.unit + '.';
    var mb = $('caMore');
    if (!mb) {
      mb = document.createElement('button'); mb.id = 'caMore'; mb.type = 'button'; mb.className = 'td-btn ghost ca-more';
      $('caTbl').parentNode.after(mb);
      mb.addEventListener('click', function () { S.rows += 12; table(); });
    }
    mb.hidden = more <= 0; mb.textContent = 'Show ' + Math.min(12, more) + ' more plants';
  }

  // ---------- request form ----------
  var CAPTCHA_KEY = D.recaptcha_site_key || '', captchaId;
  function loadCaptcha() {
    if (!CAPTCHA_KEY) return;
    var render = function () { if (window.grecaptcha && window.grecaptcha.render && $('caCaptcha')) { try { captchaId = window.grecaptcha.render('caCaptcha', { sitekey: CAPTCHA_KEY }); } catch (x) { /* already rendered */ } } else setTimeout(render, 300); };
    if (!document.getElementById('recaptcha-script')) { var sc = document.createElement('script'); sc.id = 'recaptcha-script'; sc.src = 'https://www.google.com/recaptcha/api.js'; sc.async = true; sc.defer = true; document.head.appendChild(sc); }
    render();
  }
  function openForm() {
    $('tdModal').innerHTML = '<div class="td-overlay" id="tdOv"><div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="caMT">' +
      '<div class="td-mhead"><h3 id="caMT">Request full capacity data</h3><p>' + esc(P.name) + ': every plant, owner, location, capacity and production, and the Excel data. An analyst will contact you within one business day.</p><button type="button" class="x" aria-label="Close" data-close>&times;</button></div>' +
      '<form class="td-form" id="caForm" novalidate>' +
      '<label class="td-f">Full name *<input name="full_name" required maxlength="255" autocomplete="name"></label>' +
      '<label class="td-f">Work email *<input name="work_email" type="email" required maxlength="255" autocomplete="email"></label>' +
      '<label class="td-f">Company *<input name="company" required maxlength="255" autocomplete="organization"></label>' +
      '<label class="td-f">Phone *<input name="phone" type="tel" required maxlength="40" autocomplete="tel"></label>' +
      '<label class="td-f">Country *<input name="country" required maxlength="100" autocomplete="country-name"></label>' +
      '<label class="td-f">Select subject *<select name="subject">' + D.subjects.map(function (s) { return '<option>' + esc(s) + '</option>'; }).join('') + '</select></label>' +
      '<label class="td-f w">Specific requirement *<textarea name="requirement" required maxlength="3000" placeholder="Products, regions, companies or years you need, and how you will use the data"></textarea></label>' +
      '<input class="td-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">' +
      (CAPTCHA_KEY ? '<div class="td-f w"><div id="caCaptcha"></div></div>' : '') +
      '<label class="td-chk"><input type="checkbox" name="consent" value="1"> I agree that Epignosis Insights may contact me about this request.</label>' +
      '<p class="td-err" id="caErr" role="alert"></p>' +
      '<div class="td-acts"><button type="button" class="td-btn ghost" data-close>Cancel</button><button type="submit" class="td-btn" id="caGo">Request data</button></div>' +
      '</form></div></div>';
    loadCaptcha();
    setTimeout(function () { var f = document.querySelector('#caForm input[name=full_name]'); if (f) f.focus(); }, 30);
    $('caForm').addEventListener('submit', send);
  }
  function closeForm() { $('tdModal').innerHTML = ''; }
  function send(e) {
    e.preventDefault();
    var f = e.target, err = $('caErr'), v = function (n) { return (f.elements[n].value || '').trim(); };
    if (!v('full_name') || !v('company') || !v('phone') || !v('country') || !v('requirement')) { err.textContent = 'Please fill in every field marked *.'; return; }
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v('work_email'))) { err.textContent = 'Please enter a valid work email.'; return; }
    if (!f.elements.consent.checked) { err.textContent = 'Please tick the box so our team can contact you.'; return; }
    var body = { full_name: v('full_name'), work_email: v('work_email'), company: v('company'), phone: v('phone'), country: v('country'),
      subject: v('subject'), requirement: v('requirement'), consent: 1, website: v('website'), product_id: P.id };
    if (CAPTCHA_KEY) { try { body['g-recaptcha-response'] = window.grecaptcha ? window.grecaptcha.getResponse(captchaId) : ''; } catch (x) { body['g-recaptcha-response'] = ''; } }
    err.textContent = ''; var go = $('caGo'); go.disabled = true; go.textContent = 'Sending…';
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
        document.querySelector('.td-modal').innerHTML = '<div class="td-done"><h3>Request Submitted Successfully!</h3><p>' + esc(res.j.message || 'Thank you. Our team will contact you within one business day.') + '</p><p style="margin-top:16px"><button type="button" class="td-btn" data-close>Back to the data</button></p></div>';
      })
      .catch(function () { err.textContent = 'Your request could not be sent. Please check your connection and try again.'; go.disabled = false; go.textContent = 'Request data'; });
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-open]')) { e.preventDefault(); openForm(); }
    else if (e.target.closest('[data-close]') || e.target.id === 'tdOv') closeForm();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && $('tdOv')) closeForm(); });
  $('caRegionSel').addEventListener('change', function (e) { S.region = e.target.value; S.rows = 12; table(); });

  kpis(); regions(); map();
  bars('caCty', D.countries, 'Locked country');
  bars('caCo', D.companies, 'Locked company');
  heat(); pipe(); table();
  Object.keys(draws).forEach(function (k) { draws[k](); });
  if (window.ResizeObserver) {
    var ro = new ResizeObserver(function (es) { es.forEach(function (x) { var f = draws[x.target.id]; if (f) f(); }); });
    Object.keys(draws).forEach(function (k) { ro.observe($(k)); });
  }
})();
