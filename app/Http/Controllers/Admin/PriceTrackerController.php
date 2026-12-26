<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PriceTracker;
use App\Models\PriceTrackerLead;
use App\Models\ReportList;
use App\Services\PriceTrackerFileParser;
use App\Services\PriceTrackerImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PriceTrackerController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    public const REPORT_TYPE = 'Pricing Tracker';

    public function __construct(protected PriceTrackerImportService $importer)
    {
    }

    public function index(Request $request)
    {
        $query = PriceTracker::with(['report:id,name', 'regionSeries' => fn ($q) => $q->where('is_active', true)->withCount('monthlyPrices')])
            ->withCount(['regionSeries' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('created_at', 'desc');

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhereHas('report', fn ($r) => $r->where('name', 'like', "%{$search}%")));
        }

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        $trackers   = $query->paginate(15)->withQueryString();
        $categories = PriceTracker::whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
        $regions    = PriceTracker::$regions;

        return view('admin.price_trackers.index', compact('trackers', 'categories', 'regions'));
    }

    public function create(Request $request)
    {
        $report = null;
        if ($request->filled('report_id')) {
            $report = ReportList::with('reportCategory:id,name')->findOrFail($request->input('report_id'));
            if ($existing = PriceTracker::where('report_id', $report->id)->first()) {
                return redirect()->route('admin.price-trackers.edit', $existing)
                    ->with('success', 'This report already has a price tracker. You can update it here.');
            }
        }

        return view('admin.price_trackers.create', [
            'report'           => $report,
            'availableReports' => $report ? collect() : $this->reportsWithoutTracker(),
            'regions'          => PriceTracker::$regions,
            'regionCountries'  => PriceTracker::$regionCountries,
            'units'            => PriceTracker::$units,
        ]);
    }

    public function store(Request $request)
    {
        $this->validateForm($request, null);

        $report = ReportList::with('reportCategory:id,name')->findOrFail($request->input('report_id'));
        $parsed = $this->parseUploads($request);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $tracker = DB::transaction(function () use ($request, $report) {
            $tracker = new PriceTracker([
                'report_id' => $report->id,
                'name'      => trim($request->input('name')),
                'category'  => optional($report->reportCategory)->name,
                'currency'  => 'USD',
                'unit'      => trim($request->input('unit')),
                'is_active' => $request->boolean('is_active'),
            ]);
            $tracker->slug = PriceTracker::uniqueSlug($tracker->name);
            $tracker->setDriversFromText($request->input('drivers'));
            $tracker->save();
            return $tracker;
        });

        $summary = $this->saveRegions($tracker, $request, $parsed);

        return redirect()
            ->route('admin.price-trackers.edit', $tracker)
            ->with('success', "Price tracker '{$tracker->name}' created. " . $summary)
            ->with('warnings', $this->collectWarnings($parsed));
    }

    public function edit(PriceTracker $priceTracker)
    {
        $priceTracker->load(['report.reportCategory:id,name', 'regionSeries.monthlyPrices']);

        $summaries = $priceTracker->regionSeries->mapWithKeys(
            fn ($s) => [$s->region => PriceTrackerImportService::seriesSummary($s)]
        );

        return view('admin.price_trackers.edit', [
            'priceTracker' => $priceTracker,
            'report'       => $priceTracker->report,
            'regions'      => PriceTracker::$regions,
            'regionCountries' => PriceTracker::$regionCountries,
            'units'        => PriceTracker::$units,
            'summaries'    => $summaries,
        ]);
    }

    public function update(Request $request, PriceTracker $priceTracker)
    {
        $this->validateForm($request, $priceTracker);

        $parsed = $this->parseUploads($request);
        if ($parsed instanceof \Illuminate\Http\RedirectResponse) {
            return $parsed;
        }

        $priceTracker->fill([
            'name'      => trim($request->input('name')),
            'unit'      => trim($request->input('unit')),
            'is_active' => $request->boolean('is_active'),
        ]);
        if ($priceTracker->report) {
            $priceTracker->category = optional($priceTracker->report->reportCategory)->name ?? $priceTracker->category;
        }
        $priceTracker->setDriversFromText($request->input('drivers'));
        $priceTracker->save();

        $summary = $this->saveRegions($priceTracker, $request, $parsed);

        return redirect()
            ->route('admin.price-trackers.edit', $priceTracker)
            ->with('success', "Price tracker '{$priceTracker->name}' updated. " . $summary)
            ->with('warnings', $this->collectWarnings($parsed));
    }

    public function destroy(PriceTracker $priceTracker)
    {
        $name = $priceTracker->name;
        $priceTracker->delete();

        return redirect()
            ->route('admin.price-trackers.index')
            ->with('success', "Price tracker '{$name}' and all its price data deleted.");
    }

    /** Delete all uploaded prices (monthly and weekly) for one region of a tracker. */
    public function clearRegionData(PriceTracker $priceTracker, string $region)
    {
        $series = $priceTracker->regionSeries()->where('region', $region)->firstOrFail();
        $months = $series->monthlyPrices()->count();
        $weeks = $series->weeklyPrices()->count();

        DB::transaction(function () use ($series, $months, $weeks) {
            $series->monthlyPrices()->delete();
            $series->weeklyPrices()->delete();
            // Keep a note in the upload history
            \App\Models\PriceTrackerImport::create([
                'price_tracker_region_series_id' => $series->id,
                'original_filename' => 'Data removed',
                'storage_path' => '',
                'status' => 'removed',
                'total_rows' => $months + $weeks,
                'imported_rows' => 0,
                'failed_rows' => 0,
                'uploaded_by' => auth()->id(),
            ]);
        });

        $msg = PriceTracker::regionLabel($region) . ": removed $months month(s) and $weeks week(s) of prices. Upload a new file to replace them.";
        if ($priceTracker->is_active && !$this->hasData($priceTracker)) {
            $priceTracker->is_active = false;
            $msg .= ' The tracker was set to inactive because it has no price data now.';
        }
        $priceTracker->save(); // clears the website cache
        $priceTracker->touch();

        return redirect()->route('admin.price-trackers.edit', $priceTracker)->with('success', $msg);
    }

    public function toggleActive(PriceTracker $priceTracker)
    {
        if (!$priceTracker->is_active && !$this->hasData($priceTracker)) {
            return back()->with('error', "Upload a price file for '{$priceTracker->name}' before making it active.");
        }

        $priceTracker->update(['is_active' => !$priceTracker->is_active]);

        return back()->with(
            'success',
            "'{$priceTracker->name}' is now " . ($priceTracker->is_active ? 'active' : 'inactive') . '.'
        );
    }

    // ------------------------------------------------------------------
    // Leads (website forms)
    // ------------------------------------------------------------------

    /** What the visitor asked for, from the stored context. */
    public static function leadType(?string $context, ?array $alertRule = null): array
    {
        $context = (string) $context;
        if ($alertRule && str_starts_with($context, 'alert:')) {
            return ['Price alert', \App\Services\PriceTrackerAlertService::describe($alertRule), 'alert'];
        }
        if (str_starts_with($context, 'alert:')) {
            $triggers = \App\Services\PriceTrackerPublicService::alertTriggers();
            $key = substr($context, 6);
            return ['Price alert', $triggers[$key] ?? $key, 'alert'];
        }
        if (str_starts_with($context, 'sample:')) {
            return ['Price request', trim(substr($context, 7)), 'sample'];
        }
        return ['Forecast request', 'Asked for latest price and forecast', 'unlock'];
    }

    protected function leadsQuery(Request $request)
    {
        $q = PriceTrackerLead::with(['tracker:id,name,slug,report_id', 'tracker.report.reportDetail:id,report_list_id,slug_url', 'regionSeries:id,region,country'])->latest();
        if ($from = $request->input('from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('to')) {
            $q->whereDate('created_at', '<=', $to);
        }
        if ($type = $request->input('type')) {
            match ($type) {
                'alert' => $q->where('unlock_context', 'like', 'alert:%'),
                'sample' => $q->where('unlock_context', 'like', 'sample:%'),
                'unlock' => $q->where(fn ($x) => $x->where('unlock_context', 'unlock')->orWhereNull('unlock_context')),
                default => null,
            };
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($tracker = $request->input('tracker')) {
            $q->where('price_tracker_id', $tracker);
        }
        if ($search = trim((string) $request->input('search'))) {
            $q->where(fn ($x) => $x->where('full_name', 'like', "%{$search}%")
                ->orWhere('work_email', 'like', "%{$search}%")
                ->orWhere('company', 'like', "%{$search}%"));
        }
        return $q;
    }

    public function leads(Request $request)
    {
        $leads = $this->leadsQuery($request)->paginate(20)->withQueryString();
        $trackers = PriceTracker::orderBy('name')->get(['id', 'name']);
        $counts = [
            'all' => PriceTrackerLead::count(),
            'unlock' => PriceTrackerLead::where(fn ($x) => $x->where('unlock_context', 'unlock')->orWhereNull('unlock_context'))->count(),
            'sample' => PriceTrackerLead::where('unlock_context', 'like', 'sample:%')->count(),
            'alert' => PriceTrackerLead::where('unlock_context', 'like', 'alert:%')->count(),
        ];
        return view('admin.price_trackers.leads', compact('leads', 'trackers', 'counts'));
    }

    public function exportLeads(Request $request)
    {
        $esc = fn ($v) => preg_match('/[",\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        $rows = ['Submitted (IST),Type,Details,Name,Work email,Company,Commodity,Region,Country,Status,Notes'];
        foreach ($this->leadsQuery($request)->cursor() as $l) {
            [$type, $detail] = self::leadType($l->unlock_context, $l->alert_rule);
            $rows[] = implode(',', array_map($esc, [
                $l->created_at->copy()->timezone('Asia/Kolkata')->format('Y-m-d H:i'), $type, $detail, $l->full_name, $l->work_email, $l->company,
                optional($l->tracker)->name, $l->regionSeries ? PriceTracker::regionLabel($l->regionSeries->region) : '',
                optional($l->regionSeries)->country,
                PriceTrackerLead::$statuses[$l->status ?? 'new'] ?? $l->status, $l->admin_notes,
            ]));
        }
        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="price-tracker-leads-' . now()->format('Y-m-d') . '.csv"',
        ]);
    }

    public function updateLead(Request $request, PriceTrackerLead $lead)
    {
        $data = $request->validate([
            'full_name'   => 'required|string|max:255',
            'work_email'  => 'required|email|max:255',
            'company'     => 'required|string|max:255',
            'status'      => ['required', Rule::in(array_keys(PriceTrackerLead::$statuses))],
            'admin_notes' => 'nullable|string|max:5000',
        ]);
        if ($lead->alert_rule) {
            $data['alert_active'] = $request->boolean('alert_active');
        }
        $lead->update($data);

        return back()->with('success', "Lead for {$lead->full_name} updated.");
    }

    public function destroyLead(PriceTrackerLead $lead)
    {
        $lead->delete();
        return back()->with('success', 'Lead deleted.');
    }

    /** Sample upload file in the expected format. */
    public function template()
    {
        $rows = ["Month,Pricing in Dollar,Pricing Growth Rate in Percentage"];
        $m = now()->startOfMonth()->subMonths(11);
        for ($i = 0; $i < 15; $i++) {
            $rows[] = $m->copy()->addMonths($i)->format('Y-m') . ',,';
        }

        return response("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="price-tracker-upload-template.csv"',
        ]);
    }

    // ------------------------------------------------------------------

    protected function validateForm(Request $request, ?PriceTracker $tracker): void
    {
        $regionKeys = array_keys(PriceTracker::$regions);

        $rules = [
            'name'          => 'required|string|max:255',
            'unit'          => 'required|string|max:50',
            'drivers'       => 'nullable|string|max:3000',
            'is_active'     => 'boolean',
            'regions'       => 'nullable|array',
            'regions.*'     => Rule::in($regionKeys),
            'price_files'   => 'nullable|array',
            'price_files.*' => 'nullable|file|max:5120|mimes:csv,txt,xlsx,xls',
            'price_csv'     => 'nullable|array',
            'price_csv.*'   => 'nullable|string|max:500000',
            'weekly_csv'    => 'nullable|array',
            'weekly_csv.*'  => 'nullable|string|max:500000',
            'countries'     => 'nullable|array',
            'countries.*'   => 'nullable|string|max:100',
        ];
        if (!$tracker) {
            $rules['report_id'] = ['required', 'exists:report_lists,id', Rule::unique('price_trackers', 'report_id')];
        }

        $request->validate($rules, [
            'report_id.required'  => 'Choose the report this price tracker belongs to.',
            'report_id.unique'    => 'This report already has a price tracker.',
            'price_files.*.mimes' => 'Price files must be .xlsx or .csv.',
            'price_files.*.max'   => 'Price files must be under 5 MB.',
        ]);
    }

    /**
     * Read every uploaded price file. Returns [regionKey => parsed] or, if any
     * file has errors, a redirect back to the form listing them (nothing saved).
     */
    protected function parseUploads(Request $request)
    {
        $parsed = [];
        $errors = [];

        foreach (array_keys(PriceTracker::$regions) as $key) {
            $csv  = (string) $request->input("price_csv.$key", '');
            $file = $request->file("price_files.$key");

            if (trim($csv) === '' && $file) {
                $ext = strtolower($file->getClientOriginalExtension());
                if (in_array($ext, ['csv', 'txt'], true)) {
                    $csv = (string) file_get_contents($file->getRealPath());
                } else {
                    $errors["price_files.$key"] = 'This Excel file could not be read in the browser. Please re-select it, or save it as CSV and upload that.';
                    continue;
                }
            }
            $weeklyCsv = (string) $request->input("weekly_csv.$key", '');
            if (trim($csv) === '' && trim($weeklyCsv) === '') {
                continue;
            }

            $result = trim($csv) !== ''
                ? PriceTrackerFileParser::parse($csv)
                : ['rows' => [], 'errors' => [], 'warnings' => [], 'decimals' => 0];
            $weekly = trim($weeklyCsv) !== '' ? PriceTrackerFileParser::parseWeekly($weeklyCsv) : null;
            $allErrors = array_merge($result['errors'], $weekly['errors'] ?? []);
            if ($allErrors) {
                $shown = array_slice($allErrors, 0, 8);
                $more  = count($allErrors) - count($shown);
                $errors["price_files.$key"] = PriceTracker::regionLabel($key) . ' file: ' . implode(' | ', $shown) . ($more > 0 ? " | and $more more" : '');
                continue;
            }
            $parsed[$key] = ['result' => $result, 'weekly' => $weekly, 'file' => $file];
        }

        if ($errors) {
            return back()->withInput($request->except('price_files'))->withErrors($errors);
        }

        return $parsed;
    }

    /** Activate ticked regions, deactivate unticked ones (data is kept), import files. */
    protected function saveRegions(PriceTracker $tracker, Request $request, array $parsed): string
    {
        $selected = array_unique(array_merge($request->input('regions', []), array_keys($parsed)));

        $tracker->regionSeries()->whereNotIn('region', $selected ?: ['__none__'])->update(['is_active' => false]);

        $imported = [];
        foreach ($selected as $key) {
            $series = $tracker->regionSeries()->firstOrCreate(['region' => $key], ['is_active' => true]);
            $series->is_active = true;
            $series->country = $this->cleanCountry($key, $request->input("countries.$key"));
            $series->save();
            if (isset($parsed[$key])) {
                $p = $parsed[$key];
                $this->importer->import($series, $p['result'], $p['file'], auth()->id(), $p['weekly']);
                $parts = [];
                if (count($p['result']['rows'])) $parts[] = count($p['result']['rows']) . ' months';
                if ($p['weekly'] && count($p['weekly']['rows'])) $parts[] = count($p['weekly']['rows']) . ' weeks';
                $imported[] = PriceTracker::regionLabel($key) . ' (' . implode(', ', $parts) . ')';
            }
        }

        $msg = $imported ? 'Prices uploaded: ' . implode(', ', $imported) . '.' : '';

        // New prices can meet visitors' alert conditions: email them now
        if ($imported && $tracker->is_active) {
            $sent = app(\App\Services\PriceTrackerAlertService::class)->checkAll($tracker->id);
            if ($sent) {
                $msg .= ' ' . $sent . ' price alert email' . ($sent > 1 ? 's' : '') . ' sent.';
            }
        }

        if ($tracker->is_active && !$this->hasData($tracker)) {
            $tracker->update(['is_active' => false]);
            $msg .= ' The tracker was set to inactive because no price file has been uploaded yet.';
        }

        return trim($msg);
    }

    /** Country must be one of the region's list (or free text for regions without a list, e.g. Global). */
    protected function cleanCountry(string $region, ?string $country): ?string
    {
        $country = trim((string) $country);
        if ($country === '') {
            return null;
        }
        $list = PriceTracker::$regionCountries[$region] ?? null;
        if ($list === null) {
            return mb_substr($country, 0, 100);
        }
        foreach ($list as $c) {
            if (strcasecmp($c, $country) === 0) {
                return $c;
            }
        }
        return null;
    }

    protected function collectWarnings(array $parsed): array
    {
        $out = [];
        foreach ($parsed as $key => $p) {
            foreach ($p['result']['warnings'] as $w) {
                $out[] = PriceTracker::regionLabel($key) . ': ' . $w;
            }
            foreach ($p['weekly']['warnings'] ?? [] as $w) {
                $out[] = PriceTracker::regionLabel($key) . ' (weekly): ' . $w;
            }
        }
        return array_slice($out, 0, 20);
    }

    protected function hasData(PriceTracker $tracker): bool
    {
        return $tracker->regionSeries()->where('is_active', true)
            ->where(fn ($q) => $q->whereHas('monthlyPrices')->orWhereHas('weeklyPrices'))->exists();
    }

    protected function reportsWithoutTracker()
    {
        return ReportList::where('report_type', self::REPORT_TYPE)
            ->whereDoesntHave('priceTracker')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function bulkDestroyLeads(Request $request)
    {
        return $this->bulkDelete(\App\Models\PriceTrackerLead::class, $request);
    }

    public function bulkStatusLeads(Request $request)
    {
        return $this->bulkChangeStatus(\App\Models\PriceTrackerLead::class, $request);
    }
}
