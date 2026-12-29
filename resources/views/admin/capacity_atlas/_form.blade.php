{{--
  Capacity Atlas product form (create and edit). Variables: $product CapacityProduct|null, $verticals Collection
--}}
@php
    $isEdit = (bool) $product;
    $input = 'w-full bg-gray-800 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500';
    $stats = $product->stats ?? [];
    $report = $product?->report;
    $oldReportId = old('report_id', $product->report_id ?? null);
    if ($oldReportId && (!$report || $report->id != $oldReportId)) {
        $report = \App\Models\ReportList::with('reportCategory:id,name')->find($oldReportId);
    }
    $fmt = fn ($v) => $v === null ? '—' : ($v >= 100 ? number_format($v) : rtrim(rtrim(number_format($v, 1), '0'), '.'));
    $open = \App\Models\CapacityProduct::OPEN_PERCENT;
@endphp

<form action="{{ $isEdit ? route('admin.capacity-atlas.update', $product) : route('admin.capacity-atlas.store') }}" method="POST" id="capForm" enctype="multipart/form-data">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <div class="space-y-8">

        {{-- 1. Linked report --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-4">
            <div>
                <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">1. Linked report <span class="normal-case text-gray-500 font-normal">(optional)</span></h2>
                <p class="text-xs text-gray-500 mt-1">When a report is linked, the product page offers it to visitors.</p>
            </div>
            <input type="hidden" name="report_id" id="reportId" value="{{ $report->id ?? '' }}">
            <div id="reportChosen" class="{{ $report ? '' : 'hidden' }} bg-amber-500/10 border border-amber-500/30 rounded-xl px-5 py-3 flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm text-amber-300 font-medium" id="reportName">{{ $report->name ?? '' }}</p>
                    <p class="text-xs text-amber-400/70 mt-0.5" id="reportMeta">{{ $report ? 'Category: ' . (optional($report->reportCategory)->name ?? '—') . ' · Type: ' . $report->report_type : '' }}</p>
                </div>
                <button type="button" id="reportClear" class="text-xs text-gray-400 hover:text-rose-400 whitespace-nowrap">Remove link</button>
            </div>
            <div id="reportSearchBox" class="{{ $report ? 'hidden' : '' }} relative">
                <input type="text" id="reportSearch" class="{{ $input }}" placeholder="Search reports by name (at least 2 letters)…" autocomplete="off">
                <div id="reportResults" class="hidden absolute z-20 left-0 right-0 mt-1 max-h-72 overflow-y-auto bg-gray-800 border border-gray-700 rounded-xl shadow-2xl"></div>
            </div>
            @error('report_id')<p class="text-rose-400 text-xs">{{ $message }}</p>@enderror
        </div>

        {{-- 2. Data file --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">2. Data file</h2>
                    <p class="text-xs text-gray-500 mt-1 max-w-xl">Upload the Capacity Atlas workbook (.xlsx). Plants and Capacity are required; Projects is used when present. A workbook can hold several products: choose which one belongs to this page.
                        @if($isEdit) A new file <b class="text-amber-300">replaces all plants, figures and projects</b> of this product. Leave it empty to keep the current data. @endif
                    </p>
                </div>
                <a href="{{ route('admin.capacity-atlas.template') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm border border-gray-600 text-gray-300 hover:border-indigo-500 hover:text-white whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download upload format
                </a>
            </div>

            @if($isEdit && !empty($stats))
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                    @foreach([
                        ['Product Code', $product->product_code ?: '—'],
                        ['Plants · countries', $stats['plants'] . ' · ' . $stats['countries']],
                        ['Years', $stats['first_year'] . '–' . $stats['last_year']],
                        ['Capacity ' . $stats['ref_year'], $fmt($stats['capacity']) . ' ' . $product->unit],
                        ['Utilisation ' . $stats['ref_year'], $stats['utilisation'] !== null ? $stats['utilisation'] . '%' : '—'],
                        ['Capacity ' . $stats['last_year'], $fmt($stats['capacity_last']) . ($stats['capacity_growth'] !== null ? ' (' . ($stats['capacity_growth'] >= 0 ? '+' : '') . $stats['capacity_growth'] . '%)' : '')],
                        ['Largest country', ($stats['top_country'] ?? '—') . ($stats['top_country_share'] !== null ? ' · ' . $stats['top_country_share'] . '%' : '')],
                        ['Projects (pipeline)', $stats['projects'] . ' (' . $stats['pipeline'] . ')'],
                    ] as [$label, $value])
                        <div class="bg-gray-800/60 border border-gray-700 rounded-xl px-4 py-3">
                            <p class="text-xs text-gray-500">{{ $label }}</p>
                            <p class="text-gray-200 mt-0.5 truncate" title="{{ $value }}">{{ $value }}</p>
                        </div>
                    @endforeach
                </div>
                <a href="{{ route('admin.capacity-atlas.export', $product) }}" class="text-xs text-indigo-400 hover:text-indigo-300">Download stored plants and yearly figures (CSV)</a>
            @endif

            <input type="file" name="data_file" id="dataFile" accept=".xlsx,.xls" {{ $isEdit ? '' : 'required' }}
                   class="block w-full text-sm text-gray-300 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-medium file:bg-indigo-600 file:text-white hover:file:bg-indigo-500 file:cursor-pointer">
            @foreach(['products', 'plants', 'capacity', 'projects'] as $s)
                <textarea name="sheets[{{ $s }}]" id="sheet_{{ $s }}" class="hidden"></textarea>
            @endforeach
            <div id="codeRow" class="hidden">
                <label class="block text-sm text-gray-300 mb-1.5">Product in this file <span class="text-rose-400">*</span></label>
                <select name="product_code" id="productCode" class="{{ $input }}"></select>
            </div>
            <div id="filePreview" class="hidden space-y-3"></div>
        </div>

        {{-- 3. Product details --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">3. Product</h2>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Product name shown on the website <span class="text-rose-400">*</span></label>
                <input type="text" name="name" id="nameInput" value="{{ old('name', $product->name ?? '') }}" required maxlength="255" class="{{ $input }} @error('name') border-rose-500 @enderror" placeholder="e.g. Polyethylene (PE)">
                <p class="text-xs text-gray-500 mt-1">@if($isEdit) Page address: <span class="text-gray-400">/capacity-atlas/{{ $product->slug }}</span> (stays the same if you change the name). @else Filled from the file. The page address is created from the name. @endif</p>
                @error('name')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Vertical</label>
                    <input type="text" name="vertical" id="verticalInput" list="capVerticals" value="{{ old('vertical', $product->vertical ?? '') }}" maxlength="255" class="{{ $input }}" placeholder="e.g. Chemicals & Materials">
                    <datalist id="capVerticals">@foreach($verticals as $v)<option value="{{ $v }}">@endforeach</datalist>
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Capacity unit <span class="text-rose-400">*</span></label>
                    <input type="text" name="unit" id="unitInput" value="{{ old('unit', $product->unit ?? '') }}" required maxlength="40" class="{{ $input }} @error('unit') border-rose-500 @enderror" placeholder="e.g. kt/yr, GWh/yr">
                    @error('unit')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Last actual year <span class="text-rose-400">*</span></label>
                    <input type="number" name="last_actual_year" id="lastInput" min="1990" max="2100" value="{{ old('last_actual_year', $product->last_actual_year ?? '') }}" required class="{{ $input }} @error('last_actual_year') border-rose-500 @enderror">
                    <p class="text-xs text-gray-500 mt-1">Later years are shown as forecasts.</p>
                    @error('last_actual_year')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Short description <span class="text-gray-500 text-xs">(shown under the product name)</span></label>
                <textarea name="summary" id="summaryInput" rows="3" maxlength="2000" class="{{ $input }} resize-y" placeholder="What is covered: product grades, plant types, coverage.">{{ old('summary', $product->summary ?? '') }}</textarea>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">HS codes <span class="text-gray-500 text-xs">(optional, comma separated)</span></label>
                    <input type="text" name="hs_codes" id="hsInput" value="{{ old('hs_codes', $product->hs_codes ?? '') }}" maxlength="255" class="{{ $input }}" placeholder="e.g. 390110, 390120">
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Order in the list</label>
                    <input type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $product->sort_order ?? 0) }}" class="{{ $input }}">
                    <p class="text-xs text-gray-500 mt-1">Lower numbers come first.</p>
                </div>
            </div>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Data shown free</label>
                <div class="{{ $input }} text-gray-300">{{ $open }}% (same for every Capacity Atlas product)</div>
                <p class="text-xs text-gray-500 mt-1">Visitors see the global totals, plant counts, the names of up to {{ $open }}% of plants and companies (always the largest) and 1 figure in every {{ (int) round(100 / $open) }} in each table and chart. The rest is masked until they send the request form, and is never sent to their browser.</p>
            </div>
            <div class="flex items-center gap-3">
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" id="isActiveToggle" {{ old('is_active', $product->is_active ?? true) ? 'checked' : '' }} class="sr-only peer">
                    <div class="w-11 h-6 bg-gray-700 rounded-full peer peer-checked:bg-indigo-600 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                </label>
                <label for="isActiveToggle" class="text-sm text-gray-300 cursor-pointer">Active (visible on the website once data is uploaded)</label>
            </div>
        </div>

        {{-- 4. SEO --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">4. Search engines <span class="normal-case text-gray-500 font-normal">(optional)</span></h2>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">SEO title</label>
                <input type="text" name="seo_title" maxlength="255" value="{{ old('seo_title', $product->seo_title ?? '') }}" class="{{ $input }}" placeholder="Left empty: “{product}: Production Capacity by Plant & Country | Epignosis Capacity Atlas”">
            </div>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Meta description</label>
                <textarea name="seo_description" rows="2" maxlength="500" class="{{ $input }} resize-y" placeholder="Left empty: the short description is used.">{{ old('seo_description', $product->seo_description ?? '') }}</textarea>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" id="submitBtn" class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white text-sm font-semibold rounded-xl transition-all shadow-lg disabled:opacity-50">
                {{ $isEdit ? 'Save changes' : 'Create product' }}
            </button>
            <a href="{{ route('admin.capacity-atlas.index') }}" class="px-6 py-2.5 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Cancel</a>
            <span id="submitHint" class="text-xs text-rose-400"></span>
        </div>
    </div>
</form>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
(function () {
    const IS_EDIT = @json($isEdit);
    const SEARCH_URL = @json(route('admin.capacity-atlas.report-search'));
    const CURRENT_CODE = @json(old('product_code', $product->product_code ?? ''));
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmt = v => v >= 100 ? Math.round(v).toLocaleString('en-US') : (+v.toFixed(1)).toLocaleString('en-US');
    const submitBtn = $('submitBtn'), hint = $('submitHint');
    let book = null, reading = false;

    // ---------- linked report picker ----------
    let timer = null, req = 0;
    $('reportSearch').addEventListener('input', function () {
        const q = this.value.trim();
        clearTimeout(timer);
        if (q.length < 2) { $('reportResults').classList.add('hidden'); return; }
        timer = setTimeout(async () => {
            const my = ++req;
            try {
                const r = await fetch(SEARCH_URL + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const list = await r.json();
                if (my !== req) return;
                $('reportResults').innerHTML = list.length ? list.map(x => `<button type="button" class="block w-full text-left px-4 py-2.5 text-sm hover:bg-gray-700 border-b border-gray-700/60 last:border-0" data-id="${x.id}" data-name="${esc(x.name)}" data-cat="${esc(x.category || '')}" data-type="${esc(x.type || '')}">
                    <span class="text-gray-100">${esc(x.name)}</span><br><span class="text-xs text-gray-500">${esc(x.category || 'No category')} · ${esc(x.type || '')}${x.linked ? ' · <span class="text-amber-400">already linked to: ' + esc(x.linked) + '</span>' : ''}</span></button>`).join('')
                    : '<p class="px-4 py-3 text-sm text-gray-500">No report matches.</p>';
                $('reportResults').classList.remove('hidden');
            } catch (e) { /* keep typing */ }
        }, 250);
    });
    $('reportResults').addEventListener('click', e => {
        const b = e.target.closest('[data-id]'); if (!b) return;
        $('reportId').value = b.dataset.id;
        $('reportName').textContent = b.dataset.name;
        $('reportMeta').textContent = 'Category: ' + (b.dataset.cat || '—') + ' · Type: ' + b.dataset.type;
        $('reportChosen').classList.remove('hidden'); $('reportSearchBox').classList.add('hidden');
        $('reportResults').classList.add('hidden'); $('reportSearch').value = '';
    });
    $('reportClear').addEventListener('click', () => {
        $('reportId').value = ''; $('reportChosen').classList.add('hidden'); $('reportSearchBox').classList.remove('hidden'); $('reportSearch').focus();
    });
    document.addEventListener('click', e => { if (!e.target.closest('#reportSearchBox')) $('reportResults').classList.add('hidden'); });

    // ---------- reading the workbook ----------
    function cellText(c) {
        if (c instanceof Date) { const d = new Date(c.getTime() + 12 * 3600e3); return d.toISOString().slice(0, 10); }
        if (typeof c === 'number') return String(+c.toFixed(8));
        return c === null || c === undefined ? '' : String(c).trim();
    }
    const toCsv = rows => rows.map(r => r.map(v => /[",\n\r]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v).join(',')).join('\n');
    function kindOf(name) {
        const n = name.toLowerCase();
        if (n.includes('read') || n.includes('list') || n.includes('check')) return null;
        if (n.includes('product')) return 'products';
        if (n.includes('plant') || n.includes('site') || n.includes('factor')) return 'plants';
        if (n.includes('capacit')) return 'capacity';
        if (n.includes('project') || n.includes('pipeline')) return 'projects';
        return null;
    }
    // rows of a sheet as objects keyed by lower-case header without "*" (first row that has "product code")
    function records(rows) {
        const hi = rows.findIndex(r => r.some(c => /product\s*(code|id)/i.test(c)));
        if (hi < 0) return [];
        const h = rows[hi].map(c => c.toLowerCase().replace(/\*/g, '').trim());
        return rows.slice(hi + 1).filter(r => r.some(c => c !== '')).map(r => Object.fromEntries(h.map((k, i) => [k, r[i]])));
    }
    const pick = (o, re) => { for (const k in o) if (re.test(k)) return o[k]; return ''; };
    const CODE = /product\s*(code|id)/;

    $('dataFile').addEventListener('change', async function () {
        ['products', 'plants', 'capacity', 'projects'].forEach(k => $('sheet_' + k).value = '');
        $('codeRow').classList.add('hidden'); $('filePreview').classList.add('hidden');
        book = null;
        const file = this.files[0];
        if (!file) { submitBtn.disabled = false; hint.textContent = ''; return; }
        reading = true; submitBtn.disabled = true; hint.textContent = 'Reading the workbook…';
        try {
            const wb = XLSX.read(await file.arrayBuffer(), { type: 'array', cellDates: true });
            book = {};
            for (const name of wb.SheetNames) {
                const kind = kindOf(name);
                if (!kind || book[kind]) continue;
                book[kind] = XLSX.utils.sheet_to_json(wb.Sheets[name], { header: 1, raw: true, defval: '' }).map(r => r.map(cellText));
                $('sheet_' + kind).value = toCsv(book[kind]);
            }
            if (!book.plants) throw new Error('the "Plants" sheet was not found.');
            if (!book.capacity) throw new Error('the "Capacity" sheet was not found.');
            const products = records(book.products || []).map(r => ({ code: String(pick(r, CODE)), name: pick(r, /product\s*name|^name$/), vertical: pick(r, /vertical/),
                unit: pick(r, /unit/), last: pick(r, /last\s*actual/), summary: pick(r, /summary|description/), hs: pick(r, /hs/) })).filter(p => p.code);
            const plantCodes = [...new Set(records(book.plants).map(r => String(pick(r, CODE))).filter(Boolean))];
            plantCodes.forEach(c => { if (!products.some(p => p.code.toUpperCase() === c.toUpperCase())) products.push({ code: c }); });
            if (!products.length) throw new Error('no Product Code was found in the file.');
            const want = (CURRENT_CODE || '').toUpperCase();
            $('productCode').innerHTML = products.map(p => `<option value="${esc(p.code)}" ${p.code.toUpperCase() === want ? 'selected' : ''}>${esc(p.code)}${p.name ? ' — ' + esc(p.name) : ''}</option>`).join('');
            $('productCode').dataset.products = JSON.stringify(products);
            $('codeRow').classList.remove('hidden');
            choose(true);
            hint.textContent = '';
        } catch (e) {
            hint.textContent = 'This file could not be used: ' + e.message;
            book = null;
        }
        reading = false; submitBtn.disabled = !book;
    });

    // Preview of the chosen product: counts, quick checks and global capacity per year
    function choose(fillMeta) {
        if (!book) return;
        const code = $('productCode').value, up = code.toUpperCase();
        const meta = (JSON.parse($('productCode').dataset.products || '[]')).find(p => p.code.toUpperCase() === up) || {};
        // New product: the form follows the chosen product. Edit: only empty fields are filled.
        const fill = (id, v) => { if (fillMeta === false) return; if (!IS_EDIT) $(id).value = v || ''; else if (v && !$(id).value) $(id).value = v; };
        fill('nameInput', meta.name); fill('verticalInput', meta.vertical); fill('unitInput', meta.unit);
        fill('lastInput', String(meta.last || '').slice(0, 4)); fill('summaryInput', meta.summary); fill('hsInput', meta.hs);

        const mine = r => String(pick(r, CODE)).toUpperCase() === up;
        const plants = records(book.plants).filter(mine);
        const ids = new Set(plants.map(r => String(pick(r, /plant\s*(id|code)/)).toUpperCase()));
        const countries = new Set(plants.map(r => String(pick(r, /^country/)).toLowerCase()).filter(Boolean));
        const companies = new Set(plants.map(r => String(pick(r, /^company$/)).toLowerCase()).filter(Boolean));
        const values = records(book.capacity).filter(mine);
        const projects = records(book.projects || []).filter(mine);
        const byYear = {};
        let over = 0, unknown = 0;
        values.forEach(r => {
            const y = String(pick(r, /year/)).slice(0, 4), c = parseFloat(String(pick(r, /capacity/)).replace(/,/g, '')), pr = parseFloat(String(pick(r, /production|output/)).replace(/,/g, ''));
            if (!ids.has(String(pick(r, /plant\s*(id|code)/)).toUpperCase())) unknown++;
            if (!/^\d{4}$/.test(y) || isNaN(c)) return;
            byYear[y] = (byYear[y] || 0) + c;
            if (!isNaN(pr) && pr > c * 1.0005 + 0.001) over++;
        });
        const badLoc = plants.filter(r => { const la = parseFloat(pick(r, /^lat/)), lo = parseFloat(pick(r, /^lon|^lng/)); return isNaN(la) || isNaN(lo) || Math.abs(la) > 90 || Math.abs(lo) > 180; }).length;
        const years = Object.keys(byYear).sort();
        const last = parseInt($('lastInput').value, 10);
        const unit = $('unitInput').value || '';
        const chips = years.map(y => `<span class="px-2.5 py-1 rounded-lg text-xs ${(!last || +y <= last) ? 'bg-indigo-500/15 text-indigo-200' : 'bg-gray-700/60 text-gray-300 border border-dashed border-gray-500'}" title="${+y <= last ? 'Actual' : 'Forecast'}">${y}: ${fmt(byYear[y])}</span>`).join(' ');
        const problems = [];
        if (!plants.length) problems.push('No plants for this product in the Plants sheet.');
        if (!values.length) problems.push('No rows for this product in the Capacity sheet.');
        if (unknown) problems.push(unknown + ' Capacity rows use a Plant ID that is not in the Plants sheet.');
        if (over) problems.push(over + ' Capacity rows have production above capacity.');
        if (badLoc) problems.push(badLoc + ' plants have a missing or invalid latitude/longitude.');
        $('filePreview').innerHTML = `<div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-sm">
                ${[['Plants', plants.length], ['Countries', countries.size], ['Companies', companies.size], ['Yearly rows', values.length], ['Projects', projects.length]].map(([l, v]) =>
                `<div class="bg-gray-800/60 border border-gray-700 rounded-xl px-4 py-3"><p class="text-xs text-gray-500">${l}</p><p class="text-gray-200 mt-0.5">${esc(v)}</p></div>`).join('')}
            </div>
            <div class="text-xs text-gray-400 leading-7">Global capacity per year${unit ? ' (' + esc(unit) + ')' : ''}, forecast years dashed: ${chips || '<span class="text-rose-300">none</span>'}</div>
            ${problems.length ? `<ul class="text-xs text-rose-400 list-disc pl-5 space-y-0.5">${problems.map(p => `<li>${esc(p)}</li>`).join('')}</ul><p class="text-xs text-rose-400">Fix these in the file before saving.</p>`
                : '<p class="text-xs text-gray-500">Looks right. Every row is checked again when you save; any problem is listed before anything is saved.</p>'}`;
        $('filePreview').classList.remove('hidden');
    }
    $('productCode').addEventListener('change', () => choose(true));
    $('lastInput').addEventListener('change', () => choose(false));

    $('capForm').addEventListener('submit', e => {
        if (reading) { e.preventDefault(); hint.textContent = 'Please wait until the workbook has been read.'; return; }
        submitBtn.disabled = true; submitBtn.textContent = 'Saving…';
    });
})();
</script>
