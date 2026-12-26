<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TradeDataLead;
use App\Models\TradeDataset;
use App\Services\TradeDataFileParser;
use App\Services\TradeDataImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin for the Trade Data portal. A dataset is created with a title and filled
 * from the "Trade Data Export" workbook; it does not depend on any report.
 */
class TradeDataController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    /** Max size of one sheet's CSV text sent by the browser (characters). */
    public const MAX_SHEET_CHARS = 30_000_000;

    public function __construct(protected TradeDataImportService $importer)
    {
    }

    public function index(Request $request)
    {
        $query = TradeDataset::withCount('leads')->orderBy('sort_order')->orderByDesc('created_at');
        if ($search = trim((string) $request->input('search'))) {
            $query->where('title', 'like', "%{$search}%");
        }
        $datasets = $query->paginate(15)->withQueryString();

        return view('admin.trade_data.index', compact('datasets'));
    }

    public function create()
    {
        return view('admin.trade_data.create', ['dataset' => null, 'hsLines' => []]);
    }

    public function store(Request $request)
    {
        $this->validateForm($request, null);
        $parsed = $this->parseUpload($request, true);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $dataset = new TradeDataset();
        $this->fillDataset($dataset, $request);
        $dataset->slug = TradeDataset::uniqueSlug($dataset->title);
        $dataset->is_active = false; // switched on below once the data is in
        $dataset->save();

        $import = $this->importer->import($dataset, $parsed, $request->file('data_file'), auth()->id());
        if ($request->boolean('is_active')) {
            $dataset->update(['is_active' => true]);
        }

        return redirect()->route('admin.trade-datasets.edit', $dataset)
            ->with('success', "Trade data '{$dataset->title}' created. " . $this->importSummary($import))
            ->with('warnings', $this->uploadWarnings($parsed));
    }

    public function edit(TradeDataset $tradeDataset)
    {
        $tradeDataset->load(['imports' => fn ($q) => $q->limit(10)]);

        return view('admin.trade_data.edit', [
            'dataset' => $tradeDataset,
            'hsLines' => $tradeDataset->hsLines(),
        ]);
    }

    public function update(Request $request, TradeDataset $tradeDataset)
    {
        $this->validateForm($request, $tradeDataset);
        $parsed = $this->parseUpload($request, false);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $this->fillDataset($tradeDataset, $request);
        $tradeDataset->save();

        $msg = "Trade data '{$tradeDataset->title}' updated.";
        if ($parsed) {
            $import = $this->importer->import($tradeDataset, $parsed, $request->file('data_file'), auth()->id());
            $msg .= ' ' . $this->importSummary($import);
        }
        if ($tradeDataset->is_active && !$tradeDataset->hasData()) {
            $tradeDataset->update(['is_active' => false]);
            $msg .= ' It was set to inactive because no data has been uploaded yet.';
        }

        return redirect()->route('admin.trade-datasets.edit', $tradeDataset)
            ->with('success', $msg)
            ->with('warnings', $parsed ? $this->uploadWarnings($parsed) : []);
    }

    public function destroy(TradeDataset $tradeDataset)
    {
        $title = $tradeDataset->title;
        $tradeDataset->delete();

        return redirect()->route('admin.trade-datasets.index')
            ->with('success', "Trade data '{$title}' and all its rows deleted. Its leads are kept.");
    }

    public function toggleActive(TradeDataset $tradeDataset)
    {
        if (!$tradeDataset->is_active && !$tradeDataset->hasData()) {
            return back()->with('error', "Upload a data file for '{$tradeDataset->title}' before making it active.");
        }
        $tradeDataset->update(['is_active' => !$tradeDataset->is_active]);

        return back()->with('success', "'{$tradeDataset->title}' is now " . ($tradeDataset->is_active ? 'active' : 'inactive') . '.');
    }

    /** The upload format: a copy of the sample workbook. */
    public function template()
    {
        $path = public_path('templates/trade-data-upload-template.xlsx');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'Trade Data Upload Template.xlsx');
    }

    /** Download what is stored for a dataset, sheet by sheet, as CSV (for checking an upload). */
    public function exportData(Request $request, TradeDataset $tradeDataset)
    {
        $sheet = $request->input('sheet', 'monthly');
        $esc = fn ($v) => preg_match('/[",\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        [$header, $query, $map] = match ($sheet) {
            'partner' => [
                ['Flow', 'HS code', 'Product', 'Partner ISO', 'Partner country', 'Value (USD)'],
                $tradeDataset->partnerValues()->orderBy('hs_code')->orderBy('flow')->orderByDesc('value_usd'),
                fn ($r) => [$r->flow, $r->hs_code, $r->product, $r->partner_iso, $r->partner_country, $r->value_usd],
            ],
            'shipments' => [
                ['Record ID', 'Date', 'Flow', 'HS code', 'Product', 'Partner ISO', 'Partner country', 'Port', 'Buyer', 'Supplier', 'Quantity', 'Unit', 'Unit value (USD)', 'Value (USD)', 'Mode'],
                $tradeDataset->shipments()->orderByDesc('shipment_date'),
                fn ($r) => [$r->record_id, optional($r->shipment_date)->format('Y-m-d'), $r->flow, $r->hs_code, $r->product, $r->partner_iso, $r->partner_country, $r->port, $r->buyer, $r->supplier, $r->quantity, $r->unit, $r->unit_value_usd, $r->value_usd, $r->mode],
            ],
            default => [
                ['Month', 'Flow', 'HS code', 'Product', 'Unit', 'Value (USD)', 'Quantity'],
                $tradeDataset->monthlyValues()->orderBy('hs_code')->orderBy('flow')->orderBy('month'),
                fn ($r) => [optional($r->month)->format('Y-m'), $r->flow, $r->hs_code, $r->product, $r->unit, $r->value_usd, $r->quantity],
            ],
        };
        $rows = [implode(',', $header)];
        foreach ($query->cursor() as $r) {
            $rows[] = implode(',', array_map($esc, $map($r)));
        }
        $name = $tradeDataset->slug . '-' . (in_array($sheet, ['partner', 'shipments'], true) ? $sheet : 'monthly') . '.csv';

        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    // ------------------------------------------------------------------
    // Leads ("Request full access" form on the website)
    // ------------------------------------------------------------------

    protected function leadsQuery(Request $request)
    {
        $q = TradeDataLead::with('dataset:id,title,slug')->latest();
        if ($from = $request->input('from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('to')) {
            $q->whereDate('created_at', '<=', $to);
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($dataset = $request->input('dataset')) {
            $q->where('trade_dataset_id', $dataset);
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
        $datasets = TradeDataset::orderBy('title')->get(['id', 'title']);
        $counts = TradeDataLead::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.trade_data.leads', compact('leads', 'datasets', 'counts'));
    }

    public function exportLeads(Request $request)
    {
        $esc = fn ($v) => preg_match('/[",\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        $rows = ['Submitted (IST),Name,Work email,Phone,Company,Country,Usage,Subject,HS codes of interest,Requirement,Trade data page,HS viewed,Flow viewed,Status,Notes'];
        foreach ($this->leadsQuery($request)->cursor() as $l) {
            $rows[] = implode(',', array_map($esc, [
                $l->created_at->copy()->timezone('Asia/Kolkata')->format('Y-m-d H:i'), $l->full_name, $l->work_email, $l->phone,
                $l->company, $l->country, $l->usage, $l->subject, $l->hs_interest, $l->requirement,
                optional($l->dataset)->title, $l->viewed_hs, $l->viewed_flow,
                TradeDataLead::$statuses[$l->status ?? 'new'] ?? $l->status, $l->admin_notes,
            ]));
        }

        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="trade-data-leads-' . now()->format('Y-m-d') . '.csv"',
        ]);
    }

    public function updateLead(Request $request, TradeDataLead $lead)
    {
        $data = $request->validate([
            'full_name'   => 'required|string|max:255',
            'work_email'  => 'required|email|max:255',
            'company'     => 'required|string|max:255',
            'phone'       => 'nullable|string|max:40',
            'status'      => ['required', Rule::in(array_keys(TradeDataLead::$statuses))],
            'admin_notes' => 'nullable|string|max:5000',
        ]);
        $lead->update($data);

        return back()->with('success', "Lead for {$lead->full_name} updated.");
    }

    public function destroyLead(TradeDataLead $lead)
    {
        $lead->delete();

        return back()->with('success', 'Lead deleted.');
    }

    // ------------------------------------------------------------------

    protected function validateForm(Request $request, ?TradeDataset $dataset): void
    {
        $request->validate([
            'title'           => 'required|string|max:255',
            'summary'         => 'nullable|string|max:2000',
            'reporter_country'=> 'required|string|max:100',
            'open_percent'    => ['required', 'integer', Rule::in(TradeDataset::$openPercents)],
            'open_hs_codes'   => 'nullable|array',
            'open_hs_codes.*' => 'string|max:12',
            'seo_title'       => 'nullable|string|max:255',
            'seo_description' => 'nullable|string|max:500',
            'sort_order'      => 'nullable|integer|min:0|max:9999',
            'is_active'       => 'boolean',
            'data_file'       => 'nullable|file|max:51200|mimes:xlsx,xls',
            'sheets'          => 'nullable|array',
            'sheets.*'        => 'nullable|string|max:' . self::MAX_SHEET_CHARS,
        ], [
            'data_file.mimes' => 'The data file must be an Excel workbook (.xlsx).',
            'data_file.max'   => 'The data file must be under 50 MB.',
            'sheets.*.max'    => 'One sheet of the workbook is too large to upload in one go. Split it into two datasets.',
        ]);
    }

    /**
     * Reads the sheets the browser extracted from the workbook. Returns the parsed
     * data, [] when no new file was chosen (edit only), or a redirect listing errors.
     */
    protected function parseUpload(Request $request, bool $required)
    {
        $sheets = array_map('strval', (array) $request->input('sheets', []));
        $hasSheets = trim(implode('', $sheets)) !== '';

        if (!$hasSheets) {
            if ($request->hasFile('data_file')) {
                return back()->withInput($request->except('data_file'))->withErrors([
                    'data_file' => 'This Excel file could not be read in the browser. Please choose it again (and wait for the summary to appear) before saving.',
                ]);
            }
            if ($required) {
                return back()->withInput()->withErrors(['data_file' => 'Choose the trade data workbook (.xlsx) to upload.']);
            }
            return [];
        }

        $parsed = TradeDataFileParser::parse($sheets);
        if ($parsed['errors']) {
            return back()->withInput($request->except(['data_file', 'sheets']))->withErrors(
                collect($parsed['errors'])->mapWithKeys(fn ($e, $i) => ["data_file_$i" => $e])->all()
            );
        }

        return $parsed;
    }

    protected function fillDataset(TradeDataset $dataset, Request $request): void
    {
        $dataset->fill([
            'title'            => trim($request->input('title')),
            'summary'          => trim((string) $request->input('summary')) ?: null,
            'reporter_country' => trim($request->input('reporter_country')),
            'open_percent'     => (int) $request->input('open_percent'),
            'open_hs_codes'    => [], // no free sample lines
            'seo_title'        => trim((string) $request->input('seo_title')) ?: null,
            'seo_description'  => trim((string) $request->input('seo_description')) ?: null,
            'sort_order'       => (int) $request->input('sort_order', 0),
            'is_active'        => $request->boolean('is_active'),
        ]);
    }

    /** Data warnings, plus a note when the Excel file could not be saved to S3. */
    protected function uploadWarnings(array $parsed): array
    {
        $w = array_slice($parsed['warnings'], 0, 20);
        if ($this->importer->storeError !== null) {
            array_unshift($w, 'The data was imported, but the Excel file could not be saved to S3 (' . \Illuminate\Support\Str::limit($this->importer->storeError, 160) . '). Check the AWS settings in .env.');
        }
        return $w;
    }

    /** Download an uploaded workbook back from S3. */
    public function downloadImport(\App\Models\TradeDataImport $import)
    {
        $disk = \Illuminate\Support\Facades\Storage::disk(TradeDataImportService::DISK);
        abort_if($import->storage_path === '' || !$disk->exists($import->storage_path), 404, 'This file is not stored on S3.');

        return $disk->download($import->storage_path, $import->original_filename);
    }

    protected function importSummary($import): string
    {
        return sprintf('Data uploaded: %s monthly rows, %s partner rows, %s shipments.',
            number_format($import->monthly_rows), number_format($import->partner_rows), number_format($import->shipment_rows));
    }

    public function bulkDestroyLeads(Request $request)
    {
        return $this->bulkDelete(\App\Models\TradeDataLead::class, $request);
    }

    public function bulkStatusLeads(Request $request)
    {
        return $this->bulkChangeStatus(\App\Models\TradeDataLead::class, $request);
    }
}
