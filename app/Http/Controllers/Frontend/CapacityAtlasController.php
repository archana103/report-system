<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\FrontendController;
use App\Models\CapacityLead;
use App\Models\CapacityProduct;
use App\Services\CapacityPublicService;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Public Epignosis Capacity Atlas pages and the "Request full data" form. */
class CapacityAtlasController extends FrontendController
{
    public function __construct(protected SeoService $seoService, protected CapacityPublicService $atlas)
    {
    }

    /** /capacity-atlas : every active product, with search, vertical filter and a world map of plants */
    public function index(Request $request)
    {
        $everything = collect($this->atlas->list());
        $q = trim((string) $request->input('q', ''));
        $vertical = trim((string) $request->input('vertical', ''));
        $all = $everything
            ->when($vertical !== '', fn ($c) => $c->where('vertical', $vertical))
            ->when($q !== '', fn ($c) => $c->filter(fn ($p) => static::matches($p, $q)))
            ->values();

        $perPage = 12;
        $lastPage = max(1, (int) ceil($all->count() / $perPage));
        $page = max(1, (int) $request->input('page', 1));
        $query = array_filter(['q' => $q ?: null, 'vertical' => $vertical ?: null]);
        if ($page > $lastPage) {
            return redirect()->to(url('/capacity-atlas') . '?' . http_build_query($query + array_filter(['page' => $lastPage > 1 ? $lastPage : null])));
        }
        $products = new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page,
            ['path' => url('/capacity-atlas'), 'query' => $query]);

        $hero = [
            'products' => $everything->count(),
            'plants' => $everything->sum('plants'),
            'countries' => $everything->max('countries'),
            'first' => $everything->pluck('first_year')->filter()->min(),
            'last' => $everything->pluck('last_year')->filter()->max(),
        ];
        $verticals = $everything->pluck('vertical')->filter()->unique()->sort()->values()->all();

        $seo = $this->seoService->getBaseSeo($request);
        $seo['title'] = 'Epignosis Capacity Atlas: Production Capacity by Factory, Country and Company | Epignosis Insights' . ($page > 1 && $q === '' && $vertical === '' ? ' - Page ' . $page : '');
        $seo['description'] = 'Where products are made: production capacity and output plant by plant across the globe, with owners, locations, utilisation and new plants, expansions and closures to 2030.';
        $seo['canonical'] = $q === '' && $vertical === '' && $page > 1 ? url('/capacity-atlas') . '?page=' . $page : url('/capacity-atlas');

        $map = $everything->count() ? $this->atlas->mapPoints() : [];

