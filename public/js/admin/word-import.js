/* Word import for admin forms (reports, blogs, press releases).
   Reads a .docx in the browser, shows what it found, and fills the form on the page. Nothing is saved
   until the admin clicks the form's own Save/Update button.

   One engine, many pages: each page picks a PROFILE (below) that says which document value goes into
   which form field. To support a new page, add a profile and include the Blade partial
   admin/partials/word-import with that profile name.

   Needs public/js/vendor/mammoth.browser.min.js and window.WORD_IMPORT (set by the partial). */
(function () {
  'use strict';
  var C = window.WORD_IMPORT || {};
  var $ = function (id) { return document.getElementById(id); };
  if (!$('wiFile')) return;
  var form = $('wiFile').closest('form');
  if (!form) return;

  // ===================================================================================
  // Profiles: [form field name, document value, options]
  // Document values: title, crumb, subtitle, summary, body, toc, faqs, slug, metaTitle, metaDescription,
  // keywords, url, robots, hreflang, og, tw, faqSchema
  // ===================================================================================
  var SEO_FIELDS = [
    ['meta_title', 'metaTitle'], ['meta_description', 'metaDescription'], ['meta_keywords', 'keywords'],
    ['canonical_tag', 'url'], ['meta_robots', 'robots'], ['hreflang_tags', 'hreflang'],
    ['open_graph_tags', 'og'], ['twitter_card_tags', 'tw'], ['schema_tag', 'faqSchema']
  ];
  var BLOG_DETAIL = [['breadcrumb_title', 'title'], ['description', 'body'], ['faqs', 'faqs']].concat(SEO_FIELDS);
  var PRESS_DETAIL = [['page_main_title', 'title'], ['breadcrumb_title', 'title'], ['slug_url', 'slug'], ['content', 'body']].concat(SEO_FIELDS);
  var PROFILES = {
    report: {
      prefix: '/reports/', subtitleInBody: false, faqField: true, toc: true, genTitle: 'report', dataset: true,
      fields: [['title', 'title'], ['page_main_title', 'title'], ['breadcrumb_title', 'crumb'], ['detail_description', 'subtitle'],
        ['description', 'body'], ['table_of_contents', 'toc'], ['faqs', 'faqs'], ['slug_url', 'slug']].concat(SEO_FIELDS, [['schema_tag_2', 'datasetSchema']])
    },
    // blog list record (title, url, short description); on the Add page the details travel along as detail[...]
    blog: { prefix: '/blog/', subtitleInBody: true, faqField: true, fields: [['title', 'title'], ['url', 'slug'], ['description', 'summary']] },
    'blog-create': { prefix: '/blog/', subtitleInBody: true, faqField: true, fields: [['title', 'title'], ['url', 'slug'], ['description', 'summary']], detail: [['title', 'title']].concat(BLOG_DETAIL) },
    'blog-detail': { prefix: '/blog/', subtitleInBody: true, faqField: true, fields: [['title', 'title']].concat(BLOG_DETAIL) },
    press: { prefix: '/press-release/', subtitleInBody: true, faqField: false, fields: [['title', 'title'], ['url', 'slug'], ['description', 'summary']] },
    'press-create': { prefix: '/press-release/', subtitleInBody: true, faqField: false, fields: [['title', 'title'], ['url', 'slug'], ['description', 'summary']], detail: PRESS_DETAIL },
    'press-detail': { prefix: '/press-release/', subtitleInBody: true, faqField: false, fields: PRESS_DETAIL }
  };
  var LABELS = {
    title: 'Title', page_main_title: 'Page main title', breadcrumb_title: 'Breadcrumb title', detail_description: 'Description under the title',
    description: 'Content', content: 'Content', table_of_contents: 'Table of contents', faqs: 'FAQs', slug_url: 'Slug URL', url: 'URL slug',
    meta_title: 'Meta title', meta_description: 'Meta description', meta_keywords: 'Meta keywords', canonical_tag: 'Canonical URL',
    meta_robots: 'Meta robots', hreflang_tags: 'Hreflang tags', open_graph_tags: 'Open Graph tags', twitter_card_tags: 'Twitter card tags',
    schema_tag: 'Schema tag (FAQ schema)', schema_tag_2: 'Schema tag 2 (Dataset schema)'
  };
  var PROFILE = PROFILES[C.profile] || PROFILES.report;
  if (C.profile === 'report') LABELS.title = 'Report title (page H1)';
  if (C.profile === 'report') LABELS.description = 'Section 1. About This Report';
  if (C.profile === 'blog' || C.profile === 'blog-create' || C.profile === 'press' || C.profile === 'press-create') LABELS.description = 'Short description';

  // ===================================================================================
  // Helpers
  // ===================================================================================
  var txt = function (el) { return (el ? el.textContent : '').replace(/\s+/g, ' ').trim(); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var isHead = function (el) { return /^H[1-6]$/.test(el.tagName); };
  var level = function (el) { return +el.tagName.slice(1); };
  var slugify = function (s) {
    return String(s || '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
      .replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120);
  };
  // shorten to max characters, ending on a sentence ("2.32" is not one), else a clause, else a word
  var cut = function (s, max) {
    s = String(s || '').replace(/\s+/g, ' ').trim();
    if (s.length <= max) return s;
    var part = s.slice(0, max + 1), ends = [], re = /[.!?](?=\s+[A-Z("'‘“]|\s*$)/g, m;
    while ((m = re.exec(part))) ends.push(m.index);
    var dot = ends.length ? ends[ends.length - 1] : -1;
    if (dot > max * 0.5) return part.slice(0, dot + 1);
    part = s.slice(0, max);
    var comma = part.lastIndexOf(', ');
    if (comma > max * 0.6) return part.slice(0, comma) + '.';
    return part.slice(0, part.lastIndexOf(' ')).replace(/[,;:\-–]+$/, '') + '.';
  };
  var bare = function (s) { return String(s || '').replace(/^\s*((\d+(\.\d+)*)\.?|[A-Z]\.|[IVXLC]+\.)\s+/, ''); };
  var allOf = function (p, sel) { var t = txt(p), s = [].slice.call(p.querySelectorAll(sel)).map(txt).join(''); return t && s.length >= t.length - 2; };
  var status = function (msg, kind) {
    var el = $('wiStatus');
    el.textContent = msg;
    el.className = 'text-sm mt-3 ' + (kind === 'err' ? 'text-rose-400' : kind === 'ok' ? 'text-emerald-400' : 'text-gray-400');
  };

  // ===================================================================================
  // 1. Read the Word file
  // ===================================================================================
  var DOC = null, ITEM = null, SEO = null;
  function read(file) {
    if (!file) return;
    if (!/\.docx$/i.test(file.name)) { status('Please choose a Word file saved as .docx (not .doc or PDF).', 'err'); return; }
    if (!window.mammoth) { status('The Word reader did not load. Refresh the page and try again.', 'err'); return; }
    status('Reading ' + file.name + '…');
    $('wiReview').innerHTML = '';
    var r = new FileReader();
    r.onload = function () {
      window.mammoth.convertToHtml({ arrayBuffer: r.result }, {
        styleMap: ['p[style-name=\'Title\'] => h1:fresh'],
        convertImage: window.mammoth.images.imgElement(function (img) {
          return img.readAsBase64String().then(function (b64) { return { src: 'data:' + img.contentType + ';base64,' + b64 }; });
        })
      }).then(function (res) {
        try {
          DOC = parseDocument(res.value);
          DOC.fileName = file.name;
          DOC.warnings = res.messages.filter(function (m) { return m.type === 'warning'; }).length;
          choose(0);
        } catch (e) {
          console.error(e);
          status('This document could not be read: ' + e.message, 'err');
        }
      }).catch(function (e) { status('This file could not be opened as a Word document (' + e.message + ').', 'err'); });
    };
    r.onerror = function () { status('The file could not be read.', 'err'); };
    r.readAsArrayBuffer(file);
  }

  // ===================================================================================
  // 2. Split the document into items, and each item into parts
  // ===================================================================================
  // "Blog 1: …", "Press Release 2: …" headings start a new item; otherwise the file is one item
  var ITEM_RE = /^(blog|press release|news release|article|post|case study)\s*\d+\s*[:\-–]\s*/i;
  var META_KEYS = {
    'seo title': 'seoTitle', 'meta title': 'seoTitle', 'title tag': 'seoTitle', 'meta description': 'metaDescription',
    'focus keyword': 'focus', 'primary keyword': 'focus', 'secondary keywords': 'secondary', 'keywords': 'secondary',
    'url slug': 'slug', 'slug': 'slug', 'url': 'slug', 'word count': 'wordCount', 'author': 'author'
  };

  function parseDocument(html) {
    var doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');
    var body = doc.body;
    body.querySelectorAll('a[id]:not([href])').forEach(function (a) { a.replaceWith.apply(a, a.childNodes); });
    [].slice.call(body.children).forEach(function (el) { if (el.tagName === 'P' && !txt(el) && !el.querySelector('img')) el.remove(); });
    var nodes = [].slice.call(body.children);
    var starts = [];
    nodes.forEach(function (n, k) { if (n.tagName === 'H1' && ITEM_RE.test(txt(n))) starts.push(k); });
    var items = [];
    if (starts.length) {
      starts.forEach(function (s, j) { items.push(parseItem(doc, nodes.slice(s, starts[j + 1] || nodes.length), [])); });
    } else {
      var h = nodes.findIndex(function (n) { return n.tagName === 'H1'; });
      if (h < 0) h = nodes.findIndex(isHead);
      if (h < 0) throw new Error('no heading found. Use Word\'s Heading 1 style for the title.');
      items.push(parseItem(doc, nodes.slice(h), nodes.slice(0, h)));
    }
    return { items: items };
  }

  function parseItem(doc, nodes, before) {
    var head = nodes[0], label = txt(head);
    var crumb = null;
    before.forEach(function (n) { var t = txt(n); if (/\s\/\s/.test(t) && /home/i.test(t)) crumb = t.split('/').map(function (s) { return s.trim(); }).filter(Boolean); });

    // SEO block: "SEO title: …", "Meta description: …" lines straight after the heading
    var meta = {}, used = new Set([head]), k = 1;
    for (; k < nodes.length; k++) {
      var n = nodes[k], strong = n.tagName === 'P' && n.firstElementChild && /^(STRONG|B)$/.test(n.firstElementChild.tagName) ? n.firstElementChild : null;
      var key = strong ? txt(strong).replace(/:$/, '').toLowerCase() : '';
      // every "Label: value" line belongs to the block; known labels are used, the rest (word count, queries…) skipped
      if (!strong || !/:\s*$/.test(txt(strong)) || key.length > 60) break;
      if (key in META_KEYS) meta[META_KEYS[key]] = txt(n).slice(txt(strong).length).trim();
      used.add(n);
    }
    var clean = function (s) { return String(s || '').replace(/\s*\((\d+ characters?|used [^)]*)\)\s*$/i, '').trim(); };
    meta.seoTitle = clean(meta.seoTitle); meta.metaDescription = clean(meta.metaDescription); meta.focus = clean(meta.focus);

    // title: a heading that opens the text (after "FOR IMMEDIATE RELEASE"), else the item heading
    var title = label.replace(ITEM_RE, '').trim(), i = k;
    var skipBold = function (n) { return n && n.tagName === 'P' && allOf(n, 'strong, b') && txt(n).length <= 40; };
    var j = i; while (skipBold(nodes[j])) j++;
    if (nodes[j] && isHead(nodes[j]) && level(nodes[j]) > level(head)) { title = txt(nodes[j]); used.add(nodes[j]); i = j + 1; }

    // subtitle: an italic standfirst, or (single-item files) the long paragraph under the title
    var subtitle = '', subNode = null;
    j = i; while (skipBold(nodes[j])) j++;
    var c = nodes[j];
    if (c && c.tagName === 'P' && !c.querySelector('img') && (allOf(c, 'em, i') || (!before.length ? false : txt(c).length > 30) || (j === 1 && txt(c).length > 30))) {
      subtitle = txt(c); subNode = c;
    }

    // FAQ and table of contents sections
    var rest = nodes.filter(function (n) { return !used.has(n); });
    var faqStart = -1, faqEnd = rest.length, tocStart = -1, tocEnd = -1;
    var tocLine = function (n) { return n && n.tagName === 'P' && /\t\s*\d+\s*$/.test(n.textContent); };
    var tocLines = false;
    rest.forEach(function (n, x) {
      var t = bare(txt(n));
      if (isHead(n) && faqStart < 0 && /^(frequently asked questions|faqs?)\b/i.test(t)) faqStart = x;
      else if (faqStart >= 0 && x > faqStart && faqEnd === rest.length && isHead(n) && !/\?\s*$/.test(t)) faqEnd = x;
      if (tocStart < 0 && /^(table of )?contents?$/i.test(t.replace(/[:.]$/, '')) && (isHead(n) || (n.tagName === 'P' && txt(n).length < 25))) {
        tocStart = x;
        if (tocLine(rest[x + 1])) {
          // a Word contents list: lines ending in a tab and a page number
          for (tocEnd = x + 1; tocEnd < rest.length && tocLine(rest[tocEnd]); tocEnd++);
          tocLines = true;
        } else {
          for (tocEnd = x + 1; tocEnd < rest.length && !(isHead(rest[tocEnd]) && level(rest[tocEnd]) <= level(n)); tocEnd++);
        }
      }
    });
    // FAQs: questions as bold lines, headings, numbered/bulleted list items or "Q:" lines, each ending in "?"
    var faqs = [];
    if (faqStart >= 0) {
      var cur = null, units = [];
      rest.slice(faqStart + 1, faqEnd).forEach(function (n) {
        if (/^(UL|OL)$/.test(n.tagName)) [].slice.call(n.children).forEach(function (li) { units.push({ el: li, li: true }); });
        else units.push({ el: n, li: false });
      });
      var qMark = /^(q(uestion)?\s*\d*\s*[.:)\-–]|\d+\s*[.)])\s*/i, aMark = /^(a(ns(wer)?)?\s*\d*\s*[.:)\-–])\s*/i;
      units.forEach(function (u) {
        var n = u.el, t = txt(n), s = n.querySelector('strong, b');
        var lead = s && n.firstElementChild === s && t.indexOf(txt(s)) === 0 ? txt(s) : '';
        if (lead && /\?\s*$/.test(lead) && t.length > lead.length + 2) {
          cur = { question: lead.replace(qMark, '').trim(), answer: t.slice(lead.length).replace(aMark, '').trim() }; faqs.push(cur); return;
        }
        var looksQ = isHead(n) || u.li || qMark.test(t) || (s && txt(s).length >= t.length - 2);
        if (looksQ && /\?\s*$/.test(t) && !aMark.test(t)) { cur = { question: t.replace(qMark, '').trim(), answer: '' }; faqs.push(cur); }
        else if (cur && t) cur.answer = (cur.answer ? cur.answer + ' ' : '') + t.replace(aMark, '').trim();
      });
      faqs = faqs.filter(function (f) { return f.answer; });
    }

    // body html for a profile: with or without the subtitle and the FAQ section
    var bodyHtml = function (opt) {
      var wrap = doc.createElement('div');
      rest.forEach(function (n, x) {
        if (tocStart >= 0 && x >= tocStart && x < tocEnd) return;
        if (opt.noFaq && faqStart >= 0 && x >= faqStart && x < faqEnd) return;
        if (n === subNode && !opt.withSubtitle) return;
        wrap.appendChild(n.cloneNode(true));
      });
      tidy(wrap, title);
      return wrap.innerHTML;
    };

    // table of contents: the document's own, or one built from its headings
    var tocHtml = '', tocMade = false;
    if (tocStart >= 0 && tocLines) {
      var fake = rest.slice(tocStart + 1, tocEnd).map(function (n) {
        var line = n.textContent.replace(/\t\s*\d+\s*$/, '').trim(), num = (line.match(/^(\d+(\.\d+)*)\.?\s/) || [])[1] || '';
        var h = doc.createElement('h' + Math.min(6, 2 + (num ? num.split('.').length - 1 : 0)));
        h.textContent = bare(line); return h;
      });
      tocHtml = tocFromHeads(fake);
    } else if (tocStart >= 0) {
      var t2 = doc.createElement('div');
      rest.slice(tocStart + 1, tocEnd).forEach(function (n) { t2.appendChild(n.cloneNode(true)); });
      tocHtml = t2.innerHTML;
    } else {
      var heads = rest.filter(function (n, x) { return /^H[1-3]$/.test(n.tagName) && !(faqStart >= 0 && x >= faqStart && x < faqEnd); });
      tocHtml = tocFromHeads(heads); tocMade = true;
    }

    var bodyText = rest.map(txt).join(' ');
    var bullets = [].concat.apply([], rest.map(function (n) { return [].slice.call(n.querySelectorAll ? n.querySelectorAll('li') : []).map(txt); })).filter(function (s) { return s.length > 40; });
    var firstPara = (rest.filter(function (n) { return n.tagName === 'P' && n !== subNode && txt(n).length > 60 && !skipBold(n); })[0]);
    var first = bullets[0] || txt(firstPara) || subtitle;
    var growth = bullets.filter(function (b) { return /cagr|forecast|reach/i.test(b) && b !== first; })[0];
    var period = (txt(subNode) + ' ' + title).match(/(\d{4})\s*[-–]\s*(\d{4})/);
    var placeholders = {};
    (label + ' ' + title + ' ' + subtitle + ' ' + bodyText).replace(/\[[A-Z][^\[\]]{1,40}\]/g, function (m) { placeholders[m] = 1; return m; });

    return {
      label: label, title: title, subtitle: subtitle, crumb: crumb, meta: meta, faqs: faqs,
      bodyHtml: bodyHtml, tocHtml: tocHtml, tocMade: tocMade,
      period: period ? period[1] + '-' + period[2] : '',
      summary: cut((meta.metaDescription || (first + (growth && first.length < 110 ? ' ' + growth : ''))), 160),
      placeholders: Object.keys(placeholders),
      images: rest.reduce(function (s, n) { return s + (n.querySelectorAll ? n.querySelectorAll('img').length : 0); }, 0),
      tables: rest.filter(function (n) { return n.tagName === 'TABLE'; }).length,
      sections: rest.filter(function (n) { return n.tagName === 'H2'; }).length || rest.filter(function (n) { return n.tagName === 'H1'; }).length
    };
  }

  // tables, figure alt text and image sizes
  function tidy(wrap, title) {
    if (wrap.querySelector('h1')) {
      [].slice.call(wrap.querySelectorAll('h1, h2, h3, h4, h5')).forEach(function (h) {
        var n = wrap.ownerDocument.createElement('h' + (level(h) + 1));
        n.innerHTML = h.innerHTML; h.replaceWith(n);
      });
    }
    wrap.querySelectorAll('td > p:only-child, th > p:only-child').forEach(function (p) { p.replaceWith.apply(p, p.childNodes); });
    wrap.querySelectorAll('table').forEach(function (tb) { tb.setAttribute('border', '1'); tb.style.borderCollapse = 'collapse'; tb.style.width = '100%'; });
    wrap.querySelectorAll('img').forEach(function (img, n) {
      var holder = img.closest('p') || img, cap = txt(holder.nextElementSibling);
      var m = cap.match(/^(figure|fig\.?|chart|exhibit)\s*\d+[.:\-–]?\s*(.+)$/i);
      img.alt = m ? m[2].replace(/\.$/, '') : title + ' chart ' + (n + 1);
      img.removeAttribute('width'); img.removeAttribute('height');
      img.style.maxWidth = '100%'; img.style.height = 'auto';
    });
  }

  function tocFromHeads(heads) {
    if (!heads.length) return '';
    var top = Math.min.apply(null, heads.map(level)), out = '', openTop = false, openSub = false;
    heads.forEach(function (h) {
      if (level(h) === top) {
        if (openSub) { out += '</ol>'; openSub = false; }
        if (openTop) out += '</li>';
        out += '<li>' + esc(txt(h)); openTop = true;
      } else if (level(h) === top + 1 && openTop) {
        if (!openSub) { out += '<ol>'; openSub = true; }
        out += '<li>' + esc(txt(h)) + '</li>';
      }
    });
    if (openSub) out += '</ol>';
    if (openTop) out += '</li>';
    return '<ol>' + out + '</ol>';
  }

  // ===================================================================================
  // 3. Values for the form: content and SEO
  // ===================================================================================
  function values(it) {
    var m = it.meta;
    // the document's slug, or one made from the title (kept to about 70 characters, whole words)
    var full = slugify(it.title), short = full.length > 70 ? full.slice(0, 71).replace(/-[^-]*$/, '') : full;
    short = short.replace(/(-(a|an|and|as|at|by|for|from|in|into|of|on|or|says|the|to|with))+$/, '');
    var docSlug = m.slug ? slugify(m.slug.split('/').filter(Boolean).pop()) : short;
    // on a details page the page is already published at the record's own address: keep using that
    var slug = C.currentSlug || docSlug;
    it.slugNote = C.currentSlug && C.currentSlug !== docSlug ? 'This page is published at ' + PROFILE.prefix + C.currentSlug + '. The document suggests ' + PROFILE.prefix + docSlug + '; to change the address, edit the URL on the main ' + (PROFILE.prefix === '/blog/' ? 'Blog' : 'Press Release') + ' page.' : '';
    var metaTitle = m.seoTitle;
    if (!metaTitle) {
      var base = PROFILE.genTitle === 'report' ? it.title + ' Size, Share & Forecast' + (it.period ? ' ' + it.period : '') : it.title;
      if (base.length > 60) base = PROFILE.genTitle === 'report' ? it.title + (it.period ? ' Report ' + it.period : ' Report') : cut(it.title, 60).replace(/\.$/, '');
      metaTitle = (base + ' | Epignosis Insights').length <= 65 ? base + ' | Epignosis Insights' : base;
    }
    var keywords = m.focus || m.secondary
      ? [m.focus].concat(String(m.secondary || '').split(/\s*,\s*/)).filter(Boolean).join(', ')
      : (function (t) { return [t, t + ' size', t + ' share', t + ' trends', t + ' growth', t + ' forecast', t + ' analysis', t + ' companies'].concat(it.period ? [t + ' ' + it.period] : []).join(', '); })(it.title.toLowerCase());
    var url = (C.siteUrl || location.origin).replace(/\/$/, '') + PROFILE.prefix + slug;
    var image = C.coverImage || C.defaultImage || '';
    var desc = it.summary, a = esc;
    return {
      title: it.title, crumb: it.crumb ? it.crumb[it.crumb.length - 1] : it.title, subtitle: it.subtitle,
      summary: it.subtitle || it.summary, body: it.bodyHtml({ withSubtitle: PROFILE.subtitleInBody, noFaq: PROFILE.faqField }),
      toc: PROFILE.toc ? it.tocHtml : '', faqs: PROFILE.faqField ? it.faqs : [], slug: slug, metaTitle: metaTitle, metaDescription: desc,
      keywords: keywords, url: url, robots: 'index, follow', image: image,
      hreflang: ['<link rel="alternate" hreflang="en" href="' + a(url) + '">', '<link rel="alternate" hreflang="x-default" href="' + a(url) + '">'],
      og: ['<meta property="og:title" content="' + a(metaTitle) + '">', '<meta property="og:description" content="' + a(desc) + '">',
        '<meta property="og:url" content="' + a(url) + '">', '<meta property="og:type" content="' + (PROFILE.prefix === '/reports/' ? 'website' : 'article') + '">',
        '<meta property="og:site_name" content="Epignosis Insights">', image ? '<meta property="og:image" content="' + a(image) + '">' : ''],
      tw: ['<meta name="twitter:card" content="summary_large_image">', '<meta name="twitter:title" content="' + a(metaTitle) + '">',
        '<meta name="twitter:description" content="' + a(desc) + '">', image ? '<meta name="twitter:image" content="' + a(image) + '">' : '',
        '<meta name="twitter:image:alt" content="' + a(it.title) + '">', ''],
      datasetSchema: PROFILE.dataset ? '<script type="application/ld+json">\n' + JSON.stringify(dataset(it, url, keywords, desc), null, 2) + '\n</script>' : '',
      faqSchema: it.faqs.length ? '<script type="application/ld+json">\n' + JSON.stringify({
        '@context': 'https://schema.org', '@type': 'FAQPage',
        mainEntity: it.faqs.map(function (q) { return { '@type': 'Question', name: q.question, acceptedAnswer: { '@type': 'Answer', text: q.answer } }; })
      }, null, 2) + '\n</script>' : ''
    };
  }

  // schema.org Dataset for a report: what the market data covers (the page also gets Product and Breadcrumb schema automatically)
  function dataset(it, url, keywords, desc) {
    var site = (C.siteUrl || location.origin).replace(/\/$/, '');
    var d = {
      '@context': 'https://schema.org', '@type': 'Dataset',
      name: it.title + (it.period ? ' Data ' + it.period : ' Data'),
      description: desc || it.subtitle || it.title,
      url: url,
      keywords: keywords.split(/\s*,\s*/).filter(Boolean).slice(0, 10),
      creator: { '@type': 'Organization', name: 'Epignosis Insights', url: site },
      publisher: { '@type': 'Organization', name: 'Epignosis Insights', url: site },
      isAccessibleForFree: false,
      inLanguage: 'en'
    };
    if (it.period) d.temporalCoverage = it.period.replace('-', '/');
    return d;
  }

  // how each value is described in the review table
  function describe(src, v, it) {
    if (src === 'body') return it.sections + ' sections, ' + it.images + ' figures, ' + it.tables + ' tables';
    if (src === 'toc') return it.tocMade ? 'Built from the document\'s headings — edit to match the full report' : 'Taken from the document\'s contents list';
    if (src === 'faqs') return v.length + ' questions';
    if (src === 'metaTitle' || src === 'metaDescription') return v + '  (' + v.length + ' characters' + (it.meta[src === 'metaTitle' ? 'seoTitle' : 'metaDescription'] ? ', from the document' : '') + ')';
    if (src === 'hreflang') return 'en and x-default → ' + SEO.url;
    if (src === 'og') return 'title, description, url, type, site name' + (SEO.image ? ', image' : '');
    if (src === 'tw') return 'summary_large_image card, title, description' + (SEO.image ? ', image' : '') + ', image alt';
    if (src === 'faqSchema') return 'FAQPage schema with ' + it.faqs.length + ' questions';
    if (src === 'datasetSchema') return 'Dataset schema: ' + it.title + (it.period ? ', ' + it.period : '') + ', keywords, publisher';
    if (src === 'slug' && it.meta.slug) return v + '  (from the document)';
    if (src === 'keywords' && (it.meta.focus || it.meta.secondary)) return v + '  (from the document)';
    return String(v);
  }

  // ===================================================================================
  // 4. Reading and writing form fields (works with every admin form's layout)
  // ===================================================================================
  var named = function (name) { return form.querySelector('[name="' + name + '"]:not(.wi-hidden)'); };
  var listed = function (name) { return [].slice.call(form.querySelectorAll('[name^="' + name + '["]:not(.wi-hidden)')); };
  var editorFor = function (el) {
    if (!el || !window.tinymce) return null;
    return (window.tinymce.get() || []).filter(function (ed) { return ed.getElement() === el; })[0] || null;
  };
  var rowOf = function (inp) { return inp.closest('.tag-group, #hreflang-list > *, #faqs-list > *, #hreflang_container > *, #faq_container > *'); };
  var mark = function (el) { if (el) el.classList.add('ring-2', 'ring-emerald-500/60'); };

  function current(name) {
    var el = named(name);
    if (el) { var ed = editorFor(el); return ed ? ed.getContent() : el.value; }
    return listed(name).map(function (i) { return i.value; }).join('');
  }
  var filled = function (name) { return String(current(name) || '').replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim() !== ''; };

  function hidden(name, v) { var h = document.createElement('input'); h.type = 'hidden'; h.name = name; h.value = v; h.className = 'wi-hidden'; form.appendChild(h); }
  function dropHidden(prefix) { form.querySelectorAll('input.wi-hidden').forEach(function (h) { if (h.name === prefix || h.name.indexOf(prefix + '[') === 0) h.remove(); }); }

  // put one value into one field; base = '' for the page's own fields, 'detail' for values sent along to the details record
  function put(name, src, v, base) {
    var full = base ? base + '[' + name + ']' : name;
    if (base) { dropHidden(full); return writeHidden(full, src, v); }
    var el = named(name);
    if (src === 'faqs') return putFaqs(name, v);
    if (Array.isArray(v)) return putList(name, v);
    if (el) {
      var ed = editorFor(el);
      if (ed) { ed.setContent(v); ed.save(); mark(ed.getContainer()); } else { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); mark(el); }
      return;
    }
    dropHidden(name); writeHidden(name, src, v);
  }
  function writeHidden(full, src, v) {
    if (src === 'faqs') v.forEach(function (q, i) { hidden(full + '[' + i + '][question]', q.question); hidden(full + '[' + i + '][answer]', q.answer); });
    else if (Array.isArray(v)) v.forEach(function (x) { hidden(full + '[]', x); });
    else hidden(full, v);
  }
  function putList(name, v) {
    var inputs = listed(name);
    var adder = name === 'hreflang_tags' && typeof window.addHreflang === 'function' ? window.addHreflang : null;
    if (adder) {
      inputs.forEach(function (i) { var r = rowOf(i); if (r) r.remove(); });
      v.forEach(function () { adder(); });
      inputs = listed(name);
    }
    if (!inputs.length) { dropHidden(name); return writeHidden(name, 'list', v); }
    v.forEach(function (x, i) { if (inputs[i]) { inputs[i].value = x; mark(inputs[i]); } });
  }
  function putFaqs(name, v) {
    if (typeof window.addFaq !== 'function') { dropHidden(name); return writeHidden(name, 'faqs', v); }
    listed(name).forEach(function (i) { var r = rowOf(i); if (r) r.remove(); });
    v.forEach(function (q) {
      window.addFaq();
      var qs = form.querySelectorAll('[name^="' + name + '["][name$="[question]"]'), as = form.querySelectorAll('[name^="' + name + '["][name$="[answer]"]');
      var qi = qs[qs.length - 1], ai = as[as.length - 1];
      if (qi) { qi.value = q.question; mark(rowOf(qi) || qi); }
      if (ai) ai.value = q.answer;
    });
  }

  // ===================================================================================
  // 5. Review table and filling
  // ===================================================================================
  function rows() {
    var out = [];
    PROFILE.fields.forEach(function (f) { out.push({ name: f[0], src: f[1], base: '' }); });
    (PROFILE.detail || []).forEach(function (f) { out.push({ name: f[0], src: f[1], base: 'detail' }); });
    return out.filter(function (r) { var v = SEO[r.src]; return Array.isArray(v) ? v.length : String(v || '').trim(); });
  }

  function choose(index) {
    ITEM = DOC.items[index];
    SEO = values(ITEM);
    var it = ITEM, list = rows();
    var picker = DOC.items.length > 1
      ? '<label class="block mt-4 text-sm text-gray-300">This file has ' + DOC.items.length + ' items. Import: <select id="wiItem" class="ml-2 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-gray-200">' +
        DOC.items.map(function (x, n) { return '<option value="' + n + '"' + (n === index ? ' selected' : '') + '>' + esc(x.label.length > 90 ? x.label.slice(0, 90) + '…' : x.label) + '</option>'; }).join('') + '</select></label>'
      : '';
    var warn = it.placeholders.length
      ? '<div class="mt-4 bg-amber-500/10 border border-amber-500/30 text-amber-300 rounded-xl px-4 py-3 text-sm"><b>Placeholders to replace before saving:</b> ' + it.placeholders.map(esc).join(', ') + '. They are copied as written; edit them in the filled fields.</div>'
      : '';
    var trs = list.map(function (r) {
      var v = SEO[r.src], shown = describe(r.src, v, it), had = r.base ? false : filled(r.name);
      var label = (LABELS[r.name] || r.name) + (r.base ? '' : '');
      return '<tr class="border-t border-gray-700/60"><td class="py-2 pr-3 align-top"><input type="checkbox" class="wi-pick accent-blue-500 w-4 h-4" data-name="' + r.name + '" data-base="' + r.base + '"' + (had ? '' : ' checked') + ' aria-label="Fill ' + esc(label) + '"></td>' +
        '<td class="py-2 pr-4 align-top whitespace-nowrap text-gray-300">' + esc(label) + '<div class="text-xs text-gray-500">' + (r.base ? 'Saved to the details page' : (/^(meta_|canonical|hreflang|open_graph|twitter|schema|slug_url|url)/.test(r.name) ? 'SEO' : 'Content')) + '</div></td>' +
        '<td class="py-2 pr-4 align-top text-gray-200 break-words">' + esc(shown.length > 220 ? shown.slice(0, 220) + '…' : shown) + '</td>' +
        '<td class="py-2 align-top whitespace-nowrap text-xs">' + (had ? '<span class="text-amber-400">Has content: tick to replace</span>' : '<span class="text-emerald-400">' + (r.base ? 'Will be saved' : 'Empty: will fill') + '</span>') + '</td></tr>';
    }).join('');
    var stats = [['Sections', it.sections], ['Figures', it.images], ['Tables', it.tables], ['FAQs', it.faqs.length]];
    if (it.period) stats.push(['Period', it.period]);
    $('wiReview').innerHTML = picker + warn +
      '<div class="mt-5 grid grid-cols-2 md:grid-cols-5 gap-3">' + stats.map(function (s) {
        return '<div class="bg-gray-900/60 border border-gray-700 rounded-xl px-4 py-3"><div class="text-xs text-gray-500">' + s[0] + '</div><div class="text-lg font-semibold text-white">' + esc(s[1]) + '</div></div>';
      }).join('') + '</div>' +
      (!it.faqs.length && PROFILE.fields.some(function (f) { return f[1] === 'faqSchema'; })
        ? '<p class="text-sm mt-3 text-gray-400">No FAQ section found, so no FAQ schema was made. Add a heading "Frequently Asked Questions" with questions ending in "?" to get one.</p>' : '') +
      '<div id="wiSlugNote" class="text-sm mt-3"></div>' +
      '<div class="overflow-x-auto mt-4"><table class="w-full text-sm"><thead><tr class="text-left text-xs text-gray-500"><th class="pb-2 pr-3"><input type="checkbox" id="wiAll" class="accent-blue-500 w-4 h-4" aria-label="Select all"></th><th class="pb-2 pr-4">Field</th><th class="pb-2 pr-4">Value from the document</th><th class="pb-2">Now</th></tr></thead><tbody>' + trs + '</tbody></table></div>' +
      (PROFILE.detail ? '<p class="text-xs text-gray-500 mt-3">Rows marked "Saved to the details page" are stored with the new record; check them afterwards on its Details page.</p>' : '') +
      '<div class="flex flex-wrap items-center gap-3 mt-5"><button type="button" id="wiApply" class="bg-blue-600 hover:bg-blue-500 text-white font-medium px-5 py-2.5 rounded-xl">Fill selected fields</button>' +
      '<span class="text-xs text-gray-500">Figures are uploaded to S3 as ' + esc(SEO.slug) + '-figure-1, -2… Nothing is saved until you click ' + esc(C.saveLabel || 'Save') + '.</span></div>';
    status('Read ' + DOC.fileName + ': "' + it.title + '".' + (DOC.warnings ? ' ' + DOC.warnings + (DOC.warnings === 1 ? ' Word style was' : ' Word styles were') + ' not recognised; that text was kept as normal paragraphs.' : ''), 'ok');
    if ($('wiItem')) $('wiItem').addEventListener('change', function (e) { choose(+e.target.value); });
    $('wiAll').addEventListener('change', function (e) { form.querySelectorAll('.wi-pick').forEach(function (c) { c.checked = e.target.checked; }); });
    $('wiApply').addEventListener('click', apply);
    if (it.slugNote) { $('wiSlugNote').className = 'text-sm mt-3 text-amber-400'; $('wiSlugNote').textContent = it.slugNote; }
    else checkSlug(SEO.slug);
    if (C.reportSelect && named('report_list_id') && !named('report_list_id').value) pickOption(named('report_list_id'), it.title);
  }

  function checkSlug(slug) {
    if (!C.checkSlugUrl) return;
    var q = '?type=' + encodeURIComponent(C.slugType || 'report') + '&slug=' + encodeURIComponent(slug) + (C.recordId ? '&id=' + C.recordId : '');
    fetch(C.checkSlugUrl + q, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var el = $('wiSlugNote'); if (!el) return;
        el.className = 'text-sm mt-3 ' + (j.available ? 'text-emerald-400' : 'text-amber-400');
        el.textContent = j.available ? 'Slug "' + slug + '" is free.' : 'Slug "' + slug + '" is already used by "' + (j.title || 'another page') + '" (#' + j.id + '). Change it before saving.';
      }).catch(function () { /* the server still validates on save */ });
  }
  function pickOption(sel, title) {
    var want = title.toLowerCase().trim();
    [].slice.call(sel.options).some(function (o) { if (o.text.toLowerCase().trim() === want) { sel.value = o.value; return true; } return false; });
  }

  // upload each figure with an SEO file name; if one fails it stays embedded and is uploaded when the form is saved
  function uploadFigures(html, slug) {
    var box = document.createElement('div');
    box.innerHTML = html;
    var imgs = [].slice.call(box.querySelectorAll('img[src^="data:"]')), failed = 0;
    if (!imgs.length || !C.uploadUrl) return Promise.resolve({ html: html, failed: 0 });
    var chain = Promise.resolve();
    imgs.forEach(function (img, n) {
      chain = chain.then(function () {
        status('Uploading figure ' + (n + 1) + ' of ' + imgs.length + '…');
        var m = img.src.match(/^data:([^;]+);base64,(.*)$/); if (!m) return;
        var bin = atob(m[2]), arr = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i++) arr[i] = bin.charCodeAt(i);
        var ext = (m[1].split('/')[1] || 'png').replace('jpeg', 'jpg').replace('svg+xml', 'svg');
        var fd = new FormData();
        fd.append('file', new Blob([arr], { type: m[1] }), (slug || 'page') + '-figure-' + (n + 1) + '.' + ext);
        return fetch(C.uploadUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': C.csrf, Accept: 'application/json' }, body: fd })
          .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
          .then(function (j) { if (j && j.location) img.src = j.location; else failed++; })
          .catch(function () { failed++; });
      });
    });
    return chain.then(function () { return { html: box.innerHTML, failed: failed }; });
  }

  function apply() {
    var picks = [].slice.call(form.querySelectorAll('.wi-pick:checked')).map(function (c) { return { name: c.dataset.name, base: c.dataset.base }; });
    if (!picks.length) { status('Tick at least one field to fill.', 'err'); return; }
    var all = rows(), btn = $('wiApply');
    btn.disabled = true; btn.classList.add('opacity-50');
    var needsBody = picks.some(function (p) { var r = all.filter(function (x) { return x.name === p.name && x.base === p.base; })[0]; return r && r.src === 'body'; });
    var step = needsBody ? uploadFigures(SEO.body, SEO.slug) : Promise.resolve({ html: SEO.body, failed: 0 });
    step.then(function (up) {
      SEO.body = up.html;
      // first uploaded figure can serve as the share image when there is no cover image
      if (!C.coverImage) {
        var firstUrl = (up.html.match(/<img[^>]+src="(https?:[^"]+)"/) || [])[1];
        if (firstUrl) { SEO.image = firstUrl; SEO.og[5] = '<meta property="og:image" content="' + esc(firstUrl) + '">'; SEO.tw[3] = '<meta name="twitter:image" content="' + esc(firstUrl) + '">'; }
      }
      picks.forEach(function (p) {
        var r = all.filter(function (x) { return x.name === p.name && x.base === p.base; })[0];
        if (r) put(r.name, r.src, SEO[r.src], r.base);
      });
      btn.disabled = false; btn.classList.remove('opacity-50');
      status('Filled ' + picks.length + ' fields' + (up.failed ? ' (' + up.failed + ' figures will upload when you save)' : '') +
        (ITEM.placeholders.length ? '. Replace the placeholders (' + ITEM.placeholders.join(', ') + ')' : '') +
        '. Check the highlighted fields, then click ' + (C.saveLabel || 'Save') + '.', 'ok');
    });
  }

  // ===================================================================================
  // 6. File picker and drop zone
  // ===================================================================================
  $('wiFile').addEventListener('change', function (e) { read(e.target.files[0]); });
  var drop = $('wiDrop');
  ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('border-blue-500'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('border-blue-500'); }); });
  drop.addEventListener('drop', function (e) { if (e.dataTransfer.files[0]) read(e.dataTransfer.files[0]); });
})();
