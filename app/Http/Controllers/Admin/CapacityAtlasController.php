<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CapacityImport;
use App\Models\CapacityLead;
use App\Models\CapacityProduct;
use App\Models\ReportList;
use App\Services\CapacityFileParser;
use App\Services\CapacityImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin for Epignosis Capacity Atlas. One product per form (like Arena): details,
 * an optional linked report, and that product's plants, capacity and projects from the workbook.
 */
class CapacityAtlasController extends Controller
{
    use Concerns\ManagesEnquiries;

    public function __construct(protected CapacityImportService $importer)
    {
    }

    public function index(Request $request)
    {
        $query = CapacityProduct::with('report:id,name')->withCount('leads')->orderBy('sort_order')->orderBy('name');
        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('product_code', 'like', "%{$search}%")
                ->orWhereHas('report', fn ($r) => $r->where('name', 'like', "%{$search}%")));
        }
        if ($vertical = $request->input('vertical')) {
            $query->where('vertical', $vertical);
        }
        $products = $query->paginate(20)->withQueryString();
        $verticals = CapacityProduct::whereNotNull('vertical')->distinct()->orderBy('vertical')->pluck('vertical');

        return view('admin.capacity_atlas.index', compact('products', 'verticals'));
    }

    public function create()
    {
        return view('admin.capacity_atlas.create', ['product' => null, 'verticals' => $this->verticals()]);
    }

    public function store(Request $request)
    {
        $this->validateForm($request);
        $parsed = $this->parseUpload($request, true);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $product = new CapacityProduct();
        $this->fillProduct($product, $request, $parsed);
        $product->slug = CapacityProduct::uniqueSlug($product->name);
        $product->is_active = false; // switched on below once the data is in
        $product->save();

        $import = $this->importer->import($product, $parsed, $request->file('data_file'), auth()->id());
        if ($request->boolean('is_active')) {
            $product->update(['is_active' => true]);
        }

        return redirect()->route('admin.capacity-atlas.edit', $product)
            ->with('success', "Capacity Atlas product '{$product->name}' created. " . $this->summary($import, $product))
            ->with('warnings', $this->uploadWarnings($parsed));
    }

    public function edit(CapacityProduct $capacityProduct)
    {
        $capacityProduct->load(['report.reportCategory:id,name', 'imports' => fn ($q) => $q->limit(10)]);

        return view('admin.capacity_atlas.edit', ['product' => $capacityProduct, 'verticals' => $this->verticals()]);
    }

    public function update(Request $request, CapacityProduct $capacityProduct)
    {
        $this->validateForm($request);
        $parsed = $this->parseUpload($request, false);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $lastBefore = $capacityProduct->last_actual_year;
        $this->fillProduct($capacityProduct, $request, $parsed ?: null);
        $capacityProduct->save();

        $msg = "Capacity Atlas product '{$capacityProduct->name}' updated.";
        if ($parsed) {
            $import = $this->importer->import($capacityProduct, $parsed, $request->file('data_file'), auth()->id());
            $msg .= ' ' . $this->summary($import, $capacityProduct);
        } elseif ($lastBefore !== $capacityProduct->last_actual_year) {
            $this->importer->refreshStats($capacityProduct);
            $msg .= " Figures now describe {$capacityProduct->last_actual_year}.";
        }
        if ($capacityProduct->is_active && !$capacityProduct->hasData()) {
            $capacityProduct->update(['is_active' => false]);
            $msg .= ' It was set to inactive because no data has been uploaded yet.';
        }

        return redirect()->route('admin.capacity-atlas.edit', $capacityProduct)
            ->with('success', $msg)
            ->with('warnings', $parsed ? $this->uploadWarnings($parsed) : []);
    }

    public function destroy(CapacityProduct $capacityProduct)
    {
        $name = $capacityProduct->name;
        $capacityProduct->delete();

        return redirect()->route('admin.capacity-atlas.index')->with('success', "Capacity Atlas product '{$name}' and its data deleted. Its leads are kept.");
    }

    public function toggleActive(CapacityProduct $capacityProduct)
    {
        if (!$capacityProduct->is_active && !$capacityProduct->hasData()) {
            return back()->with('error', "Upload data for '{$capacityProduct->name}' before making it active.");
        }
        $capacityProduct->update(['is_active' => !$capacityProduct->is_active]);

        return back()->with('success', "'{$capacityProduct->name}' is now " . ($capacityProduct->is_active ? 'active' : 'inactive') . '.');
    }

    /** The upload format (sample workbook). */
    public function template()
    {
        $path = public_path('templates/capacity-atlas-upload-template.xlsx');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'Epignosis Capacity Atlas - Upload Format.xlsx');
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
            'linked' => CapacityProduct::where('report_id', $r->id)->value('name'),
        ]));
    }

    /** Stored plants with their yearly capacity and production, as CSV (to check an upload). */
    public function exportData(CapacityProduct $capacityProduct)
    {
        $esc = fn ($v) => preg_match('/[",\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        $num = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $rows = ['Product Code,Plant ID,Plant Name,Company,Company Group,Country,Region,City,Latitude,Longitude,Status,Start Year,Year,Capacity (' . $capacityProduct->unit . '),Production'];
        $plants = $capacityProduct->plants()->orderBy('plant_code')->get()->keyBy('id');
        foreach ($capacityProduct->values()->orderBy('capacity_plant_id')->orderBy('year')->cursor() as $v) {
            $p = $plants[$v->capacity_plant_id] ?? null;
            if (!$p) {
                continue;
            }
            $rows[] = implode(',', array_map($esc, [$capacityProduct->product_code, $p->plant_code, $p->name, $p->company, $p->company_group, $p->country, $p->region,
                $p->city, $p->latitude, $p->longitude, $p->status, $p->start_year, $v->year, $num($v->capacity), $num($v->production)]));
        }

        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="capacity-atlas-' . $capacityProduct->slug . '.csv"',
        ]);
    }

    /** Download an uploaded workbook back from S3. */
    public function downloadImport(CapacityImport $import)
    {
        $disk = Storage::disk(CapacityImportService::DISK);
        abort_if($import->storage_path === '' || !$disk->exists($import->storage_path), 404, 'This file is not stored on S3.');

        return $disk->download($import->storage_path, $import->original_filename);
    }

    // ------------------------------------------------------------------

    protected function validateForm(Request $request): void
    {
        $request->validate([
            'name'             => 'required|string|max:255',
            'report_id'        => 'nullable|integer|exists:report_lists,id',
            'vertical'         => 'nullable|string|max:255',
            'unit'             => 'required|string|max:40',
            'last_actual_year' => 'required|integer|min:1990|max:2100',
            'summary'          => 'nullable|string|max:2000',
            'hs_codes'         => 'nullable|string|max:255',
            'sort_order'       => 'nullable|integer|min:0|max:9999',
            'seo_title'        => 'nullable|string|max:255',
            'seo_description'  => 'nullable|string|max:500',
            'is_active'        => 'boolean',
            'product_code'     => 'nullable|string|max:40',
            'data_file'        => 'nullable|file|max:20480|mimes:xlsx,xls',
            'sheets'           => 'nullable|array',
            'sheets.*'         => 'nullable|string|max:8000000',
        ], [
            'data_file.mimes' => 'The data file must be the Capacity Atlas Excel workbook (.xlsx).',
            'sheets.*.max' => 'One sheet of the workbook is too large to upload in one go. Split the product into two workbooks.',
            'last_actual_year.required' => 'Enter the last actual year (later years are shown as forecasts).',
        ]);
    }

    /** Parsed product from the browser's sheets; [] when no new file (edit); or a redirect listing errors. */
    protected function parseUpload(Request $request, bool $required)
    {
        $sheets = array_map('strval', (array) $request->input('sheets', []));
        if (trim(implode('', $sheets)) === '') {
            if ($request->hasFile('data_file')) {
                return back()->withInput($request->except('data_file'))->withErrors(['data_file' => 'This Excel file could not be read in the browser. Please choose it again (and wait for the summary) before saving.']);
            }
            if ($required) {
                return back()->withInput()->withErrors(['data_file' => 'Choose the Capacity Atlas workbook (.xlsx) with this product\'s data.']);
            }
            return [];
        }
        $code = (string) $request->input('product_code');
        $parsed = CapacityFileParser::parse($sheets, $code, (int) $request->input('last_actual_year') ?: null);
        if ($parsed['errors']) {
            return back()->withInput($request->except(['data_file', 'sheets']))->withErrors(
                collect($parsed['errors'])->mapWithKeys(fn ($e, $i) => ["data_file_$i" => $e])->all()
            );
        }
        $parsed['product_code'] = $code;
        return $parsed;
    }

    protected function fillProduct(CapacityProduct $p, Request $request, ?array $parsed): void
    {
        $report = $request->filled('report_id') ? ReportList::find($request->input('report_id')) : null;
        $p->fill([
            'report_id'        => $report?->id,
            'name'             => trim($request->input('name')),
            'vertical'         => trim((string) $request->input('vertical')) ?: null,
            'unit'             => trim($request->input('unit')),
            'last_actual_year' => (int) $request->input('last_actual_year'),
            'summary'          => trim((string) $request->input('summary')) ?: null,
            'hs_codes'         => trim((string) $request->input('hs_codes')) ?: null,
            'open_percent'     => CapacityProduct::OPEN_PERCENT,
            'sort_order'       => (int) $request->input('sort_order', 0),
            'seo_title'        => trim((string) $request->input('seo_title')) ?: null,
            'seo_description'  => trim((string) $request->input('seo_description')) ?: null,
            'is_active'        => $request->boolean('is_active'),
        ]);
        if ($parsed && !empty($parsed['product_code'])) {
            $p->product_code = mb_substr($parsed['product_code'], 0, 40);
        }
    }

    protected function uploadWarnings(array $parsed): array
    {
        $w = $parsed['warnings'] ?? [];
        if ($this->importer->storeError !== null) {
            array_unshift($w, 'The data was imported, but the Excel file could not be saved to S3 (' . Str::limit($this->importer->storeError, 160) . '). Check the AWS settings in .env.');
        }
        return $w;
    }

    protected function summary(CapacityImport $import, CapacityProduct $p): string
    {
        $s = $p->fresh()->stats ?? [];
        return sprintf('Data uploaded: %d plants, %d yearly rows, %d projects.', $import->plant_rows, $import->value_rows, $import->project_rows)
            . (isset($s['capacity']) ? ' Capacity ' . $s['ref_year'] . ': ' . number_format($s['capacity']) . ' ' . $p->unit
                . ($s['utilisation'] !== null ? ', utilisation ' . $s['utilisation'] . '%.' : '.') : '');
    }

    protected function verticals()
    {
        return collect(CapacityProduct::$verticals)
            ->merge(CapacityProduct::whereNotNull('vertical')->distinct()->pluck('vertical'))
            ->unique()->sort()->values();
    }

    // ---------- leads ("Get every plant and figure" form on the public pages) ----------

    protected function leadsQuery(Request $request)
    {
        $q = CapacityLead::with('product:id,name,slug')->latest();
        $this->applyDateAndStatusFilters($q, $request, 'capacity_leads');
        if ($product = $request->input('product')) {
            $q->where('capacity_product_id', $product);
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
        $products = CapacityProduct::orderBy('name')->get(['id', 'name']);
        $counts = CapacityLead::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.capacity_atlas.leads', compact('leads', 'products', 'counts'));
    }

    public function exportLeads(Request $request)
    {
        $esc = fn ($v) => preg_match('/[",\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        $rows = ['Submitted (IST),Name,Work email,Phone,Company,Country,Subject,Requirement,Capacity Atlas product,Status,Notes'];
        foreach ($this->leadsQuery($request)->cursor() as $l) {
            $rows[] = implode(',', array_map($esc, [
                $l->created_at->copy()->timezone('Asia/Kolkata')->format('Y-m-d H:i'), $l->full_name, $l->work_email, $l->phone,
                $l->company, $l->country, $l->subject, $l->requirement, optional($l->product)->name,
                CapacityLead::$statuses[$l->status ?? 'new'] ?? $l->status, $l->admin_notes,
            ]));
        }

        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="capacity-atlas-leads-' . now()->format('Y-m-d') . '.csv"',
        ]);
    }

    public function updateLead(Request $request, CapacityLead $lead)
    {
        $data = $request->validate([
            'full_name'   => 'required|string|max:255',
            'work_email'  => 'required|email|max:255',
            'company'     => 'required|string|max:255',
            'phone'       => 'nullable|string|max:40',
            'status'      => ['required', Rule::in(array_keys(CapacityLead::$statuses))],
            'admin_notes' => 'nullable|string|max:5000',
        ]);
        $lead->update($data);

        return back()->with('success', "Lead for {$lead->full_name} updated.");
    }

    public function destroyLead(CapacityLead $lead)
    {
        $lead->delete();

        return back()->with('success', 'Lead deleted.');
    }

    public function bulkDestroyLeads(Request $request)
    {
        return $this->bulkDelete(CapacityLead::class, $request);
    }

    public function bulkStatusLeads(Request $request)
    {
        return $this->bulkChangeStatus(CapacityLead::class, $request);
    }
}
