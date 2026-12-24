<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\FrontendController;
use App\Models\ArenaLead;
use App\Models\ArenaMarket;
use App\Services\ArenaPublicService;
use App\Services\ArenaScoreService;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Public Epignosis Arena pages and the "Request full data" form. */
class ArenaController extends FrontendController
{
    public function __construct(protected SeoService $seoService, protected ArenaPublicService $arena)
    {
    }

    /** /arena : every active market, with search, category filter and the cross-market map */
    public function index(Request $request)
    {
        $everything = collect($this->arena->list());
        $q = trim((string) $request->input('q', ''));
        $cat = trim((string) $request->input('category', ''));
        $all = $everything
            ->when($cat !== '', fn ($c) => $c->where('category', $cat))
            ->when($q !== '', fn ($c) => $c->filter(fn ($m) => static::matches($m, $q)))
            ->values();

        $perPage = 12;
        $lastPage = max(1, (int) ceil($all->count() / $perPage));
        $page = max(1, (int) $request->input('page', 1));
        $query = array_filter(['q' => $q ?: null, 'category' => $cat ?: null]);
        if ($page > $lastPage) {
            return redirect()->to(url('/arena') . '?' . http_build_query($query + array_filter(['page' => $lastPage > 1 ? $lastPage : null])));
        }
        $markets = new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page,
            ['path' => url('/arena'), 'query' => $query]);

        $scores = $everything->pluck('stats.score')->filter(fn ($v) => $v !== null);
        $hero = [
            'markets' => $everything->count(),
            'companies' => $everything->sum(fn ($m) => $m['stats']['companies'] ?? 0),
            'first' => $everything->pluck('stats.first_year')->filter()->min(),
            'last' => $everything->pluck('stats.last_year')->filter()->max(),
            'avg' => $scores->count() ? round($scores->avg()) : null,
        ];
        $categories = $everything->pluck('category')->filter()->unique()->sort()->values()->all();

        $seo = $this->seoService->getBaseSeo($request);
        $seo['title'] = 'Epignosis Arena: Market Share Shifts and Competitive Intensity by Market | Epignosis Insights' . ($page > 1 && $q === '' && $cat === '' ? ' - Page ' . $page : '');
        $seo['description'] = 'Who is gaining and losing market share, where that share went, and how hard each market is to compete in, scored 0 to 100 and tracked year by year.';
        $seo['canonical'] = $q === '' && $cat === '' && $page > 1 ? url('/arena') . '?page=' . $page : url('/arena');

        $map = $everything->map(fn ($m) => [
            'slug' => $m['slug'], 'name' => $m['short'], 'score' => $m['stats']['score'] ?? null, 'hhi' => $m['stats']['hhi'] ?? null,
            'turnover' => $m['stats']['turnover'] ?? null, 'size' => $m['stats']['size'] ?? null, 'year' => $m['stats']['last_year'] ?? null,
        ])->filter(fn ($p) => $p['score'] !== null && $p['hhi'] !== null && $p['turnover'] !== null)->values()->all();

