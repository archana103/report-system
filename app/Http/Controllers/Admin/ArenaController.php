<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArenaImport;
use App\Models\ArenaLead;
use App\Models\ArenaMarket;
use App\Models\ReportList;
use App\Services\ArenaFileParser;
use App\Services\ArenaImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin for Epignosis Arena. One market per form (like Price Tracker): details,
 * an optional linked report, score weights, and that market's data from the Arena workbook.
 */
class ArenaController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    public function __construct(protected ArenaImportService $importer)
    {
    }

    public function index(Request $request)
    {
        $query = ArenaMarket::with('report:id,name')->withCount('leads')->orderBy('sort_order')->orderBy('name');
        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('market_code', 'like', "%{$search}%")
                ->orWhereHas('report', fn ($r) => $r->where('name', 'like', "%{$search}%")));
        }
        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }
        $markets = $query->paginate(20)->withQueryString();
        $categories = ArenaMarket::whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        return view('admin.arena.index', compact('markets', 'categories'));
    }

    public function create()
    {
        return view('admin.arena.create', ['market' => null, 'categories' => $this->categories()]);
    }

    public function store(Request $request)
    {
        $this->validateForm($request);
        $parsed = $this->parseUpload($request, true);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $market = new ArenaMarket();
        $this->fillMarket($market, $request, $parsed);
        $market->slug = ArenaMarket::uniqueSlug($market->name);
        $market->is_active = false; // switched on below once the data is in
        $market->save();

        $import = $this->importer->import($market, $parsed, $request->file('data_file'), auth()->id());
        if ($request->boolean('is_active')) {
            $market->update(['is_active' => true]);
        }

        return redirect()->route('admin.arena.edit', $market)
            ->with('success', "Arena market '{$market->name}' created. " . $this->summary($import, $market))
            ->with('warnings', $this->uploadWarnings($parsed));
    }

    public function edit(ArenaMarket $arenaMarket)
    {
        $arenaMarket->load(['report.reportCategory:id,name', 'imports' => fn ($q) => $q->limit(10)]);

        return view('admin.arena.edit', ['market' => $arenaMarket, 'categories' => $this->categories()]);
    }

    public function update(Request $request, ArenaMarket $arenaMarket)
    {
        $this->validateForm($request);
        $parsed = $this->parseUpload($request, false);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $this->fillMarket($arenaMarket, $request, $parsed ?: null);
        $arenaMarket->save();

        $msg = "Arena market '{$arenaMarket->name}' updated.";
        if ($parsed) {
            $import = $this->importer->import($arenaMarket, $parsed, $request->file('data_file'), auth()->id());
            $msg .= ' ' . $this->summary($import, $arenaMarket);
        } else {
            $this->importer->refreshStats($arenaMarket); // weights may have changed
            if ($arenaMarket->stats) {
                $msg .= ' Intensity score ' . $arenaMarket->stats['last_year'] . ': ' . $arenaMarket->stats['score'] . ' (' . $arenaMarket->stats['band'] . ').';
            }
        }
        if ($arenaMarket->is_active && !$arenaMarket->hasData()) {
            $arenaMarket->update(['is_active' => false]);
            $msg .= ' It was set to inactive because no data has been uploaded yet.';
        }

        return redirect()->route('admin.arena.edit', $arenaMarket)
            ->with('success', $msg)
            ->with('warnings', $parsed ? $this->uploadWarnings($parsed) : []);
    }

    public function destroy(ArenaMarket $arenaMarket)
    {
        $name = $arenaMarket->name;
        $arenaMarket->delete();

        return redirect()->route('admin.arena.index')->with('success', "Arena market '{$name}' and its data deleted. Its leads are kept.");
    }

    public function toggleActive(ArenaMarket $arenaMarket)
    {
        if (!$arenaMarket->is_active && !$arenaMarket->hasData()) {
            return back()->with('error', "Upload data for '{$arenaMarket->name}' before making it active.");
        }
        $arenaMarket->update(['is_active' => !$arenaMarket->is_active]);

        return back()->with('success', "'{$arenaMarket->name}' is now " . ($arenaMarket->is_active ? 'active' : 'inactive') . '.');
    }

    /** The upload format (sample workbook). */
    public function template()
    {
        $path = public_path('templates/arena-upload-template.xlsx');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'Epignosis Arena - Upload Format.xlsx');
    }

    /** Reports matching a search, for the "Linked report" picker (JSON). */
    public function reportSearch(Request $request)
    {
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $reports = ReportList::with('reportCategory:id,name')
            ->where('name', 'like', '%' . $q . '%')
            ->orderBy('name')->limit(20)->get(['id', 'name', 'report_category_id', 'report_type']);

        return response()->json($reports->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'type' => $r->report_type,
            'category' => optional($r->reportCategory)->name,
            'arena' => ArenaMarket::where('report_id', $r->id)->value('name'),
        ]));
    }

    /** Stored company shares as CSV (to check an upload). */
    public function exportData(ArenaMarket $arenaMarket)
    {
        $esc = fn ($v) => preg_match('/[",\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        $rows = ['Market ID,Year,Company,Group,HQ country,Share (%)'];
        foreach ($arenaMarket->shares()->orderBy('year')->orderByDesc('share')->cursor() as $s) {
            $rows[] = implode(',', array_map($esc, [$arenaMarket->market_code, $s->year, $s->company, $s->company_group, $s->hq_country, $s->share]));
        }

        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="arena-' . $arenaMarket->slug . '-shares.csv"',
        ]);
    }

    /** Download an uploaded workbook back from S3. */
    public function downloadImport(ArenaImport $import)
    {
        $disk = Storage::disk(ArenaImportService::DISK);
        abort_if($import->storage_path === '' || !$disk->exists($import->storage_path), 404, 'This file is not stored on S3.');

        return $disk->download($import->storage_path, $import->original_filename);
    }

    // ------------------------------------------------------------------

    protected function validateForm(Request $request): void
    {
        $keys = array_keys(ArenaMarket::$components);
        $rules = [
            'name'            => 'required|string|max:255',
            'report_id'       => 'nullable|integer|exists:report_lists,id',
            'category'        => 'nullable|string|max:255',
            'geography'       => 'nullable|string|max:100',
            'unit'            => 'required|string|max:30',
            'summary'         => 'nullable|string|max:2000',
            'sort_order'      => 'nullable|integer|min:0|max:9999',
            'seo_title'       => 'nullable|string|max:255',
            'seo_description' => 'nullable|string|max:500',
            'is_active'       => 'boolean',
            'market_code'     => 'nullable|string|max:40',
            'data_file'       => 'nullable|file|max:20480|mimes:xlsx,xls',
            'sheets'          => 'nullable|array',
            'sheets.*'        => 'nullable|string|max:5000000',
            'weights'         => 'required|array',
            'scales'          => 'required|array',
        ];
        foreach ($keys as $k) {
            $rules["weights.$k"] = 'required|numeric|min:0|max:100';
            $rules["scales.$k"] = 'required|numeric|gt:0';
        }
        $request->validate($rules, [
            'data_file.mimes' => 'The data file must be the Arena Excel workbook (.xlsx).',
            'scales.*.gt' => 'Each full-score value must be above 0.',
        ]);
        $total = array_sum(array_map('floatval', array_intersect_key((array) $request->input('weights'), array_flip($keys))));
        if (abs($total - 100) > 0.01) {
            throw \Illuminate\Validation\ValidationException::withMessages(['weights' => 'The score weights must add up to 100 (now ' . rtrim(rtrim(number_format($total, 2), '0'), '.') . ').']);
        }
    }

    /** Parsed market from the browser's sheets; [] when no new file (edit); or a redirect listing errors. */
    protected function parseUpload(Request $request, bool $required)
    {
        $sheets = array_map('strval', (array) $request->input('sheets', []));
        if (trim(implode('', $sheets)) === '') {
            if ($request->hasFile('data_file')) {
                return back()->withInput($request->except('data_file'))->withErrors(['data_file' => 'This Excel file could not be read in the browser. Please choose it again (and wait for the summary) before saving.']);
            }
            if ($required) {
                return back()->withInput()->withErrors(['data_file' => 'Choose the Arena workbook (.xlsx) with this market\'s data.']);
            }
            return [];
        }
        $code = (string) $request->input('market_code');
        $parsed = ArenaFileParser::parse($sheets, $code);
        if ($parsed['errors']) {
            return back()->withInput($request->except(['data_file', 'sheets']))->withErrors(
                collect($parsed['errors'])->mapWithKeys(fn ($e, $i) => ["data_file_$i" => $e])->all()
            );
        }
        $parsed['market_code'] = $code;
        return $parsed;
    }

    protected function fillMarket(ArenaMarket $m, Request $request, ?array $parsed): void
    {
        $keys = array_keys(ArenaMarket::$components);
        $report = $request->filled('report_id') ? ReportList::with('reportCategory:id,name')->find($request->input('report_id')) : null;
        $category = trim((string) $request->input('category')) ?: optional(optional($report)->reportCategory)->name;

        $m->fill([
            'report_id'       => $report?->id,
            'name'            => trim($request->input('name')),
            'category'        => $category ?: null,
            'geography'       => trim((string) $request->input('geography')) ?: null,
            'unit'            => trim($request->input('unit')),
            'summary'         => trim((string) $request->input('summary')) ?: null,
            'open_percent'    => ArenaMarket::OPEN_PERCENT,
            'sort_order'      => (int) $request->input('sort_order', 0),
            'seo_title'       => trim((string) $request->input('seo_title')) ?: null,
            'seo_description' => trim((string) $request->input('seo_description')) ?: null,
            'is_active'       => $request->boolean('is_active'),
            'weights'         => array_map(fn ($k) => (float) $request->input("weights.$k"), array_combine($keys, $keys)),
            'scales'          => array_map(fn ($k) => (float) $request->input("scales.$k"), array_combine($keys, $keys)),
        ]);
        if ($parsed && !empty($parsed['market_code'])) {
            $m->market_code = mb_substr($parsed['market_code'], 0, 40);
        }
    }

    protected function uploadWarnings(array $parsed): array
    {
        $w = array_slice($parsed['warnings'] ?? [], 0, 20);
        if ($this->importer->storeError !== null) {
            array_unshift($w, 'The data was imported, but the Excel file could not be saved to S3 (' . Str::limit($this->importer->storeError, 160) . '). Check the AWS settings in .env.');
        }
        return $w;
    }

    protected function summary(ArenaImport $import, ArenaMarket $m): string
    {
        $s = $m->fresh()->stats ?? [];
        return sprintf('Data uploaded: %d share rows over %d years.', $import->share_rows, $import->years)
            . (isset($s['score']) ? " Intensity score {$s['last_year']}: {$s['score']} ({$s['band']})." : '');
    }

    protected function categories()
    {
        return ArenaMarket::whereNotNull('category')->distinct()->orderBy('category')->pluck('category')
            ->merge(\App\Models\ReportCategory::orderBy('name')->pluck('name'))->unique()->values();
    }
    // ---------- leads ("Request full data" form on the public pages) ----------

    protected function leadsQuery(Request $request)
    {
        $q = ArenaLead::with('market:id,name,slug')->latest();
        if ($from = $request->input('from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('to')) {
            $q->whereDate('created_at', '<=', $to);
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($market = $request->input('market')) {
            $q->where('arena_market_id', $market);
        }
        if ($subject = $request->input('subject')) {
            $q->where('subject', $subject);
        }
        if ($search = trim((string) $request->input('search'))) {
            $q->where(fn ($x) => $x->where('full_name', 'like', "%{$search}%")
                ->orWhere('work_email', 'like', "%{$search}%")
                ->orWhere('company', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }
        return $q;
    }

    public function leads(Request $request)
    {
        $leads = $this->leadsQuery($request)->paginate(20)->withQueryString();
        $markets = ArenaMarket::orderBy('name')->get(['id', 'name']);
        $counts = ArenaLead::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.arena.leads', compact('leads', 'markets', 'counts'));
    }

    public function exportLeads(Request $request)
    {
        $esc = fn ($v) => preg_match('/[",\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        $rows = ['Submitted (IST),Name,Work email,Phone,Company,Country,Subject,Requirement,Arena market,Status,Notes'];
        foreach ($this->leadsQuery($request)->cursor() as $l) {
            $rows[] = implode(',', array_map($esc, [
                $l->created_at->copy()->timezone('Asia/Kolkata')->format('Y-m-d H:i'), $l->full_name, $l->work_email, $l->phone,
                $l->company, $l->country, $l->subject, $l->requirement, optional($l->market)->name,
                ArenaLead::$statuses[$l->status ?? 'new'] ?? $l->status, $l->admin_notes,
            ]));
        }

        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="arena-leads-' . now()->format('Y-m-d') . '.csv"',
        ]);
    }

    public function updateLead(Request $request, ArenaLead $lead)
    {
        $data = $request->validate([
            'full_name'   => 'required|string|max:255',
            'work_email'  => 'required|email|max:255',
            'company'     => 'required|string|max:255',
            'phone'       => 'nullable|string|max:40',
            'status'      => ['required', Rule::in(array_keys(ArenaLead::$statuses))],
            'admin_notes' => 'nullable|string|max:5000',
        ]);
        $lead->update($data);

        return back()->with('success', "Lead for {$lead->full_name} updated.");
    }

    public function destroyLead(ArenaLead $lead)
    {
        $lead->delete();

        return back()->with('success', 'Lead deleted.');
    }

    public function bulkDestroyLeads(Request $request)
    {
        return $this->bulkDelete(\App\Models\ArenaLead::class, $request);
    }

    public function bulkStatusLeads(Request $request)
    {
        return $this->bulkChangeStatus(\App\Models\ArenaLead::class, $request);
    }
}
