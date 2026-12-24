{{--
  Arena market form (create and edit). Variables: $market ArenaMarket|null, $categories Collection
--}}
@php
    $isEdit = (bool) $market;
    $input = 'w-full bg-gray-800 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500';
    $weights = old('weights', $market ? $market->weightsOrDefault() : \App\Models\ArenaMarket::$defaultWeights);
    $scales = old('scales', $market ? $market->scalesOrDefault() : \App\Models\ArenaMarket::$defaultScales);
    $stats = $market->stats ?? [];
    $report = $market?->report;
    $oldReportId = old('report_id', $market->report_id ?? null);
    if ($oldReportId && (!$report || $report->id != $oldReportId)) {
        $report = \App\Models\ReportList::with('reportCategory:id,name')->find($oldReportId);
    }
    $help = [
        'dominance' => ['HHI', 'How much the top players hold. HHI at or above this value scores 100.'],
        'volatility' => ['share points', 'Share changing hands each year. At or above this value scores 100.'],
        'churn' => ['ratio', '(Entries + exits) / active companies. At or above this value scores 100.'],
        'price' => ['% change', 'From Price Tracker. A fall this large scores 100, a rise this large scores 0, no change 50.'],
        'imports' => ['% of market', 'From Trade Data. Import share at or above this value scores 100. Left out when empty.'],
    ];
@endphp

