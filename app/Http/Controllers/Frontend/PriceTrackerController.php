<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\FrontendController;
use App\Models\Newsletter;
use App\Models\PriceTracker;
use App\Models\PriceTrackerLead;
use App\Services\PriceTrackerAlertService;
use App\Services\PriceTrackerPublicService;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PriceTrackerController extends FrontendController
{
    public function __construct(protected SeoService $seoService, protected PriceTrackerPublicService $trackers)
    {
    }

    /** /price-tracker : all commodities, first one selected */
    public function index(Request $request)
    {
        return $this->render($request, null);
    }

    /** /price-tracker/{slug} : one commodity selected */
    public function show(Request $request, string $slug)
    {
        return $this->render($request, $slug);
    }

    protected function render(Request $request, ?string $slug)
    {
        $unlocked = $this->trackers->hasAccess($request);
        $list = $this->trackers->listPage(null, null, 1, $unlocked);

        // Only the commodity on screen is loaded in full; the list holds 20 short entries
        $firstSlug = $list['items'][0]['slug'] ?? null;
        $selected = $slug !== null
            ? $this->trackers->oneForVisitor($slug, $unlocked)
            : ($firstSlug ? $this->trackers->oneForVisitor($firstSlug, $unlocked) : null);
        if ($slug !== null && !$selected) {
            abort(404);
        }

        $seo = $this->seoService->getBaseSeo($request);
        if ($slug !== null) {
            $seo['title'] = $selected['name'] . ' Price Tracker: Monthly Prices, Trend & Forecast | Epignosis Insights';
            $seo['description'] = 'Monthly ' . $selected['name'] . ' prices (' . $selected['currency'] . '/' . $selected['unit'] . ') by region, price history, key price drivers and forecasts from Epignosis Insights.';
            $seo['canonical'] = url('/price-tracker/' . $selected['slug']);
        } else {
            $seo['title'] = 'Commodity Price Tracker: Monthly Prices & Forecasts | Epignosis Insights';
            $seo['description'] = 'Track monthly commodity prices by region with price history, key price drivers and forecasts from Epignosis Insights.';
            $seo['canonical'] = url('/price-tracker');
        }
        if ($selected) {
            $seo['raw_head'] = trim(($seo['raw_head'] ?? '') . "\n    " . $this->trackers->datasetSchema($selected, url('/price-tracker/' . $selected['slug'])));
        }

        // Script data: the selected commodity in full, the first list page in short form
        $trackers = $selected ? [$selected] : [];
        foreach ($list['items'] as $item) {
            if (!$selected || $item['slug'] !== $selected['slug']) {
                $trackers[] = $item;
            }
        }
        $payload = $this->trackers->payload($trackers, $selected['slug'] ?? null, $unlocked, $request, 'hub');
        $payload['list'] = $list;
        $payload['categories'] = $this->trackers->categories();
        $payload['endpoints']['list'] = route('price-tracker.list');
        $payload['endpoints']['data'] = route('price-tracker.data', '__SLUG__');

        return view('pages.price-tracker.index', [
            'seo' => $seo,
            'list' => $list,
            'hero' => $this->trackers->heroStats($unlocked),
            'selected' => $selected,
            'unlocked' => $unlocked,
            'payload' => $payload,
        ]);
    }

    /** One page of the commodity list (JSON): search, category and "Show more". */
    public function listJson(Request $request)
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:150',
            'page' => 'nullable|integer|min:1|max:10000',
        ]);
        $unlocked = $this->trackers->hasAccess($request);

        return response()->json($this->trackers->listPage($data['q'] ?? null, $data['category'] ?? null, (int) ($data['page'] ?? 1), $unlocked));
    }

    /** One commodity in full (JSON), as this visitor may see it. */
    public function dataJson(Request $request, string $slug)
    {
        $t = $this->trackers->oneForVisitor($slug, $this->trackers->hasAccess($request));
        abort_unless($t, 404);

        return response()->json($t);
    }

    /**
     * "Get latest price & forecast" form. Saves the lead and emails sales, who send
     * the prices by hand. Nothing is unlocked on the website.
     */
    public function unlock(Request $request)
    {
        if ($request->filled('website')) { // hidden honeypot field: bots fill it
            return response()->json(['ok' => true]);
        }
        if ($fail = $this->captchaFails($request)) {
            return $fail;
        }

        $data = $request->validate([
            'full_name'  => 'required|string|max:255',
            'work_email' => 'required|email|max:255',
            'company'    => 'required|string|max:255',
            'consent'    => 'accepted',
            'tracker_id' => 'nullable|integer|exists:price_trackers,id',
            'region'     => 'nullable|string|max:50',
        ], [
            'consent.accepted' => 'Please agree to be contacted about this price tracker.',
        ]);

        $tracker = !empty($data['tracker_id']) ? PriceTracker::find($data['tracker_id']) : null;
        $seriesId = $tracker && !empty($data['region'])
            ? optional($tracker->regionSeries()->where('region', $data['region'])->first())->id
            : null;

        $lead = PriceTrackerLead::create([
            'full_name' => $data['full_name'],
            'work_email' => $data['work_email'],
            'company' => $data['company'],
            'price_tracker_id' => $tracker->id ?? null,
            'price_tracker_region_series_id' => $seriesId,
            'unlock_context' => 'unlock',
            'consent_at' => now(),
        ]);

        $where = $seriesId ? optional(\App\Models\PriceTrackerRegionSeries::find($seriesId)) : null;
        $whereText = $where && $where->region ? ' for ' . PriceTracker::regionLabel($where->region) . ($where->country ? ' (' . $where->country . ')' : '') : '';
        $this->notifySales($lead, $tracker, 'Price Tracker Forecast Request',
            'Asked for the latest price and forecast' . $whereText . '. These are not shown on the website: please send them by email.');

        // Only remembers name / email / company to pre-fill the other forms
        return response()->json([
            'ok' => true,
            'message' => 'Thank you. Our analyst team will email the latest ' . ($tracker ? $tracker->name . ' ' : '') . 'price and forecast to ' . $data['work_email'] . ' within one business day.',
        ])->withCookie(Cookie::make(PriceTrackerPublicService::LEAD_COOKIE, json_encode([
            'name' => $data['full_name'], 'email' => $data['work_email'], 'company' => $data['company'],
        ]), PriceTrackerPublicService::ACCESS_DAYS * 24 * 60));
    }

    /**
     * Request for a region/country that is not shown on the website (or a general sample).
     * Same fields as the unlock form; saved as a lead and emailed to sales.
     */
    public function requestPrices(Request $request)
    {
        if ($request->filled('website')) {
            return response()->json(['ok' => true]);
        }
        if ($fail = $this->captchaFails($request)) {
            return $fail;
        }

        $data = $request->validate([
            'full_name'  => 'required|string|max:255',
            'work_email' => 'required|email|max:255',
            'company'    => 'required|string|max:255',
            'consent'    => 'accepted',
            'tracker_id' => 'required|integer|exists:price_trackers,id',
            'kind'       => 'nullable|in:country,region,report',
            'target'     => 'nullable|string|max:120',
            'region'     => 'nullable|string|max:120',
        ], [
            'consent.accepted' => 'Please agree to be contacted about this price tracker.',
        ]);

        $tracker = PriceTracker::find($data['tracker_id']);
        $target = trim(($data['target'] ?? '') . (($data['kind'] ?? '') === 'country' && !empty($data['region']) ? ', ' . $data['region'] : ''));

        $lead = PriceTrackerLead::create([
            'full_name' => $data['full_name'],
            'work_email' => $data['work_email'],
            'company' => $data['company'],
            'price_tracker_id' => $tracker->id,
            'unlock_context' => mb_substr('sample:' . ($target !== '' ? $target : 'full report'), 0, 255),
            'consent_at' => now(),
        ]);

        $this->notifySales($lead, $tracker, 'Price Tracker Sample Request',
            'Requested ' . $tracker->name . ' prices' . ($target !== '' ? ' for ' . $target : '') . ' (not shown on the website).');

        return response()->json(['ok' => true]);
    }

    /**
     * Price alert sign-up with a condition, e.g. "price falls below $4.20/kg" or
     * "price drops 5% or more month on month". Saved as a lead; sales is emailed;
     * the visitor is emailed when the condition is met (PriceTrackerAlertService).
     */
    public function alert(Request $request)
    {
        if ($request->filled('website')) {
            return response()->json(['ok' => true, 'message' => 'Alert created.']);
        }
        if ($fail = $this->captchaFails($request)) {
            return $fail;
        }

        $data = $request->validate([
            'full_name'  => 'required|string|max:255',
            'work_email' => 'required|email|max:255',
            'company'    => 'required|string|max:255',
            'tracker_id' => 'required|integer|exists:price_trackers,id',
            'region'     => 'required|string|max:50',
            'direction'  => ['required', Rule::in(PriceTrackerAlertService::DIRECTIONS)],
            'type'       => ['required_unless:direction,any', 'nullable', Rule::in(PriceTrackerAlertService::TYPES)],
            'value'      => ['required_unless:direction,any', 'nullable', 'numeric', 'gt:0', 'max:1000000000'],
            'basis'      => ['required', Rule::in(PriceTrackerAlertService::BASES)],
        ], [
            'value.required_unless' => 'Enter the price or % for your alert.',
            'value.gt' => 'The alert value must be more than 0.',
        ]);

        $tracker = PriceTracker::where('is_active', true)->find($data['tracker_id']);
        $series = $tracker?->regionSeries()->where('region', $data['region'])->where('is_active', true)->first();
        if (!$series) {
            throw ValidationException::withMessages(['region' => 'Prices for this region are not available for alerts.']);
        }
        if ($data['direction'] !== 'any' && $data['type'] === 'pct' && $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'A % move must be between 0.1 and 100.']);
        }
        if ($data['basis'] === 'week' && !$series->weeklyPrices()->exists()) {
            $data['basis'] = 'month';
        }

        $rule = PriceTrackerAlertService::buildRule($data, $tracker, $series);
        $condition = PriceTrackerAlertService::describe($rule);

        $lead = PriceTrackerLead::create([
            'full_name' => $data['full_name'],
            'work_email' => $data['work_email'],
            'company' => $data['company'],
            'price_tracker_id' => $tracker->id,
            'price_tracker_region_series_id' => $series->id,
            'unlock_context' => 'alert:' . ($rule['direction'] === 'any' ? 'any' : $rule['direction'] . '_' . $rule['type']),
            'alert_rule' => $rule,
            'alert_active' => true,
            'consent_at' => now(),
        ]);
        app(PriceTrackerAlertService::class)->startFrom($lead);

        Newsletter::firstOrCreate(['email' => strtolower($data['work_email'])]);

        $this->notifySales($lead, $tracker, 'Price Alert Request', 'Price alert set: ' . $condition . '.');

        return response()->json([
            'ok' => true,
            'condition' => $condition,
            'message' => 'We will email ' . $data['work_email'] . ' when ' . $tracker->name . ': ' . lcfirst($condition) . '.',
        ]);
    }

    /** Link in the alert email: switch the alert off. */
    public function stopAlert(PriceTrackerLead $lead)
    {
        $lead->update(['alert_active' => false]);

        return response()->view('pages.price-tracker.alert-stopped', [
            'commodity' => optional($lead->tracker)->name,
            'condition' => $lead->alert_rule ? PriceTrackerAlertService::describe($lead->alert_rule) : null,
            'trackerUrl' => $lead->tracker ? url('/price-tracker/' . $lead->tracker->slug) : url('/price-tracker'),
        ]);
    }

    /**
     * Google reCAPTCHA check, same keys as the contact and request forms (config/services.php).
     * Returns a 422 response when the check fails, or null when it passes.
     */
    protected function captchaFails(Request $request)
    {
        $secret = config('services.recaptcha.secret');
        if (!$secret || $secret === 'your_secret_key') {
            return null; // captcha not configured
        }
        $token = (string) $request->input('g-recaptcha-response', '');
        $ok = false;
        if ($token !== '') {
            try {
                $res = \Illuminate\Support\Facades\Http::withoutVerifying()->asForm()->timeout(8)
                    ->post('https://www.google.com/recaptcha/api/siteverify', [
                        'secret' => $secret,
                        'response' => $token,
                        'remoteip' => $request->ip(),
                    ])->json();
                $ok = !empty($res['success']);
            } catch (\Throwable $e) {
                Log::warning('Price tracker reCAPTCHA check failed: ' . $e->getMessage());
            }
        }
        return $ok ? null : response()->json([
            'message' => 'Please confirm you are not a robot.',
            'errors' => ['g-recaptcha-response' => ['Please tick "I\'m not a robot" and try again.']],
        ], 422);
    }

    protected function notifySales(PriceTrackerLead $lead, ?PriceTracker $tracker, string $label, string $message): void
    {
        try {
            $data = [
                'siteName' => 'Epignosisinsights',
                'siteUrl' => url('/'),
                'inquiryType' => $label . ($tracker ? ' - ' . $tracker->name : ''),
                'name' => $lead->full_name,
                'email' => $lead->work_email,
                'phone' => '',
                'companyName' => $lead->company,
                'country' => '',
                'usage' => '',
                'jobTitle' => '',
                'messageText' => $message . (preg_match('/@(gmail|yahoo|hotmail|outlook|live|icloud|rediffmail|aol)\./i', $lead->work_email) ? ' (Note: personal email address.)' : ''),
                'reportName' => $tracker ? (optional($tracker->report)->name ?: $tracker->name . ' Price Tracker') : 'Price Tracker',
            ];
            \App\Jobs\SendInquiryEmailJob::dispatch($data, 'New Inquiry Received: ' . $data['inquiryType']);
        } catch (\Throwable $e) {
            Log::error('Price tracker email failed: ' . $e->getMessage());
        }
    }
}
