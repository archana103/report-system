{{--
  Shared form partial for create and edit.
  Variables:
    $tracker          PriceTracker|null
    $report           ReportList|null      (linked report)
    $availableReports Collection           (create without a report: Pricing Tracker reports that have no tracker yet)
    $regions          array key => label
    $units            array
    $summaries        Collection region => summary (edit only)
    $isEdit, $formAction, $method
--}}
@php
    $summaries = $summaries ?? collect();
    $selectedRegions = old('regions', $tracker
        ? $tracker->regionSeries->where('is_active', true)->pluck('region')->all()
        : []);
    $input = 'w-full bg-gray-800 border border-gray-700 text-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500';
@endphp

<form action="{{ $formAction }}" method="POST" id="trackerForm" enctype="multipart/form-data">
    @csrf
    @if($method === 'PUT') @method('PUT') @endif

    <div class="space-y-8">

        {{-- 1. Linked report --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-4">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">1. Linked Report</h2>

            @if($report)
                @unless($isEdit)<input type="hidden" name="report_id" value="{{ $report->id }}">@endunless
                <div class="bg-amber-500/10 border border-amber-500/30 rounded-xl px-5 py-3">
                    <p class="text-sm text-amber-300 font-medium">{{ $report->name }}</p>
                    <p class="text-xs text-amber-400/70 mt-0.5">
                        Category: {{ optional($report->reportCategory)->name ?? '—' }} · Type: {{ $report->report_type }}
                    </p>
                </div>
            @elseif($isEdit)
                <div class="bg-gray-800/60 border border-gray-700 rounded-xl px-5 py-3 text-sm text-gray-400">
                    No report linked (the linked report may have been deleted).
                </div>
            @else
                <select name="report_id" id="reportSelect" class="{{ $input }} @error('report_id') border-rose-500 @enderror" required>
                    <option value="">Select a Pricing Tracker report</option>
                    @foreach($availableReports as $r)
                        <option value="{{ $r->id }}" data-name="{{ $r->name }}" {{ (string) old('report_id') === (string) $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                    @endforeach
                </select>
                @if($availableReports->isEmpty())
                    <p class="text-xs text-gray-500">Every report with type "Pricing Tracker" already has a tracker. Set a report's type to "Pricing Tracker" in the Report List to add a new one.</p>
                @endif
                @error('report_id')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
            @endif
        </div>

        {{-- 2. Commodity --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">2. Commodity</h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div class="md:col-span-2">
                    <label class="block text-sm text-gray-300 mb-1.5">Commodity name shown on the website <span class="text-rose-400">*</span></label>
                    <input type="text" name="name" id="nameInput"
                           value="{{ old('name', $tracker->name ?? ($report->name ?? '')) }}"
                           class="{{ $input }} @error('name') border-rose-500 @enderror"
                           placeholder="e.g. Green Hydrogen (LCOH)" required>
                    <p class="text-xs text-gray-500 mt-1">Keep it short. The page address is created from this name{{ $isEdit ? ' and stays the same after it is created' : '' }}.</p>
                    @error('name')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm text-gray-300 mb-1.5">Price unit <span class="text-rose-400">*</span></label>
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-gray-400 whitespace-nowrap">USD /</span>
                        <input type="text" name="unit" list="unitOptions"
                               value="{{ old('unit', $tracker->unit ?? '') }}"
                               class="{{ $input }} @error('unit') border-rose-500 @enderror"
                               placeholder="kg" required>
                    </div>
                    <datalist id="unitOptions">
                        @foreach($units as $u)<option value="{{ $u }}">@endforeach
                    </datalist>
                    @error('unit')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label class="block text-sm text-gray-300 mb-1.5">What's driving prices <span class="text-gray-500 text-xs">(one point per line, 3–5 recommended)</span></label>
                <textarea name="drivers" rows="4" class="{{ $input }} resize-y @error('drivers') border-rose-500 @enderror"
                          placeholder="Electrolyser capex and utilisation&#10;Renewable power purchase prices&#10;Subsidy and offtake programmes across key markets">{{ old('drivers', $tracker ? $tracker->getDriversAsText() : '') }}</textarea>
                @error('drivers')<p class="text-rose-400 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="flex items-center gap-3">
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" id="isActiveToggle"
                           {{ old('is_active', $tracker->is_active ?? true) ? 'checked' : '' }}
                           class="sr-only peer">
                    <div class="w-11 h-6 bg-gray-700 rounded-full peer peer-checked:bg-indigo-600 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                </label>
                <label for="isActiveToggle" class="text-sm text-gray-300 cursor-pointer">Active (visible on the website once price data is uploaded)</label>
            </div>
        </div>

        {{-- 3. Regions and price files --}}
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">3. Regions & Price Files</h2>
                    <p class="text-xs text-gray-500 mt-1 max-w-xl">
                        Tick the region, choose the country whose prices are in the file, and upload the Epignosis upload file (.xlsx): sheets
                        <span class="text-gray-300">Monthly Data</span>, <span class="text-gray-300">Weekly Data</span> (optional) and <span class="text-gray-300">Details</span>.
                        The Details sheet fills in the name, unit, drivers and country for you. A plain .csv with Month, Pricing in Dollar, Pricing Growth Rate in Percentage also works (monthly only).
                        On the website, the latest month (up to {{ now()->format('M Y') }}) and any later months (forecasts) are locked until the visitor fills in the form; older months are free.
                        Re-uploading updates the months in the file and keeps the rest.
                    </p>
                </div>
                <a href="{{ route('admin.price-trackers.template') }}" class="text-xs text-indigo-400 hover:text-indigo-300 whitespace-nowrap border border-indigo-500/30 rounded-lg px-3 py-1.5">Download template</a>
            </div>

            <div class="space-y-4">
                @foreach($regions as $key => $label)
                    @php
                        $isChecked = in_array($key, $selectedRegions, true);
                        $sum = $summaries[$key] ?? null;
                        $last = $sum['last_import'] ?? null;
                    @endphp
                    <div class="border rounded-xl overflow-hidden {{ $errors->has("price_files.$key") ? 'border-rose-500/60' : 'border-gray-700/60' }}">
                        <label class="flex items-center gap-3 px-5 py-3 cursor-pointer hover:bg-white/5 transition-colors flex-wrap" for="region_{{ $key }}">
                            <input type="checkbox" name="regions[]" id="region_{{ $key }}" value="{{ $key }}" {{ $isChecked ? 'checked' : '' }}
                                   class="w-4 h-4 rounded border-gray-600 bg-gray-800 text-indigo-500 focus:ring-indigo-500 region-checkbox"
                                   data-target="panel_{{ $key }}">
                            <span class="text-sm text-white font-medium">{{ $label }}</span>
                            @if($sum && $sum['count'])
                                <span class="ml-auto text-xs text-emerald-400 bg-emerald-500/10 px-2 py-0.5 rounded-lg">
                                    {{ $sum['count'] }} months · {{ $sum['first'] }} – {{ $sum['last'] }}
                                    @if($sum['locked']) · {{ $sum['locked'] }} locked @endif
                                    @if(!empty($sum['weeks'])) · {{ $sum['weeks'] }} weeks @endif
                                </span>
                            @endif
                        </label>

                        <div id="panel_{{ $key }}" class="px-5 pb-4 space-y-3 {{ $isChecked || $errors->has("price_files.$key") ? '' : 'hidden' }}">
                            @php
                                $seriesRow = $tracker ? $tracker->regionSeries->firstWhere('region', $key) : null;
                                $countryVal = old("countries.$key", $seriesRow->country ?? '');
                                $countryList = $regionCountries[$key] ?? null;
                            @endphp
                            <div class="flex items-center gap-3 flex-wrap">
                                <label class="text-xs text-gray-400 w-44" for="country_{{ $key }}">Country (prices in this file)</label>
                                @if($countryList)
                                    <select name="countries[{{ $key }}]" id="country_{{ $key }}" class="bg-gray-800 border border-gray-700 text-white rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 min-w-[220px]">
                                        <option value="">Select country</option>
                                        @foreach($countryList as $c)
                                            <option value="{{ $c }}" {{ $countryVal === $c ? 'selected' : '' }}>{{ $c }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input type="text" name="countries[{{ $key }}]" id="country_{{ $key }}" value="{{ $countryVal }}" placeholder="e.g. Global average"
                                           class="bg-gray-800 border border-gray-700 text-white rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 min-w-[220px]">
                                @endif
                                <span class="text-xs text-gray-500">Other countries in this region open the sample form on the website.</span>
                            </div>
                            <div class="flex items-center gap-3 flex-wrap">
                                <input type="file" name="price_files[{{ $key }}]" accept=".xlsx,.xls,.csv"
                                       class="price-file text-sm text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-gray-700 file:text-gray-200 hover:file:bg-gray-600 cursor-pointer"
                                       data-region="{{ $key }}">
                                <button type="button" class="clear-file hidden text-xs text-gray-400 hover:text-white border border-gray-600 rounded-lg px-2 py-1" data-region="{{ $key }}" title="Clear the chosen file">✕ Clear file</button>
                                @if($sum && ($sum['count'] || !empty($sum['weeks'])) && $isEdit)
                                    <button type="submit" form="clearRegion_{{ $key }}"
                                            class="text-xs text-rose-400 hover:text-rose-300 border border-rose-500/30 hover:border-rose-400 rounded-lg px-2.5 py-1"
                                            onclick="return confirm('Remove all uploaded prices for {{ $label }} ({{ $sum['count'] }} months{{ !empty($sum['weeks']) ? ', ' . $sum['weeks'] . ' weeks' : '' }})? This cannot be undone. You can upload a new file afterwards.')">
                                        Remove uploaded data
                                    </button>
                                @endif
                                @if($last)
                                    <span class="text-xs text-gray-500">
                                        Last upload: {{ $last->original_filename }}, {{ $last->created_at->format('d M Y H:i') }}
                                        · <span class="{{ $last->status === 'completed' ? 'text-emerald-400' : ($last->status === 'removed' ? 'text-amber-400' : 'text-rose-400') }}">{{ $last->status }}</span>
                                    </span>
                                @endif
                            </div>
                            <textarea name="price_csv[{{ $key }}]" id="csv_{{ $key }}" class="hidden">{{ old("price_csv.$key") }}</textarea>
                            <textarea name="weekly_csv[{{ $key }}]" id="wcsv_{{ $key }}" class="hidden">{{ old("weekly_csv.$key") }}</textarea>
                            <div id="preview_{{ $key }}" class="text-xs"></div>
                            @error("price_files.$key")<p class="text-rose-400 text-xs whitespace-pre-line">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Submit --}}
        <div class="flex items-center gap-4 pt-2">
            <button type="submit" id="submitBtn"
                    class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white font-semibold text-sm rounded-xl transition-all shadow-lg disabled:opacity-40 disabled:cursor-not-allowed">
                {{ $isEdit ? 'Save Changes' : 'Create Tracker' }}
            </button>
            <a href="{{ route('admin.price-trackers.index') }}" class="px-6 py-2.5 border border-gray-600 hover:border-gray-500 text-gray-300 text-sm rounded-xl transition-all">Cancel</a>
            <span id="submitHint" class="text-xs text-rose-400"></span>
        </div>
    </div>
</form>

{{-- One small form per region for "Remove uploaded data" (kept outside the main form) --}}
@if($isEdit && $tracker)
    @foreach($tracker->regionSeries as $rs)
        <form id="clearRegion_{{ $rs->region }}" method="POST" action="{{ route('admin.price-trackers.clear-region', [$tracker, $rs->region]) }}" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endforeach
@endif

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
(function () {
    const CURRENT_MONTH = @json(now()->format('Y-m'));
    const CURRENT_WEEK = @json(now()->startOfWeek(\Carbon\Carbon::MONDAY)->format('Y-m-d'));
    const REGION_KEYS = @json(array_flip(array_map('strtolower', $regions)));
    const regionErrors = {};

    // Show / hide a region's upload panel
    document.querySelectorAll('.region-checkbox').forEach(cb => cb.addEventListener('change', function () {
        document.getElementById(this.dataset.target).classList.toggle('hidden', !this.checked);
    }));

    // Pre-fill the commodity name from the chosen report (create without report link)
    const reportSelect = document.getElementById('reportSelect');
    const nameInput = document.getElementById('nameInput');
    if (reportSelect && nameInput) {
        reportSelect.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.dataset.name && (!nameInput.value || nameInput.dataset.auto === '1')) {
                nameInput.value = opt.dataset.name;
                nameInput.dataset.auto = '1';
            }
        });
        nameInput.addEventListener('input', () => nameInput.dataset.auto = '0');
    }

    // ---- file reading ----------------------------------------------------
    function cellToText(c) {
        if (c instanceof Date) {
            const d = new Date(c.getTime() + 12 * 3600e3); // avoid time-zone rollover
            return d.getUTCFullYear() + '-' + String(d.getUTCMonth() + 1).padStart(2, '0');
        }
        if (typeof c === 'number') return String(+c.toFixed(8)); // drop float noise like 4.550000000000001
        return c === null || c === undefined ? '' : String(c).trim();
    }
    function toCsv(rows) {
        return rows.map(r => r.map(v => /[",\n\r]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v).join(',')).join('\n');
    }
    function weekCellText(c) {
        if (c instanceof Date) { const d = new Date(c.getTime() + 12 * 3600e3); return d.toISOString().slice(0, 10); }
        return cellToText(c);
    }
    // Reads the upload workbook: Monthly Data (required), Weekly Data (optional), Details (optional)
    function readWorkbook(buf) {
        const wb = XLSX.read(buf, { type: 'array', cellDates: true });
        const out = { monthly: '', weekly: '', details: null };
        const rowsOf = (n, f) => XLSX.utils.sheet_to_json(wb.Sheets[n], { header: 1, raw: true, defval: '' }).map(r => r.map(f || cellToText));
        for (const n of wb.SheetNames) {
            const ln = n.toLowerCase();
            if (ln.includes('week')) { out.weekly = toCsv(rowsOf(n, weekCellText)); continue; }
            if (ln.includes('detail')) {
                const d = {}; rowsOf(n).forEach(r => { if (r[0]) d[r[0].toLowerCase()] = r[1]; });
                const pick = k => Object.keys(d).find(x => x.startsWith(k));
                out.details = {
                    name: d[pick('commodity')] || '', region: d[pick('region')] || '', country: d[pick('country')] || '',
                    unit: d[pick('price unit')] || '',
                    drivers: [1, 2, 3, 4, 5].map(i => d['driver ' + i] || '').filter(Boolean)
                };
                continue;
            }
            if (!out.monthly) {
                const rows = rowsOf(n);
                if (rows.slice(0, 10).some(r => r.some(c => c.toLowerCase().includes('month')))) out.monthly = toCsv(rows);
            }
        }
        if (!out.monthly && !out.weekly) throw new Error('No "Monthly Data" or "Weekly Data" sheet was found.');
        return out;
    }

    // ---- checks (same rules as the server) ------------------------------
    const MONTHS = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'];
    function parseMonth(v) {
        v = String(v).trim().replace(/^["']|["']$/g, '');
        let y = null, m = null, x;
        if ((x = v.match(/^(\d{4})[-\/.](\d{1,2})(?:[-\/.](\d{1,2}))?(?:[ T].*)?$/))) { y = +x[1]; m = +x[2]; }
        else if ((x = v.match(/^(\d{1,2})[-\/.](\d{4})$/))) { y = +x[2]; m = +x[1]; }
        else if ((x = v.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})$/))) { const a = +x[1], b = +x[2]; y = +x[3]; m = a === 1 && b <= 12 ? b : (b === 1 && a <= 12 ? a : null); }
        else if ((x = v.match(/^([A-Za-z]{3,9})[\s\-\/',.]+(\d{2}|\d{4})$/))) { m = MONTHS.indexOf(x[1].slice(0,3).toLowerCase()) + 1 || null; y = +x[2]; }
        if (y !== null && y < 100) y += 2000;
        if (!y || !m || m < 1 || m > 12 || y < 1990 || y > 2100) return null;
        return y + '-' + String(m).padStart(2, '0');
    }
    function num(v) {
        v = String(v).trim().replace(/[,%$\s]/g, '').replace(/^\((.*)\)$/, '-$1');
        return v !== '' && !isNaN(v) ? parseFloat(v) : null;
    }
    function splitLine(line, d) {
        const out = []; let cur = '', q = false;
        for (let i = 0; i < line.length; i++) {
            const ch = line[i];
            if (q) { if (ch === '"') { if (line[i + 1] === '"') { cur += '"'; i++; } else q = false; } else cur += ch; }
            else if (ch === '"') q = true;
            else if (ch === d) { out.push(cur); cur = ''; }
            else cur += ch;
        }
        out.push(cur);
        return out;
    }
    function check(csv) {
        csv = csv.replace(/^\uFEFF/, '');
        const lines = csv.split(/\r\n|\r|\n/), errors = [], rows = [], seen = {};
        let skipped = 0;
        const d = (lines[0].split(';').length > lines[0].split(',').length) ? ';' : ',';
        const dec = v => d === ';' ? String(v).replace(/\./g, '').replace(',', '.') : v;
        let h = -1, cm = -1, cp = -1, cg = -1;
        for (let i = 0; i < Math.min(10, lines.length) && h < 0; i++) {
            const cells = splitLine(lines[i], d);
            cells.forEach((c, j) => { c = String(c).toLowerCase();
                if (cm < 0 && c.includes('month')) cm = j;
                else if (cg < 0 && /growth|%|change/.test(c)) cg = j;
                else if (cp < 0 && /pric|dollar|usd|value/.test(c)) cp = j; });
            if (cm >= 0) h = i; else { cp = cg = -1; }
        }
        if (h < 0 || cp < 0) return { errors: ['Header row not found. It must contain "Month" and "Pricing in Dollar".'], rows };
        const data = lines.slice(h + 1).map(l => splitLine(l, d));
        data.forEach((r, i) => {
            const rowNo = h + 2 + i;
            if (r.every(c => String(c).trim() === '')) return;
            r = r.map(c => String(c ?? '').trim());
            if ((r[cp] || '') === '' && (cg < 0 || (r[cg] || '') === '')) { skipped++; return; }
            const m = parseMonth(r[cm] || ''), p = num(dec(r[cp] || '')), g = cg >= 0 && r[cg] !== '' ? num(dec(r[cg])) : null;
            if (!m) return errors.push(`Row ${rowNo}: month "${r[cm]}" is not valid (use YYYY-MM).`);
            if (seen[m]) return errors.push(`Row ${rowNo}: ${m} appears more than once.`);
            if (p === null || p <= 0) return errors.push(`Row ${rowNo} (${m}): price "${r[cp]}" must be a number above 0.`);
            if (cg >= 0 && r[cg] !== '' && g === null) return errors.push(`Row ${rowNo} (${m}): growth rate "${r[cg]}" is not a number.`);
            seen[m] = 1; rows.push({ m, p, g });
        });
        if (!rows.length && !errors.length) errors.push('No price rows found under the header.');
        rows.sort((a, b) => a.m.localeCompare(b.m));
        return { errors, rows, skipped };
    }

    // Weekly sheet: same rules, dates moved to the Monday of their week
    function parseWeek(v) {
        v = String(v).trim(); let y, m, d, x;
        if ((x = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/))) { y = +x[1]; m = +x[2]; d = +x[3]; }
        else if ((x = v.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/))) { const a = +x[1], b = +x[2]; y = +x[3]; [d, m] = b > 12 ? [b, a] : [a, b]; }
        else return null;
        const dt = new Date(Date.UTC(y, m - 1, d));
        if (dt.getUTCMonth() !== m - 1 || y < 1990 || y > 2100) return null;
        const dow = (dt.getUTCDay() + 6) % 7; dt.setUTCDate(dt.getUTCDate() - dow);
        return dt.toISOString().slice(0, 10);
    }
    function checkWeekly(csv) {
        csv = csv.replace(/^\uFEFF/, '');
        const lines = csv.split(/\r\n|\r|\n/), errors = [], rows = [], seen = {};
        let skipped = 0, h = -1, cw = -1, cp = -1, cg = -1;
        for (let i = 0; i < Math.min(10, lines.length) && h < 0; i++) {
            splitLine(lines[i], ',').forEach((c, j) => { c = String(c).toLowerCase();
                if (cw < 0 && (c.includes('week') || c === 'date')) cw = j;
                else if (cg < 0 && /growth|%|change/.test(c)) cg = j;
                else if (cp < 0 && /pric|dollar|usd|value/.test(c)) cp = j; });
            if (cw >= 0) h = i; else { cp = cg = -1; }
        }
        if (h < 0 || cp < 0) return { errors: ['Weekly Data: header row not found.'], rows, skipped };
        lines.slice(h + 1).forEach((l, i) => {
            const r = splitLine(l, ',').map(c => String(c ?? '').trim()), rowNo = h + 2 + i;
            if (r.every(c => c === '')) return;
            if ((r[cp] || '') === '' && (cg < 0 || (r[cg] || '') === '')) { skipped++; return; }
            const w = parseWeek(r[cw] || ''), p = num(r[cp] || ''), g = cg >= 0 && r[cg] !== '' ? num(r[cg]) : null;
            if (!w) return errors.push(`Weekly row ${rowNo}: date "${r[cw]}" is not valid (use YYYY-MM-DD).`);
            if (seen[w]) return errors.push(`Weekly row ${rowNo}: week starting ${w} appears more than once.`);
            if (p === null || p <= 0) return errors.push(`Weekly row ${rowNo} (${w}): price "${r[cp]}" must be a number above 0.`);
            if (cg >= 0 && r[cg] !== '' && g === null) return errors.push(`Weekly row ${rowNo} (${w}): growth rate "${r[cg]}" is not a number.`);
            seen[w] = 1; rows.push({ w, p, g });
        });
        rows.sort((a, b) => a.w.localeCompare(b.w));
        return { errors, rows, skipped };
    }

    function label(m) { const [y, mo] = m.split('-'); return MONTHS[+mo - 1].replace(/^./, c => c.toUpperCase()) + ' ' + y; }

    function renderPreview(region, res, fileName, wres, notes) {
        const box = document.getElementById('preview_' + region);
        wres = wres || { errors: [], rows: [] }; notes = notes || [];
        res = { errors: res.errors.concat(wres.errors), rows: res.rows, skipped: res.skipped };
        if (res.errors.length) {
            regionErrors[region] = true;
            box.innerHTML = `<div class="bg-rose-500/10 border border-rose-500/30 text-rose-300 rounded-lg p-3 space-y-0.5">
                <p class="font-semibold">${fileName}: ${res.errors.length} problem(s), fix the file and select it again</p>
                ${res.errors.slice(0, 8).map(e => `<p>${e}</p>`).join('')}${res.errors.length > 8 ? `<p>…and ${res.errors.length - 8} more</p>` : ''}</div>`;
        } else {
            delete regionErrors[region];
            // Same rule as the website: the latest actual month and every later month are locked
            const actualRows = res.rows.filter(r => r.m <= CURRENT_MONTH);
            const latestActual = actualRows.length > 2 ? actualRows[actualRows.length - 1].m : null;
            const isLocked = r => r.m > CURRENT_MONTH || r.m === latestActual;
            const free = res.rows.filter(r => !isLocked(r)), locked = res.rows.filter(isLocked);
            const show = res.rows.length > 8 ? [...res.rows.slice(0, 3), null, ...res.rows.slice(-4)] : res.rows;
            // Weekly: latest week up to the current week + later weeks are locked
            const wa = wres.rows.filter(r => r.w <= CURRENT_WEEK), wLatest = wa.length > 2 ? wa[wa.length - 1].w : null;
            const wLocked = wres.rows.filter(r => r.w > CURRENT_WEEK || r.w === wLatest).length;
            const weekLine = wres.rows.length
                ? `<p class="text-emerald-300 font-semibold mb-2">Weekly: ${wres.rows.length} weeks, ${wres.rows[0].w} – ${wres.rows[wres.rows.length - 1].w} <span class="text-gray-400 font-normal">· ${wres.rows.length - wLocked} free · ${wLocked} locked</span></p>`
                : '<p class="text-gray-500 mb-2">No weekly prices in this file (the Weekly view will not show for this region).</p>';
            const skippedLine = (res.skipped || wres.skipped) ? `<p class="text-gray-500 mb-2">Skipped ${res.skipped || 0} month(s) and ${wres.skipped || 0} week(s) with no price.</p>` : '';
            const noteLine = notes.length ? `<div class="text-sky-300 mb-2">${notes.map(n => `<p>${n}</p>`).join('')}</div>` : '';
            if (!res.rows.length) {
                box.innerHTML = `<div class="bg-emerald-500/5 border border-emerald-500/30 rounded-lg p-3">${noteLine}<p class="text-amber-300 mb-2">No monthly prices in this file.</p>${weekLine}${skippedLine}</div>`;
                return updateSubmit();
            }
            box.innerHTML = `<div class="bg-emerald-500/5 border border-emerald-500/30 rounded-lg p-3">${noteLine}
                <p class="text-emerald-300 font-semibold mb-2">Monthly: ${res.rows.length} months, ${label(res.rows[0].m)} – ${label(res.rows[res.rows.length - 1].m)}
                <span class="text-gray-400 font-normal">· ${free.length} free · ${locked.length} locked</span></p>${weekLine}${skippedLine}
                <table class="w-full max-w-md text-gray-300"><thead><tr class="text-gray-500"><th class="text-left py-0.5">Month</th><th class="text-right">USD</th><th class="text-right">Growth %</th><th class="text-right">Website</th></tr></thead><tbody>
                ${show.map(r => r ? `<tr><td class="py-0.5">${label(r.m)}</td><td class="text-right">${r.p}</td><td class="text-right">${r.g === null ? '–' : r.g}</td><td class="text-right ${isLocked(r) ? 'text-amber-400' : 'text-gray-500'}">${isLocked(r) ? 'Locked' : 'Free'}</td></tr>` : `<tr><td colspan="4" class="text-gray-600">…</td></tr>`).join('')}
                </tbody></table><p class="text-gray-500 mt-2">Not saved yet: click "${@json($isEdit ? 'Save Changes' : 'Create Tracker')}" to upload.</p></div>`;
        }
        updateSubmit();
    }

    function updateSubmit() {
        const bad = Object.keys(regionErrors).length > 0;
        document.getElementById('submitBtn').disabled = bad;
        document.getElementById('submitHint').textContent = bad ? 'Fix the file problems above before saving.' : '';
    }

    // "Clear file": forget a chosen file before saving
    document.querySelectorAll('.clear-file').forEach(btn => btn.addEventListener('click', function () {
        const region = this.dataset.region, input = document.querySelector('.price-file[data-region="' + region + '"]');
        input.value = '';
        document.getElementById('csv_' + region).value = '';
        document.getElementById('wcsv_' + region).value = '';
        document.getElementById('preview_' + region).innerHTML = '';
        delete regionErrors[region];
        this.classList.add('hidden');
        updateSubmit();
    }));

    document.querySelectorAll('.price-file').forEach(input => input.addEventListener('change', async function () {
        const region = this.dataset.region, file = this.files[0];
        const clearBtn = document.querySelector('.clear-file[data-region="' + region + '"]');
        if (clearBtn) clearBtn.classList.toggle('hidden', !file);
        const csvBox = document.getElementById('csv_' + region), wBox = document.getElementById('wcsv_' + region);
        csvBox.value = ''; wBox.value = '';
        if (!file) { delete regionErrors[region]; document.getElementById('preview_' + region).innerHTML = ''; return updateSubmit(); }
        document.getElementById('region_' + region).checked = true;
        try {
            let monthly = '', weekly = '', details = null;
            if (/\.(xlsx|xls)$/i.test(file.name)) ({ monthly, weekly, details } = readWorkbook(await file.arrayBuffer()));
            else monthly = await file.text();
            csvBox.value = monthly; wBox.value = weekly;
            const res = monthly ? check(monthly) : { errors: [], rows: [], skipped: 0 };
            const wres = weekly ? checkWeekly(weekly) : { errors: [], rows: [], skipped: 0 };
            if (!res.rows.length && !wres.rows.length && !res.errors.length && !wres.errors.length) res.errors.push('The file has no prices.');
            const notes = [];
            if (details) {
                // Details sheet: must match this region; fills empty fields and the country
                const dKey = REGION_KEYS[String(details.region).toLowerCase()];
                if (details.region && dKey && dKey !== region) {
                    res.errors.push(`This file's Details sheet says region "${details.region}". Upload it under ${details.region} instead.`);
                } else {
                    const cSel = document.getElementById('country_' + region);
                    if (details.country && cSel) {
                        const ok = cSel.tagName === 'INPUT' || [...cSel.options].some(o => o.value === details.country);
                        if (ok) { cSel.value = details.country; notes.push(`Country set to ${details.country} (from the Details sheet).`); }
                        else res.errors.push(`Country "${details.country}" is not in the ${details.region || 'region'} list.`);
                    }
                    const nameEl = document.getElementById('nameInput'), unitEl = document.querySelector('input[name=unit]'), drvEl = document.querySelector('textarea[name=drivers]');
                    if (details.name && nameEl && (!nameEl.value || nameEl.value === nameEl.defaultValue && nameEl.value.length > 60)) { nameEl.value = details.name; notes.push(`Name set to "${details.name}".`); }
                    if (details.unit && unitEl && !unitEl.value) { unitEl.value = details.unit; notes.push(`Unit set to USD/${details.unit}.`); }
                    if (details.drivers.length && drvEl && !drvEl.value.trim()) { drvEl.value = details.drivers.join('\n'); notes.push(`${details.drivers.length} price drivers added.`); }
                }
            }
            renderPreview(region, res, file.name, wres, notes);
        } catch (e) {
            renderPreview(region, { errors: ['Could not read this file: ' + e.message], rows: [] }, file.name);
        }
    }));
})();
</script>
