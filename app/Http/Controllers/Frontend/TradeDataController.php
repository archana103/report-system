<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\FrontendController;
use App\Models\TradeDataLead;
use App\Models\TradeDataset;
use App\Services\SeoService;
use App\Services\TradeDataPublicService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Public Trade Data pages and the "Request full access" form. */
class TradeDataController extends FrontendController
{
    public function __construct(protected SeoService $seoService, protected TradeDataPublicService $trade)
    {
    }

    /** /trade-data : all active trade data pages */
    public function index(Request $request)
    {
        $everything = collect($this->trade->list());
        $q = trim((string) $request->input('q', ''));
        $all = $q === '' ? $everything : $everything->filter(fn ($d) => static::matches($d, $q))->values();

        $perPage = 12;
        $lastPage = max(1, (int) ceil($all->count() / $perPage));
        $page = max(1, (int) $request->input('page', 1));
        if ($page > $lastPage) {
            // A page past the end (old link, typed number): go to the last page that exists
            return redirect()->to(url('/trade-data') . '?' . http_build_query(array_filter(['q' => $q ?: null, 'page' => $lastPage > 1 ? $lastPage : null])));
        }

        $datasets = new LengthAwarePaginator(
            $all->forPage($page, $perPage)->values(),
            $all->count(),
            $perPage,
            $page,
            ['path' => url('/trade-data'), 'query' => $q !== '' ? ['q' => $q] : []]
        );

        // Hero figures cover every trade data page, whatever page or search is shown
        $hero = [
            'pages' => $everything->count(),
            'hs_lines' => $everything->sum(fn ($d) => $d['stats']['hs_lines'] ?? 0),
            'latest' => $everything->pluck('stats.month_to')->filter()->max(),
        ];

        $seo = $this->seoService->getBaseSeo($request);
        $seo['title'] = 'Import Export Trade Data by HS Code | Epignosis Insights' . ($page > 1 && $q === '' ? ' - Page ' . $page : '');
        $seo['description'] = 'Monthly import and export values, volumes, partner countries, ports and shipment records by HS code, from Epignosis Insights.';
        // Each list page is its own address for search engines; search results point to the main list
        $seo['canonical'] = $q === '' && $page > 1 ? url('/trade-data') . '?page=' . $page : url('/trade-data');

        return view('pages.trade-data.index', compact('seo', 'datasets', 'q', 'hero'));
    }

    /**
     * Search: an HS code (2-10 digits, spaces or dots allowed) matches codes starting with it,
     * e.g. 8471 finds 847150. Words must all appear in the title, country, description or product names.
     */
    protected static function matches(array $d, string $q): bool
    {
        $digits = preg_replace('/[\s.]/', '', $q);
        if (preg_match('/^\d{2,10}$/', $digits)) {
            foreach ($d['hs'] ?? [] as $code) {
                if (str_starts_with((string) $code, $digits)) {
                    return true;
                }
            }
        }
        $hay = mb_strtolower(implode(' ', array_merge(
            [$d['title'] ?? '', $d['reporter'] ?? '', $d['summary'] ?? ''],
            $d['products'] ?? [],
            $d['hs'] ?? []
        )));
        foreach (preg_split('/\s+/', mb_strtolower($q)) as $word) {
            if ($word !== '' && !str_contains($hay, $word)) {
                return false;
            }
        }
        return true;
    }

    /** /trade-data/{slug} : one trade data page */
    public function show(Request $request, string $slug)
    {
        $dataset = $this->trade->find($slug);
        abort_unless($dataset && !empty($dataset->stats['months']), 404);

        $url = url('/trade-data/' . $dataset->slug);
        $seo = $this->seoService->getBaseSeo($request);
        $seo['title'] = $dataset->seo_title ?: $dataset->title . ': Import Export Data by HS Code | Epignosis Insights';
        $seo['description'] = $dataset->seo_description ?: ($dataset->summary ?: 'Monthly ' . $dataset->reporter_country . ' import and export values, partner countries, ports and shipment records by HS code.');
        $seo['canonical'] = $url;
        $seo['raw_head'] = trim(($seo['raw_head'] ?? '') . "\n    " . $this->trade->datasetSchema($dataset, $url));

        $payload = $this->trade->payload($dataset);
        $payload['endpoints'] = [
            'request' => route('trade-data.request'),
            'shipments' => route('trade-data.shipments', $dataset->slug),
        ];
        $payload['subjects'] = TradeDataLead::$subjects;
        $payload['recaptcha_site_key'] = config('services.recaptcha.site_key');

        return view('pages.trade-data.show', [
            'seo' => $seo,
            'dataset' => $dataset,
            'payload' => $payload,
            'others' => collect($this->trade->list())->where('slug', '!=', $dataset->slug)->take(6)->values()->all(),
        ]);
    }