        return view('pages.capacity-atlas.index', compact('seo', 'products', 'q', 'vertical', 'hero', 'verticals', 'map', 'everything'));
    }

    protected static function matches(array $p, string $q): bool
    {
        $hay = mb_strtolower(implode(' ', [$p['name'], $p['vertical'], $p['summary']]));
        foreach (preg_split('/\s+/', mb_strtolower($q)) as $w) {
            if ($w !== '' && !str_contains($hay, $w)) {
                return false;
            }
        }
        return true;
    }

    /** /capacity-atlas/{slug} : one product */
    public function show(Request $request, string $slug)
    {
        $product = $this->atlas->find($slug);
        abort_unless($product, 404);

        $url = url('/capacity-atlas/' . $product->slug);
        $s = $product->stats ?? [];
        $short = CapacityPublicService::shortName($product->name);
        $seo = $this->seoService->getBaseSeo($request);
        $seo['title'] = $product->seo_title ?: $short . ' Production Capacity by Plant & Country ' . ($s['first_year'] ?? '') . '–' . ($s['last_year'] ?? '') . ' | Epignosis Capacity Atlas';
        $seo['description'] = $product->seo_description ?: ($product->summary ?: 'Where ' . $short . ' is made: ' . ($s['plants'] ?? '') . ' plants in ' . ($s['countries'] ?? '') . ' countries, capacity, production and new capacity to ' . ($s['last_year'] ?? '') . '.');
        $seo['canonical'] = $url;
        $seo['raw_head'] = trim(($seo['raw_head'] ?? '') . "\n    " . $this->atlas->schema($product, $url));

        $payload = $this->atlas->payload($product);
        $payload['endpoints'] = ['request' => route('capacity-atlas.request')];
        $payload['subjects'] = CapacityLead::$subjects;
        $payload['recaptcha_site_key'] = config('services.recaptcha.site_key');

        $others = collect($this->atlas->list())->where('slug', '!=', $product->slug)
            ->sortBy(fn ($p) => $p['vertical'] === $product->vertical ? 0 : 1)->take(6)->values()->all();

        return view('pages.capacity-atlas.show', compact('seo', 'product', 'payload', 'others'));
    }

    /** "Request full data" form: saved as a lead and emailed to sales. */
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
            'subject'     => ['required', Rule::in(CapacityLead::$subjects)],
            'requirement' => 'required|string|max:3000',
            'consent'     => 'accepted',
            'product_id'  => 'nullable|integer|exists:capacity_products,id',
        ], [
            'phone.regex' => 'Please enter a valid phone number.',
            'consent.accepted' => 'Please agree to be contacted about this request.',
        ]);

        $lead = CapacityLead::create([
            'capacity_product_id' => $data['product_id'] ?? null,
            'full_name' => $data['full_name'],
            'work_email' => $data['work_email'],
            'company' => $data['company'],
            'phone' => $data['phone'],
            'country' => $data['country'],
            'subject' => $data['subject'],
            'requirement' => $data['requirement'],
            'consent_at' => now(),
            'status' => 'new',
        ]);

        $this->notifySales($lead);

        return response()->json([
            'ok' => true,
            'message' => 'Thank you, ' . $data['full_name'] . '. An analyst will contact you at ' . $data['work_email'] . ' within one business day with the full plant-level data and pricing.',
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
                $res = \Illuminate\Support\Facades\Http::asForm()->timeout(8)
                    ->post('https://www.google.com/recaptcha/api/siteverify', [
                        'secret' => $secret, 'response' => $token, 'remoteip' => $request->ip(),
                    ])->json();
                $ok = !empty($res['success']);
            } catch (\Throwable $e) {
                Log::warning('Capacity Atlas reCAPTCHA check failed: ' . $e->getMessage());
            }
        }
        return $ok ? null : response()->json([
            'message' => 'Please confirm you are not a robot.',
            'errors' => ['g-recaptcha-response' => ['Please tick "I\'m not a robot" and try again.']],
        ], 422);
    }

    protected function notifySales(CapacityLead $lead): void
    {
        try {
            $product = $lead->capacity_product_id ? CapacityProduct::find($lead->capacity_product_id) : null;
            $data = [
                'siteName' => 'Epignosisinsights',
                'siteUrl' => url('/'),
                'inquiryType' => 'Capacity Atlas Data Request' . ($product ? ' - ' . $product->name : ''),
                'name' => $lead->full_name,
                'email' => $lead->work_email,
                'phone' => $lead->phone,
                'companyName' => $lead->company,
                'country' => $lead->country,
                'usage' => 'Business',
                'jobTitle' => '',
                'messageText' => $lead->subject . '. Requirement: ' . $lead->requirement
                    . ($product ? ' (Was viewing ' . url('/capacity-atlas/' . $product->slug) . ')' : '')
                    . (preg_match('/@(gmail|yahoo|hotmail|outlook|live|icloud|rediffmail|aol)\./i', $lead->work_email) ? ' (Note: personal email address.)' : ''),
                'reportName' => $product ? $product->name : 'Epignosis Capacity Atlas',
            ];
            \App\Jobs\SendInquiryEmailJob::dispatch($data, 'New Inquiry Received: ' . $data['inquiryType']);
        } catch (\Throwable $e) {
            Log::error('Capacity Atlas email failed: ' . $e->getMessage());
        }
    }
}
