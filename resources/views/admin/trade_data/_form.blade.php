{{--
  Shared form for create and edit.
  Variables: $dataset TradeDataset|null, $hsLines array hs_code => product (stored data, edit only)
--}}
@php
    $isEdit = (bool) $dataset;
    $input = 'w-full bg-gray-800 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500';
    $openSelected = old('open_hs_codes', $dataset->open_hs_codes ?? []);
    $stats = $dataset->stats ?? [];
@endphp

<form action="{{ $isEdit ? route('admin.trade-datasets.update', $dataset) : route('admin.trade-datasets.store') }}"
      method="POST" id="tradeForm" enctype="multipart/form-data">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <div class="space-y-8">

        {{-- 1. Page details --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">1. Page details</h2>

            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Title shown on the website <span class="text-rose-400">*</span></label>
                <input type="text" name="title" value="{{ old('title', $dataset->title ?? '') }}" required maxlength="255"
                       class="{{ $input }} @error('title') border-rose-500 @enderror" placeholder="e.g. India Electronics & Machinery Trade Data">
                <p class="text-xs text-gray-500 mt-1">
                    @if($isEdit) Page address: <span class="text-gray-400">/trade-data/{{ $dataset->slug }}</span> (stays the same if you change the title).
                    @else The page address is created from the title. @endif
                </p>
                @error('title')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Short description <span class="text-gray-500 text-xs">(shown under the title)</span></label>
                <textarea name="summary" rows="3" maxlength="2000" class="{{ $input }} resize-y"
                          placeholder="Monthly customs-level import and export values, volumes, partner countries, ports and shipment records by HS code.">{{ old('summary', $dataset->summary ?? '') }}</textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Reporting country <span class="text-rose-400">*</span></label>
                    <input type="text" name="reporter_country" value="{{ old('reporter_country', $dataset->reporter_country ?? 'India') }}" required maxlength="100" class="{{ $input }}">
                    <p class="text-xs text-gray-500 mt-1">The country whose imports and exports are in the file.</p>
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Data shown free <span class="text-rose-400">*</span></label>
                    <select name="open_percent" class="{{ $input }}">
                        @foreach(\App\Models\TradeDataset::$openPercents as $p)
                            <option value="{{ $p }}" {{ (int) old('open_percent', $dataset->open_percent ?? 20) === $p ? 'selected' : '' }}>{{ $p }}%</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">The rest shows XXXX until the visitor sends the request form.</p>
                </div>
                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Order in the list</label>
                    <input type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $dataset->sort_order ?? 0) }}" class="{{ $input }}">
                    <p class="text-xs text-gray-500 mt-1">Lower numbers come first.</p>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" id="isActiveToggle"
                           {{ old('is_active', $dataset->is_active ?? true) ? 'checked' : '' }} class="sr-only peer">
                    <div class="w-11 h-6 bg-gray-700 rounded-full peer peer-checked:bg-indigo-600 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                </label>
                <label for="isActiveToggle" class="text-sm text-gray-300 cursor-pointer">Active (visible on the website once data is uploaded)</label>
            </div>
        </div>

        {{-- 2. Data file --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">2. Data file</h2>
                    <p class="text-xs text-gray-500 mt-1 max-w-xl">
                        Upload the Trade Data Export workbook (.xlsx) with the sheets <b class="text-gray-300">Monthly Trade</b> (required),
                        <b class="text-gray-300">Partner Split</b>, <b class="text-gray-300">Shipments</b> and <b class="text-gray-300">Read Me</b>.
                        HS Summary and Lead Fields are ignored: the website works them out from the data. The file itself is saved to S3 and listed under Upload history.
                        @if($isEdit) A new file <b class="text-amber-300">replaces all data</b> of this page. Leave it empty to keep the current data. @endif
                    </p>
                </div>
                <a href="{{ route('admin.trade-datasets.template') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm border border-gray-600 text-gray-300 hover:border-indigo-500 hover:text-white whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download upload format
                </a>
            </div>

            @if($isEdit && !empty($stats))
                <div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-sm">
                    @foreach([
                        ['HS lines', $stats['hs_lines'] ?? 0],
                        ['Months', ($stats['months'] ?? 0) . (!empty($stats['month_from']) ? ' (' . \Carbon\Carbon::parse($stats['month_from'] . '-01')->format('M Y') . ' – ' . \Carbon\Carbon::parse($stats['month_to'] . '-01')->format('M Y') . ')' : '')],
                        ['Partner countries', $stats['partners'] ?? 0],
                        ['Shipments', number_format($stats['shipments'] ?? 0)],
                        ['Flows', implode(', ', $stats['flows'] ?? []) ?: '—'],
                    ] as [$label, $value])
                        <div class="bg-gray-800/60 border border-gray-700 rounded-xl px-4 py-3">
                            <p class="text-xs text-gray-500">{{ $label }}</p>
                            <p class="text-gray-200 mt-0.5">{{ $value }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-3 text-xs">
                    <span class="text-gray-500">Check what is stored:</span>
                    <a href="{{ route('admin.trade-datasets.export', [$dataset, 'sheet' => 'monthly']) }}" class="text-indigo-400 hover:text-indigo-300">Monthly (CSV)</a>
                    <a href="{{ route('admin.trade-datasets.export', [$dataset, 'sheet' => 'partner']) }}" class="text-indigo-400 hover:text-indigo-300">Partners (CSV)</a>
                    <a href="{{ route('admin.trade-datasets.export', [$dataset, 'sheet' => 'shipments']) }}" class="text-indigo-400 hover:text-indigo-300">Shipments (CSV)</a>
                </div>
            @endif

            <div>
                <input type="file" name="data_file" id="dataFile" accept=".xlsx,.xls" {{ $isEdit ? '' : 'required' }}
                       class="block w-full text-sm text-gray-300 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-medium file:bg-indigo-600 file:text-white hover:file:bg-indigo-500 file:cursor-pointer">
                @foreach(['monthly', 'partner', 'shipments', 'readme'] as $s)
                    <textarea name="sheets[{{ $s }}]" id="sheet_{{ $s }}" class="hidden"></textarea>
                @endforeach
                <div id="filePreview" class="hidden mt-4 space-y-3"></div>
            </div>
        </div>

        {{-- 3. HS lines shown in full --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-4">
            <div>
                <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">3. HS lines shown in full</h2>
                <p class="text-xs text-gray-500 mt-1">These lines show all their figures as free samples. On every other line only the latest months, a few partner rows and every fifth shipment are shown. If you tick none, the smallest lines (about the free share) are picked for you.</p>
            </div>
            <div id="hsList" class="grid grid-cols-1 md:grid-cols-2 gap-2">
                @forelse($hsLines as $code => $product)
                    <label class="flex items-center gap-3 bg-gray-800/60 border border-gray-700 rounded-xl px-4 py-2.5 text-sm text-gray-200 cursor-pointer hover:border-gray-500">
                        <input type="checkbox" name="open_hs_codes[]" value="{{ $code }}" {{ in_array((string) $code, array_map('strval', $openSelected), true) ? 'checked' : '' }}
                               class="w-4 h-4 rounded border-gray-600 bg-gray-900 text-indigo-500 focus:ring-indigo-500">
                        <span class="text-gray-400 tabular-nums">{{ $code }}</span><span class="truncate">{{ $product }}</span>
                    </label>
                @empty
                    <p class="text-sm text-gray-500" id="hsEmpty">The HS lines appear here after you choose the data file.</p>
                @endforelse
            </div>
        </div>

        {{-- 4. SEO --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">4. Search engines <span class="normal-case text-gray-500 font-normal">(optional)</span></h2>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">SEO title</label>
                <input type="text" name="seo_title" maxlength="255" value="{{ old('seo_title', $dataset->seo_title ?? '') }}" class="{{ $input }}" placeholder="Left empty: “{title}: Import Export Data by HS Code | Epignosis Insights”">
            </div>
            <div>
                <label class="block text-sm text-gray-300 mb-1.5">Meta description</label>
                <textarea name="seo_description" rows="2" maxlength="500" class="{{ $input }} resize-y" placeholder="Left empty: the short description is used.">{{ old('seo_description', $dataset->seo_description ?? '') }}</textarea>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" id="submitBtn" class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white text-sm font-semibold rounded-xl transition-all shadow-lg disabled:opacity-50">
                {{ $isEdit ? 'Save changes' : 'Create trade data page' }}
            </button>
            <a href="{{ route('admin.trade-datasets.index') }}" class="px-6 py-2.5 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Cancel</a>
            <span id="submitHint" class="text-xs text-rose-400"></span>
        </div>
    </div>
</form>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
(function () {
    const fileInput = document.getElementById('dataFile');
    const preview = document.getElementById('filePreview');
    const hsList = document.getElementById('hsList');
    const submitBtn = document.getElementById('submitBtn');
    const hint = document.getElementById('submitHint');
    const openSelected = @json(array_map('strval', $openSelected));
    let reading = false;

    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    // Dates become YYYY-MM-DD; numbers lose float noise; everything else is trimmed text
    function cellText(c) {
        if (c instanceof Date) { const d = new Date(c.getTime() + 12 * 3600e3); return d.toISOString().slice(0, 10); }
        if (typeof c === 'number') return String(+c.toFixed(8));
        return c === null || c === undefined ? '' : String(c).trim();
    }
    const toCsv = rows => rows.map(r => r.map(v => /[",\n\r]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v).join(',')).join('\n');

    // Which sheet is which: by name first, then by its header row
    function kindOf(name, rows) {
        const n = name.toLowerCase();
        if (n.includes('summary') || n.includes('lead')) return null;
        if (n.includes('ship')) return 'shipments';
        if (n.includes('partner')) return 'partner';
        if (n.includes('month')) return 'monthly';
        if (n.includes('read')) return 'readme';
        const head = rows.slice(0, 10).map(r => r.join(' ').toLowerCase()).join(' ');
        if (/record|buyer|supplier|port/.test(head)) return 'shipments';
        if (/partner/.test(head)) return 'partner';
        if (/month/.test(head) && /hs/.test(head)) return 'monthly';
        return null;
    }

    function setBusy(b, msg) {
        reading = b;
        submitBtn.disabled = b;
        hint.textContent = msg || '';
    }

    fileInput.addEventListener('change', async function () {
        ['monthly', 'partner', 'shipments', 'readme'].forEach(k => document.getElementById('sheet_' + k).value = '');
        preview.classList.add('hidden');
        const file = this.files[0];
        if (!file) { setBusy(false); return; }
        setBusy(true, 'Reading the workbook…');
        try {
            const wb = XLSX.read(await file.arrayBuffer(), { type: 'array', cellDates: true });
            const found = {};
            for (const name of wb.SheetNames) {
                const rows = XLSX.utils.sheet_to_json(wb.Sheets[name], { header: 1, raw: true, defval: '' }).map(r => r.map(cellText));
                const kind = kindOf(name, rows);
                if (!kind || found[kind]) continue;
                found[kind] = { name, rows };
                document.getElementById('sheet_' + kind).value = toCsv(rows);
            }
            showPreview(found, file);
            setBusy(false, found.monthly ? '' : 'The Monthly Trade sheet was not found in this file.');
            if (!found.monthly) submitBtn.disabled = true;
        } catch (e) {
            setBusy(false, 'This file could not be read: ' + e.message);
            submitBtn.disabled = true;
        }
    });

    // Summary of what will be uploaded, and the HS lines to choose from
    function showPreview(found, file) {
        const label = { monthly: 'Monthly Trade', partner: 'Partner Split', shipments: 'Shipments', readme: 'Read Me' };
        const dataRows = f => f ? Math.max(0, f.rows.filter(r => r.some(c => c !== '')).length - 1) : 0;
        let html = '<div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">';
        for (const k of ['monthly', 'partner', 'shipments', 'readme']) {
            const f = found[k];
            html += `<div class="rounded-xl px-4 py-3 border ${f ? 'bg-emerald-500/10 border-emerald-500/30' : (k === 'monthly' ? 'bg-rose-500/10 border-rose-500/30' : 'bg-gray-800/60 border-gray-700')}">
                <p class="text-xs ${f ? 'text-emerald-300' : 'text-gray-500'}">${label[k]}${k === 'monthly' ? ' *' : ''}</p>
                <p class="text-gray-200 mt-0.5">${f ? (k === 'readme' ? 'found' : dataRows(f).toLocaleString() + ' rows') : 'not found'}</p></div>`;
        }
        html += '</div>';

        // HS lines and month range from the Monthly Trade sheet
        const lines = {};
        let from = '', to = '';
        if (found.monthly) {
            const rows = found.monthly.rows;
            const hi = rows.findIndex(r => r.some(c => /month/i.test(c)) && r.some(c => /hs/i.test(c)));
            if (hi >= 0) {
                const h = rows[hi].map(c => c.toLowerCase());
                const ci = re => h.findIndex(c => re.test(c));
                const cm = ci(/month|period/), ch = ci(/hs/), cp = ci(/product|description|commodity/);
                rows.slice(hi + 1).forEach(r => {
                    let hs = String(r[ch] || '').replace(/\D/g, '');
                    if (!hs) return;
                    if (hs.length % 2) hs = '0' + hs;
                    lines[hs] = lines[hs] || (cp >= 0 ? r[cp] : '');
                    const m = String(r[cm] || '').slice(0, 7);
                    if (/^\d{4}-\d{2}$/.test(m)) { if (!from || m < from) from = m; if (!to || m > to) to = m; }
                });
            }
        }
        const codes = Object.keys(lines).sort();
        html += `<p class="text-xs text-gray-400">${file.name} · ${codes.length} HS lines${from ? ' · ' + from + ' to ' + to : ''}. Every row is checked again when you save; any problem is listed before anything is saved.</p>`;
        preview.innerHTML = html;
        preview.classList.remove('hidden');

        if (codes.length) {
            hsList.innerHTML = codes.map(c => `<label class="flex items-center gap-3 bg-gray-800/60 border border-gray-700 rounded-xl px-4 py-2.5 text-sm text-gray-200 cursor-pointer hover:border-gray-500">
                <input type="checkbox" name="open_hs_codes[]" value="${esc(c)}" ${openSelected.includes(c) ? 'checked' : ''} class="w-4 h-4 rounded border-gray-600 bg-gray-900 text-indigo-500 focus:ring-indigo-500">
                <span class="text-gray-400 tabular-nums">${esc(c)}</span><span class="truncate">${esc(lines[c])}</span></label>`).join('');
        }
    }

    document.getElementById('tradeForm').addEventListener('submit', function (e) {
        if (reading) { e.preventDefault(); hint.textContent = 'Please wait until the workbook has been read.'; return; }
        submitBtn.disabled = true;
        submitBtn.textContent = 'Saving…';
    });
})();
</script>