    /** One page of shipment records (JSON), already masked. */
    public function shipments(Request $request, string $slug)
    {
        $dataset = $this->trade->find($slug);
        abort_unless($dataset, 404);
        $data = $request->validate([
            'hs' => 'required|string|max:12',
            'flow' => ['required', Rule::in(['Import', 'Export'])],
            'page' => 'nullable|integer|min:1|max:100000',
        ]);

        return response()->json($this->trade->shipments($dataset, $data['hs'], $data['flow'], (int) ($data['page'] ?? 1)));
    }

    /** "Request full access" form: saved as a lead and emailed to sales. */
    public function requestAccess(Request $request)
    {
        if ($request->filled('website')) { // hidden honeypot field: bots fill it
            return response()->json(['ok' => true]);
        }
        if ($fail = $this->captchaFails($request)) {
            return $fail;
        }

        $data = $request->validate([
            'full_name'   => 'required|string|max:255',
            'work_email'  => 'required|email|max:255',
            'company'     => 'required|string|max:255',
            'phone'       => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-\s.]{6,40}$/'],
            'country'     => 'required|string|max:100',
            'usage'       => ['required', Rule::in(['Business', 'Personal'])],
            'subject'     => ['required', Rule::in(TradeDataLead::$subjects)],
            'hs_interest' => 'nullable|string|max:255',
            'requirement' => 'required|string|max:3000',
            'consent'     => 'accepted',
            'dataset_id'  => 'nullable|integer|exists:trade_datasets,id',
            'viewed_hs'   => 'nullable|string|max:12',
            'viewed_flow' => ['nullable', Rule::in(['Import', 'Export'])],
        ], [
            'phone.regex' => 'Please enter a valid phone number.',
            'consent.accepted' => 'Please agree to be contacted about this request.',
        ]);

        $lead = TradeDataLead::create([
            'trade_dataset_id' => $data['dataset_id'] ?? null,
            'full_name' => $data['full_name'],
            'work_email' => $data['work_email'],
            'company' => $data['company'],
            'phone' => $data['phone'],
            'country' => $data['country'],
            'usage' => $data['usage'],
            'subject' => $data['subject'],
            'hs_interest' => $data['hs_interest'] ?? null,
            'requirement' => $data['requirement'],
            'viewed_hs' => $data['viewed_hs'] ?? null,
            'viewed_flow' => $data['viewed_flow'] ?? null,
            'consent_at' => now(),
            'status' => 'new',
        ]);

        $this->notifySales($lead);

        return response()->json([
            'ok' => true,
            'message' => 'Thank you, ' . $data['full_name'] . '. A trade data specialist will contact you at ' . $data['work_email'] . ' within one business day with pricing and a sample Excel export.',
        ]);
    }

    /** Google reCAPTCHA check, same keys as the other forms. Null when it passes or is not set up. */
    protected function captchaFails(Request $request)
    {
        $secret = config('services.recaptcha.secret');
        if (!$secret || $secret === 'your_secret_key') {
            return null;
        }
        $token = (string) $request->input('g-recaptcha-response', '');
        $ok = false;
        if ($token !== '') {
            try {
                $res = \Illuminate\Support\Facades\Http::withoutVerifying()->asForm()->timeout(8)
                    ->post('https://www.google.com/recaptcha/api/siteverify', [
                        'secret' => $secret, 'response' => $token, 'remoteip' => $request->ip(),
                    ])->json();
                $ok = !empty($res['success']);
            } catch (\Throwable $e) {
                Log::warning('Trade data reCAPTCHA check failed: ' . $e->getMessage());
            }
        }
        return $ok ? null : response()->json([
            'message' => 'Please confirm you are not a robot.',
            'errors' => ['g-recaptcha-response' => ['Please tick "I\'m not a robot" and try again.']],
        ], 422);
    }

    protected function notifySales(TradeDataLead $lead): void
    {
        try {
            $dataset = $lead->trade_dataset_id ? TradeDataset::find($lead->trade_dataset_id) : null;
            $data = [
                'siteName' => 'Epignosisinsights',
                'siteUrl' => url('/'),
                'inquiryType' => 'Trade Data Access Request' . ($dataset ? ' - ' . $dataset->title : ''),
                'name' => $lead->full_name,
                'email' => $lead->work_email,
                'phone' => $lead->phone,
                'companyName' => $lead->company,
                'country' => $lead->country,
                'usage' => $lead->usage,
                'jobTitle' => '',
                'messageText' => $lead->subject . '. HS codes of interest: ' . ($lead->hs_interest ?: '—')
                    . '. Requirement: ' . $lead->requirement
                    . ($lead->viewed_hs ? ' (Was viewing HS ' . $lead->viewed_hs . ', ' . strtolower((string) $lead->viewed_flow) . 's.)' : '')
                    . (preg_match('/@(gmail|yahoo|hotmail|outlook|live|icloud|rediffmail|aol)\./i', $lead->work_email) ? ' (Note: personal email address.)' : ''),
                'reportName' => $dataset ? $dataset->title : 'Trade Data',
            ];
            \App\Jobs\SendInquiryEmailJob::dispatch($data, 'New Inquiry Received: ' . $data['inquiryType']);
        } catch (\Throwable $e) {
            Log::error('Trade data email failed: ' . $e->getMessage());
        }
    }
}