        return view('pages.arena.index', compact('seo', 'markets', 'q', 'cat', 'hero', 'categories', 'map', 'everything'));
    }

    protected static function matches(array $m, string $q): bool
    {
        $hay = mb_strtolower(implode(' ', [$m['name'], $m['category'], $m['geography'], $m['summary']]));
        foreach (preg_split('/\s+/', mb_strtolower($q)) as $w) {
            if ($w !== '' && !str_contains($hay, $w)) {
                return false;
            }
        }
        return true;
    }

    /** /arena/{slug} : one market */
    public function show(Request $request, string $slug)
    {
        $market = $this->arena->find($slug);
        abort_unless($market, 404);

        $url = url('/arena/' . $market->slug);
        $s = $market->stats ?? [];
        $short = ArenaPublicService::shortName($market->name);
        $seo = $this->seoService->getBaseSeo($request);
        $seo['title'] = $market->seo_title ?: $short . ' Market Share and Competitive Landscape ' . ($s['first_year'] ?? '') . '–' . ($s['last_year'] ?? '') . ' | Epignosis Arena';
        $seo['description'] = $market->seo_description ?: ($market->summary ?: 'Who leads the ' . $short . ' market, who is gaining and losing share, and a competitive intensity score of ' . round((float) ($s['score'] ?? 0)) . ' out of 100.');
        $seo['canonical'] = $url;
        $seo['raw_head'] = trim(($seo['raw_head'] ?? '') . "\n    " . $this->arena->schema($market, $url));

        $payload = $this->arena->payload($market);
        $payload['endpoints'] = ['request' => route('arena.request'), 'base' => url('/arena')];
        $payload['subjects'] = ArenaLead::$subjects;
        $payload['recaptcha_site_key'] = config('services.recaptcha.site_key');
        $all = collect($this->arena->list());
        $payload['map'] = $all->map(fn ($m) => [
            'slug' => $m['slug'], 'name' => $m['short'], 'score' => $m['stats']['score'] ?? null, 'hhi' => $m['stats']['hhi'] ?? null,
            'turnover' => $m['stats']['turnover'] ?? null, 'size' => $m['stats']['size'] ?? null,
        ])->filter(fn ($p) => $p['score'] !== null && $p['hhi'] !== null && $p['turnover'] !== null)->values()->all();

        $others = $all->where('slug', '!=', $market->slug)
            ->sortBy(fn ($m) => $m['category'] === $market->category ? 0 : 1)->take(6)->values()->all();

        return view('pages.arena.show', [
            'seo' => $seo,
            'market' => $market,
            'payload' => $payload,
            'band' => ArenaScoreService::band($s['score'] ?? null),
            'others' => $others,
        ]);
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
            'subject'     => ['required', Rule::in(ArenaLead::$subjects)],
            'requirement' => 'required|string|max:3000',
            'consent'     => 'accepted',
            'market_id'   => 'nullable|integer|exists:arena_markets,id',
        ], [
            'phone.regex' => 'Please enter a valid phone number.',
            'consent.accepted' => 'Please agree to be contacted about this request.',
        ]);

        $lead = ArenaLead::create([
            'arena_market_id' => $data['market_id'] ?? null,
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
            'message' => 'Thank you, ' . $data['full_name'] . '. An analyst will contact you at ' . $data['work_email'] . ' within one business day with the full company-level data and pricing.',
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
                Log::warning('Arena reCAPTCHA check failed: ' . $e->getMessage());
            }
        }
        return $ok ? null : response()->json([
            'message' => 'Please confirm you are not a robot.',
            'errors' => ['g-recaptcha-response' => ['Please tick "I\'m not a robot" and try again.']],
        ], 422);
    }

    protected function notifySales(ArenaLead $lead): void
    {
        try {
            $market = $lead->arena_market_id ? ArenaMarket::find($lead->arena_market_id) : null;
            $data = [
                'siteName' => 'Epignosisinsights',
                'siteUrl' => url('/'),
                'inquiryType' => 'Arena Data Request' . ($market ? ' - ' . $market->name : ''),
                'name' => $lead->full_name,
                'email' => $lead->work_email,
                'phone' => $lead->phone,
                'companyName' => $lead->company,
                'country' => $lead->country,
                'usage' => 'Business',
                'jobTitle' => '',
                'messageText' => $lead->subject . '. Requirement: ' . $lead->requirement
                    . ($market ? ' (Was viewing ' . url('/arena/' . $market->slug) . ')' : '')
                    . (preg_match('/@(gmail|yahoo|hotmail|outlook|live|icloud|rediffmail|aol)\./i', $lead->work_email) ? ' (Note: personal email address.)' : ''),
                'reportName' => $market ? $market->name : 'Epignosis Arena',
            ];
            \App\Jobs\SendInquiryEmailJob::dispatch($data, 'New Inquiry Received: ' . $data['inquiryType']);
        } catch (\Throwable $e) {
            Log::error('Arena email failed: ' . $e->getMessage());
        }
    }
}