<form action="{{ $isEdit ? route('admin.arena.update', $market) : route('admin.arena.store') }}" method="POST" id="arenaForm" enctype="multipart/form-data">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <div class="space-y-8">

        {{-- 1. Linked report --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-4">
            <div>
                <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">1. Linked report <span class="normal-case text-gray-500 font-normal">(optional)</span></h2>
                <p class="text-xs text-gray-500 mt-1">When a report is linked, the market page offers it and the category is taken from it.</p>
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

        {{-- 2. Market details --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">2. Market</h2>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Market name shown on the website <span class="text-rose-400">*</span></label>
                <input type="text" name="name" id="nameInput" value="{{ old('name', $market->name ?? '') }}" required maxlength="255" class="{{ $input }} @error('name') border-rose-500 @enderror" placeholder="e.g. Japan Forklift Market">
                <p class="text-xs text-gray-500 mt-1">@if($isEdit) Page address: <span class="text-gray-400">/arena/{{ $market->slug }}</span> (stays the same if you change the name). @else Filled from the file if left empty. The page address is created from the name. @endif</p>
                @error('name')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Category</label>
                    <input type="text" name="category" id="categoryInput" list="arenaCats" value="{{ old('category', $market->category ?? '') }}" maxlength="255" class="{{ $input }}" placeholder="From the linked report">
                    <datalist id="arenaCats">@foreach($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Geography</label>
                    <input type="text" name="geography" id="geoInput" value="{{ old('geography', $market->geography ?? '') }}" maxlength="100" class="{{ $input }}" placeholder="e.g. Japan, Global">
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Unit of market size <span class="text-rose-400">*</span></label>
                    <input type="text" name="unit" id="unitInput" value="{{ old('unit', $market->unit ?? 'USD m') }}" required maxlength="30" class="{{ $input }}">
                </div>
            </div>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Short description <span class="text-gray-500 text-xs">(shown under the market name)</span></label>
                <textarea name="summary" rows="3" maxlength="2000" class="{{ $input }} resize-y" placeholder="Who leads, who is gaining, and what is changing the competitive picture.">{{ old('summary', $market->summary ?? '') }}</textarea>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Data shown free <span class="text-rose-400">*</span></label>
                    <select name="open_percent" class="{{ $input }}">
                        @foreach(\App\Models\ArenaMarket::$openPercents as $p)
                            <option value="{{ $p }}" {{ (int) old('open_percent', $market->open_percent ?? 20) === $p ? 'selected' : '' }}>{{ $p }}%</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">About this share of company figures is shown; the rest shows XXXX until the visitor sends the request form.</p>
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Order in the list</label>
                    <input type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $market->sort_order ?? 0) }}" class="{{ $input }}">
                    <p class="text-xs text-gray-500 mt-1">Lower numbers come first.</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" id="isActiveToggle" {{ old('is_active', $market->is_active ?? true) ? 'checked' : '' }} class="sr-only peer">
                    <div class="w-11 h-6 bg-gray-700 rounded-full peer peer-checked:bg-indigo-600 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                </label>
                <label for="isActiveToggle" class="text-sm text-gray-300 cursor-pointer">Active (visible on the website once data is uploaded)</label>
            </div>
        </div>

        {{-- 3. Data file --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">3. Data file</h2>
                    <p class="text-xs text-gray-500 mt-1 max-w-xl">Upload the Arena workbook (.xlsx). It can hold several markets: choose which one belongs to this page. Company Shares is required; Market Size, Entries &amp; Exits and Price &amp; Imports are used when present.
                        @if($isEdit) A new file <b class="text-amber-300">replaces all data</b> of this market. Leave it empty to keep the current data. @endif
                    </p>
                </div>
                <a href="{{ route('admin.arena.template') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm border border-gray-600 text-gray-300 hover:border-indigo-500 hover:text-white whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download upload format
                </a>
            </div>

            @if($isEdit && !empty($stats))
                <div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-sm">
                    @foreach([
                        ['Market ID', $market->market_code ?: '—'],
                        ['Years', ($stats['first_year'] ?? '') . '–' . ($stats['last_year'] ?? '')],
                        ['Named companies', $stats['companies'] ?? 0],
                        ['Top 3 share ' . ($stats['last_year'] ?? ''), isset($stats['cr3']) ? $stats['cr3'] . '%' : '—'],
                        ['Intensity ' . ($stats['last_year'] ?? ''), isset($stats['score']) ? $stats['score'] . ' · ' . \App\Services\ArenaScoreService::band($stats['score'])[0] : '—'],
                    ] as [$label, $value])
                        <div class="bg-gray-800/60 border border-gray-700 rounded-xl px-4 py-3">
                            <p class="text-xs text-gray-500">{{ $label }}</p>
                            <p class="text-gray-200 mt-0.5">{{ $value }}</p>
                        </div>
                    @endforeach
                </div>
                <a href="{{ route('admin.arena.export', $market) }}" class="text-xs text-indigo-400 hover:text-indigo-300">Download stored company shares (CSV)</a>
            @endif

            <input type="file" name="data_file" id="dataFile" accept=".xlsx,.xls" {{ $isEdit ? '' : 'required' }}
                   class="block w-full text-sm text-gray-300 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-medium file:bg-indigo-600 file:text-white hover:file:bg-indigo-500 file:cursor-pointer">
            @foreach(['markets', 'sizes', 'shares', 'events', 'signals', 'settings'] as $s)
                <textarea name="sheets[{{ $s }}]" id="sheet_{{ $s }}" class="hidden"></textarea>
            @endforeach
            <div id="codeRow" class="hidden">
                <label class="block text-sm text-gray-300 mb-1.5">Market in this file <span class="text-rose-400">*</span></label>
                <select name="market_code" id="marketCode" class="{{ $input }}"></select>
            </div>
            <div id="filePreview" class="hidden space-y-3"></div>
        </div>

        {{-- 4. Intensity score --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-4">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">4. Intensity score</h2>
                    <p class="text-xs text-gray-500 mt-1 max-w-xl">Five signals, each scored 0–100 (higher = harder to compete), weighted into one score for this market. Weights must add up to 100.</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" id="useFileSettings" class="hidden px-3 py-1.5 rounded-lg text-xs border border-gray-600 text-gray-300 hover:border-indigo-500">Use the file's settings</button>
                    <button type="button" id="resetSettings" class="px-3 py-1.5 rounded-lg text-xs border border-gray-600 text-gray-300 hover:border-indigo-500">Reset to standard</button>
                </div>
            </div>
            <div class="overflow-x-auto rounded-xl border border-gray-800">
                <table class="w-full text-sm text-gray-200">
                    <thead class="bg-gray-800/60 text-gray-400 text-xs uppercase tracking-wider">
                        <tr><th class="px-4 py-2.5 text-left">Signal</th><th class="px-4 py-2.5 text-left w-28">Weight (%)</th><th class="px-4 py-2.5 text-left w-36">Full score at</th><th class="px-4 py-2.5 text-left">Meaning</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-800">
                        @foreach(\App\Models\ArenaMarket::$components as $k => $label)
                            <tr>
                                <td class="px-4 py-2.5 font-medium whitespace-nowrap">{{ $label }}</td>
                                <td class="px-4 py-2"><input type="number" step="0.5" min="0" max="100" name="weights[{{ $k }}]" data-w="{{ $k }}" value="{{ $weights[$k] + 0 }}" class="{{ $input }} !py-1.5" style="width:6rem"></td>
                                <td class="px-4 py-2"><div class="flex items-center gap-2"><input type="number" step="any" min="0" name="scales[{{ $k }}]" data-s="{{ $k }}" value="{{ $scales[$k] + 0 }}" class="{{ $input }} !py-1.5" style="width:7rem;flex:none"><span class="text-xs text-gray-500 whitespace-nowrap">{{ $help[$k][0] }}</span></div></td>
                                <td class="px-4 py-2 text-xs text-gray-400">{{ $help[$k][1] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-sm" id="weightTotal"></p>
            @error('weights')<p class="text-rose-400 text-xs">{{ $message }}</p>@enderror
            <p class="text-xs text-gray-500">Bands: below 40 moderate · 40–55 elevated · 55–70 high · 70 and above intense. Changing the weights recalculates this market's scores when you save.</p>
        </div>

        {{-- 5. SEO --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">5. Search engines <span class="normal-case text-gray-500 font-normal">(optional)</span></h2>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">SEO title</label>
                <input type="text" name="seo_title" maxlength="255" value="{{ old('seo_title', $market->seo_title ?? '') }}" class="{{ $input }}" placeholder="Left empty: “{market}: Market Share & Competitive Intensity | Epignosis Arena”">
            </div>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Meta description</label>
                <textarea name="seo_description" rows="2" maxlength="500" class="{{ $input }} resize-y" placeholder="Left empty: the short description is used.">{{ old('seo_description', $market->seo_description ?? '') }}</textarea>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" id="submitBtn" class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white text-sm font-semibold rounded-xl transition-all shadow-lg disabled:opacity-50">
                {{ $isEdit ? 'Save changes' : 'Create Arena market' }}
            </button>
            <a href="{{ route('admin.arena.index') }}" class="px-6 py-2.5 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Cancel</a>
            <span id="submitHint" class="text-xs text-rose-400"></span>
        </div>
    </div>
</form>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
(function () {
    const IS_EDIT = @json($isEdit);
    const STD_W = @json(\App\Models\ArenaMarket::$defaultWeights);
    const STD_S = @json(\App\Models\ArenaMarket::$defaultScales);
    const SEARCH_URL = @json(route('admin.arena.report-search'));
    const CURRENT_CODE = @json(old('market_code', $market->market_code ?? ''));
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const submitBtn = $('submitBtn'), hint = $('submitHint');
    let book = null, fileSettings = null, reading = false;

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
                    <span class="text-gray-100">${esc(x.name)}</span><br><span class="text-xs text-gray-500">${esc(x.category || 'No category')} · ${esc(x.type || '')}${x.arena ? ' · <span class="text-amber-400">already in Arena: ' + esc(x.arena) + '</span>' : ''}</span></button>`).join('')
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
        if (b.dataset.cat && !$('categoryInput').value) $('categoryInput').value = b.dataset.cat;
        $('reportChosen').classList.remove('hidden'); $('reportSearchBox').classList.add('hidden');
        $('reportResults').classList.add('hidden'); $('reportSearch').value = '';
    });
    $('reportClear').addEventListener('click', () => {
        $('reportId').value = ''; $('reportChosen').classList.add('hidden'); $('reportSearchBox').classList.remove('hidden'); $('reportSearch').focus();
    });
    document.addEventListener('click', e => { if (!e.target.closest('#reportSearchBox')) $('reportResults').classList.add('hidden'); });

    // ---------- weights ----------
    function total() {
        let t = 0; document.querySelectorAll('[data-w]').forEach(i => t += parseFloat(i.value) || 0);
        const ok = Math.abs(t - 100) < 0.01;
        $('weightTotal').innerHTML = ok ? '<span class="text-emerald-400">Total weight: 100 ✓</span>' : '<span class="text-rose-400">Total weight: ' + (+t.toFixed(2)) + ' (must be 100)</span>';
        return ok;
    }
    function setSettings(w, s) {
        for (const k in w) { const i = document.querySelector(`[data-w="${k}"]`); if (i) i.value = w[k]; }
        for (const k in s) { const i = document.querySelector(`[data-s="${k}"]`); if (i) i.value = s[k]; }
        total();
    }
    document.querySelectorAll('[data-w]').forEach(i => i.addEventListener('input', total));
    $('resetSettings').addEventListener('click', () => setSettings(STD_W, STD_S));
    $('useFileSettings').addEventListener('click', () => fileSettings && setSettings(fileSettings.w, fileSettings.s));
    total();

    // ---------- reading the workbook ----------
    function cellText(c) {
        if (c instanceof Date) { const d = new Date(c.getTime() + 12 * 3600e3); return d.toISOString().slice(0, 10); }
        if (typeof c === 'number') return String(+c.toFixed(8));
        return c === null || c === undefined ? '' : String(c).trim();
    }
    const toCsv = rows => rows.map(r => r.map(v => /[",\n\r]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v).join(',')).join('\n');
    function kindOf(name) {
        const n = name.toLowerCase();
        if (n.includes('read') || n.includes('check')) return null;
        if (n.includes('share')) return 'shares';
        if (n.includes('size')) return 'sizes';
        if (n.includes('entr') || n.includes('exit') || n.includes('event')) return 'events';
        if (n.includes('price') || n.includes('import')) return 'signals';
        if (n.includes('setting') || n.includes('weight')) return 'settings';
        if (n.includes('market')) return 'markets';
        return null;
    }
    // rows of a sheet as objects keyed by lower-case header (first row that has "market id")
    function records(rows) {
        const hi = rows.findIndex(r => r.some(c => /market\s*id/i.test(c)));
        if (hi < 0) return [];
        const h = rows[hi].map(c => c.toLowerCase());
        return rows.slice(hi + 1).filter(r => r.some(c => c !== '')).map(r => Object.fromEntries(h.map((k, i) => [k, r[i]])));
    }
    const pick = (o, re) => { for (const k in o) if (re.test(k)) return o[k]; return ''; };

    $('dataFile').addEventListener('change', async function () {
        ['markets', 'sizes', 'shares', 'events', 'signals', 'settings'].forEach(k => $('sheet_' + k).value = '');
        $('codeRow').classList.add('hidden'); $('filePreview').classList.add('hidden'); $('useFileSettings').classList.add('hidden');
        book = null; fileSettings = null;
        const file = this.files[0];
        if (!file) return;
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
            if (!book.shares) throw new Error('The "Company Shares" sheet was not found.');
            // markets in the file
            const markets = records(book.markets || []).map(r => ({ code: pick(r, /market\s*id/), name: pick(r, /market\s*name/), category: pick(r, /category/), geo: pick(r, /geograph/), unit: pick(r, /unit/) })).filter(m => m.code);
            const shareCodes = [...new Set(records(book.shares).map(r => pick(r, /market\s*id/)).filter(Boolean))];
            shareCodes.forEach(c => { if (!markets.some(m => m.code.toUpperCase() === c.toUpperCase())) markets.push({ code: c, name: '', category: '', geo: '', unit: '' }); });
            if (!markets.length) throw new Error('No Market ID was found in the file.');
            const want = (CURRENT_CODE || '').toUpperCase();
            $('marketCode').innerHTML = markets.map(m => `<option value="${esc(m.code)}" ${m.code.toUpperCase() === want ? 'selected' : ''}>${esc(m.code)}${m.name ? ' — ' + esc(m.name) : ''}</option>`).join('');
            $('marketCode').dataset.markets = JSON.stringify(markets);
            $('codeRow').classList.remove('hidden');
            // score settings in the file
            const st = book.settings || [];
            const w = {}, s = {}, map = { dominan: 'dominance', volatil: 'volatility', entr: 'churn', price: 'price', import: 'imports' };
            st.forEach(r => { const n = (r[0] || '').toLowerCase(); for (const k in map) if (n.includes(k)) { if (r[1] !== '' && !isNaN(+r[1])) w[map[k]] = +r[1]; if (r[2] !== '' && !isNaN(+r[2]) && +r[2] > 0) s[map[k]] = +r[2]; } });
            if (Object.keys(w).length === 5) { fileSettings = { w, s }; $('useFileSettings').classList.remove('hidden'); if (!IS_EDIT) setSettings(w, s); }
            choose();
            hint.textContent = '';
        } catch (e) {
            hint.textContent = 'This file could not be used: ' + e.message;
            book = null;
        }
        reading = false; submitBtn.disabled = !book;
    });

    // Preview of the chosen market: years, companies and the share check per year
    function choose() {
        if (!book) return;
        const code = $('marketCode').value, up = code.toUpperCase();
        const meta = (JSON.parse($('marketCode').dataset.markets || '[]')).find(m => m.code.toUpperCase() === up) || {};
        if (meta.name && !$('nameInput').value) $('nameInput').value = meta.name;
        if (meta.category && !$('categoryInput').value) $('categoryInput').value = meta.category;
        if (meta.geo && !$('geoInput').value) $('geoInput').value = meta.geo;
        if (meta.unit && (!$('unitInput').value || (!IS_EDIT && $('unitInput').value === 'USD m'))) $('unitInput').value = meta.unit;
        const rows = records(book.shares).filter(r => String(pick(r, /market\s*id/)).toUpperCase() === up);
        const byYear = {}, companies = new Set();
        rows.forEach(r => {
            const y = String(pick(r, /year/)).slice(0, 4), v = parseFloat(String(pick(r, /share/)).replace(/[,%\s]/g, ''));
            if (!/^\d{4}$/.test(y)) return;
            byYear[y] = byYear[y] || { total: 0, named: 0 };
            byYear[y].total += isNaN(v) ? 0 : v;
            if (!/^others?$/i.test(String(pick(r, /group/))) && v > 0) byYear[y].named++;
            companies.add(String(pick(r, /company/)).toLowerCase());
        });
        const years = Object.keys(byYear).sort();
        const cnt = k => records(book[k] || []).filter(r => String(pick(r, /market\s*id/)).toUpperCase() === up).length;
        let bad = 0;
        const chips = years.map(y => { const t = byYear[y].total, ok = Math.abs(t - 100) <= 0.5 && byYear[y].named >= 3; if (!ok) bad++;
            return `<span class="px-2.5 py-1 rounded-lg text-xs ${ok ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300'}" title="${byYear[y].named} named companies">${y}: ${t.toFixed(1)}%</span>`; }).join(' ');
        $('filePreview').innerHTML = `<div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                ${[['Share rows', rows.length], ['Years', years.length ? years[0] + '–' + years[years.length - 1] : '—'], ['Companies', companies.size], ['Entries/exits · price rows', cnt('events') + ' · ' + cnt('signals')]].map(([l, v]) =>
                `<div class="bg-gray-800/60 border border-gray-700 rounded-xl px-4 py-3"><p class="text-xs text-gray-500">${l}</p><p class="text-gray-200 mt-0.5">${esc(v)}</p></div>`).join('')}
            </div>
            <div class="text-xs text-gray-400">Shares per year (must add up to 100, with at least 3 named companies): ${chips || '<span class="text-rose-300">no share rows for this market</span>'}</div>
            <p class="text-xs ${bad || !rows.length ? 'text-rose-400' : 'text-gray-500'}">${bad || !rows.length ? 'Fix the red years in the file before saving.' : 'Looks right. Every row is checked again when you save; any problem is listed before anything is saved.'}</p>`;
        $('filePreview').classList.remove('hidden');
    }
    $('marketCode').addEventListener('change', choose);

    $('arenaForm').addEventListener('submit', e => {
        if (reading) { e.preventDefault(); hint.textContent = 'Please wait until the workbook has been read.'; return; }
        if (!total()) { e.preventDefault(); hint.textContent = 'The score weights must add up to 100.'; return; }
        submitBtn.disabled = true; submitBtn.textContent = 'Saving…';
    });
})();
</script>
