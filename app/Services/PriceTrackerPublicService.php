<?php

namespace App\Services;

use App\Models\PriceTracker;
use App\Models\ReportDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Prepares price tracker data for the website.
 *
 * Lock rule: every month up to and including the current month is free.
 * The latest month and later months (forecasts) are always locked on the website;
 * visitors request them with a form and sales sends them by email.
 * Locked prices are never sent to the browser for a locked visitor: only the
 * month names, so the page can draw the locked area.
 */
class PriceTrackerPublicService
{
    public const ACCESS_COOKIE = 'pt_access';
    public const LEAD_COOKIE = 'pt_lead';
    public const ACCESS_DAYS = 30;

    /**
     * The latest price and forecasts are never shown on the website: visitors request
     * them with the form and the sales team sends them by email. Always false.
     */
    public function hasAccess(Request $request): bool
    {
        return false;
    }

    /** Name / email / company the visitor gave, to pre-fill the alert form. */
    public function lead(Request $request): array
    {
        $raw = $request->cookie(self::LEAD_COOKIE);
        $data = $raw ? json_decode($raw, true) : null;
        return is_array($data) ? array_intersect_key($data, array_flip(['name', 'email', 'company'])) : [];
    }

    /** Every active tracker with data, ungated (cached until the next admin change). */
    public function all(): array
    {
        $version = Cache::get('userview_cache_version', 1);

        return Cache::remember('price_tracker_public_v' . $version, 60 * 60 * 24, function () {
            return $this->withRelations(PriceTracker::active())->orderBy('name')->get()
                ->map(fn (PriceTracker $t) => $this->buildTracker($t))
                ->filter()->values()->all();
        });
    }

    /** Relations needed to build a tracker for the website. */
    protected function withRelations($query)
    {
        return $query->with([
            'report:id,name',
            'report.reportDetail:id,report_list_id,slug_url,status',
            'regionSeries' => fn ($q) => $q->where('is_active', true),
            'regionSeries.monthlyPrices',
            'regionSeries.weeklyPrices',
        ]);
    }

    /** Active trackers that have at least one active region with monthly prices. */
    protected function withData($query)
    {
        return $query->whereHas('regionSeries', fn ($s) => $s->where('is_active', true)->whereHas('monthlyPrices'));
    }

    /** One tracker in website form (ungated), or null when it has no price data. */
    protected function buildTracker(PriceTracker $t): ?array
    {
        $regionOrder = array_keys(PriceTracker::$regions);

        $series = $t->regionSeries
            ->sortBy(fn ($s) => array_search($s->region, $regionOrder, true))
            ->map(fn ($s) => [
                'key' => $s->region,
                'name' => $s->region_label,
                // The country whose prices are in the uploaded file (other countries open the sample form)
                'country' => $s->country ?: null,
                'points' => $s->monthlyPrices->map(fn ($p) => [
                    $p->month->format('Y-m'),
                    round((float) $p->price_usd, 6),
                    $p->growth_rate_percentage === null ? null : round((float) $p->growth_rate_percentage, 2),
                ])->values()->all(),
                'weekly' => $s->weeklyPrices->map(fn ($p) => [
                    $p->week_start->format('Y-m-d'),
                    round((float) $p->price_usd, 6),
                    $p->growth_rate_percentage === null ? null : round((float) $p->growth_rate_percentage, 2),
                ])->values()->all(),
            ])
            ->filter(fn ($s) => count($s['points']) > 0)
            ->values()
            ->all();

        if (!$series) {
            return null;
        }
        $detail = optional($t->report)->reportDetail;

        return [
            'id' => $t->id,
            // "Price Tracker" is added by the page itself, so drop it from the name if the admin typed it
            'name' => trim(preg_replace('/\s*price\s+tracker\s*$/i', '', $t->name)) ?: $t->name,
            'slug' => $t->slug,
            'category' => $t->category,
            'unit' => $t->unit,
            'currency' => $t->currency ?: 'USD',
            'dp' => (int) ($t->decimal_places ?? 2),
            'drivers' => $t->drivers ?? [],
            'report_id' => $t->report_id,
            'report_name' => optional($t->report)->name,
            'report_url' => $detail && $detail->slug_url ? url('/reports/' . $detail->slug_url) : null,
            'series' => $series,
        ];
    }

    // ------------------------------------------------------------------
    // Loading in small pieces: the page gets one commodity in full plus a
    // short list; everything else is fetched only when the visitor asks.
    // ------------------------------------------------------------------

    public const LIST_PER_PAGE = 20;

    /** One tracker by its address, ungated (cached per tracker until the next admin change). */
    public function one(string $slug): ?array
    {
        $version = Cache::get('userview_cache_version', 1);

        return Cache::remember('price_tracker_one_v' . $version . ':' . $slug, 60 * 60 * 24, function () use ($slug) {
            $t = $this->withRelations(PriceTracker::active())->where('slug', $slug)->first();
            return $t ? $this->buildTracker($t) : null;
        }) ?: null;
    }

    /** One tracker as this visitor may see it. */
    public function oneForVisitor(string $slug, bool $unlocked): ?array
    {
        $t = $this->one($slug);
        return $t ? $this->gate($t, $unlocked) : null;
    }

    /**
     * One page of the commodity list, filtered on the server.
     * Each item carries only what the list and ticker show: name, unit and
     * the last 13 free monthly prices of its first region (for the small chart).
     */
    public function listPage(?string $q, ?string $category, int $page, bool $unlocked): array
    {
        $query = $this->withData(PriceTracker::active());
        if ($category = trim((string) $category)) {
            $query->where('category', $category);
        }
        if ($q = trim((string) $q)) {
            foreach (preg_split('/\s+/', $q) as $word) {
                $query->where(fn ($w) => $w->where('name', 'like', '%' . $word . '%')->orWhere('category', 'like', '%' . $word . '%'));
            }
        }
        $total = (clone $query)->count();
        $pages = max(1, (int) ceil($total / self::LIST_PER_PAGE));
        $page = min(max(1, $page), $pages);
        $slugs = $query->orderBy('name')->skip(($page - 1) * self::LIST_PER_PAGE)->take(self::LIST_PER_PAGE)->pluck('slug');

        $items = [];
        foreach ($slugs as $slug) {
            if ($t = $this->oneForVisitor($slug, $unlocked)) {
                $items[] = $this->light($t);
            }
        }
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => self::LIST_PER_PAGE];
    }

    /** A gated tracker cut down to what the list and ticker need. */
    public function light(array $t): array
    {
        $s = $t['series'][0];
        return [
            'id' => $t['id'], 'name' => $t['name'], 'slug' => $t['slug'], 'category' => $t['category'],
            'unit' => $t['unit'], 'currency' => $t['currency'], 'dp' => $t['dp'],
            'latest_month' => $t['latest_month'] ?? null,
            'light' => true, // the page fetches the full data before showing this commodity
            'series' => [[
                'key' => $s['key'], 'name' => $s['name'], 'country' => $s['country'],
                'points' => array_slice($s['points'], -13),
                'locked_months' => [], 'weekly' => null,
            ]],
        ];
    }

    /** Categories with how many commodities each has (for the filter buttons). */
    public function categories(): array
    {
        $version = Cache::get('userview_cache_version', 1);

        return Cache::remember('price_tracker_cats_v' . $version, 60 * 60 * 24, fn () => $this->withData(PriceTracker::active())
            ->whereNotNull('category')->where('category', '!=', '')
            ->selectRaw('category, count(*) as n')->groupBy('category')->orderBy('category')
            ->pluck('n', 'category')->all());
    }

    /** Figures for the page header, worked out in the database instead of from every tracker. */
    public function heroStats(bool $unlocked): array
    {
        $version = Cache::get('userview_cache_version', 1);

        return Cache::remember('price_tracker_hero_v' . $version . ($unlocked ? ':u' : ':l') . ':' . now()->format('Y-m'), 60 * 60 * 6, function () use ($unlocked) {
            $trackerIds = $this->withData(PriceTracker::active())->pluck('id');
            $seriesIds = \App\Models\PriceTrackerRegionSeries::whereIn('price_tracker_id', $trackerIds)
                ->where('is_active', true)->whereHas('monthlyPrices')->pluck('id');
            $latest = \App\Models\PriceTrackerMonthlyPrice::whereIn('price_tracker_region_series_id', $seriesIds)
                ->whereDate('month', '<=', now()->startOfMonth()->toDateString())->max('month');
            $latest = $latest ? \Carbon\Carbon::parse($latest) : null;
            if ($latest && !$unlocked) {
                $latest = $latest->copy()->subMonth(); // the latest actual month is locked on the website
            }
            return [
                'commodities' => $trackerIds->count(),
                'series' => $seriesIds->count(),
                'latest' => $latest ? $latest->format('Y-m') : null,
            ];
        });
    }

    /**
     * Data as this visitor may see it.
     *
     * Locked until the visitor fills the form (same as the Price Tracker Hub design):
     *  - the latest month with an actual price (up to the current month)
     *  - every later month (forecasts)
     *  - the analyst outlook
     * At least two free months are always kept, so a short series still shows a chart.
     */
    public function forVisitor(bool $unlocked): array
    {
        $current = now()->format('Y-m');

        return array_map(fn (array $t) => $this->gate($t, $unlocked), $this->all());
    }

    /** One tracker as a visitor may see it (see forVisitor for the rule). */
    public function gate(array $t, bool $unlocked): array
    {
        $current = now()->format('Y-m');

        $latestFree = null;
        $t['series'] = array_map(function (array $s) use ($unlocked, $current, &$latestFree) {
            $actual = array_values(array_filter($s['points'], fn ($p) => $p[0] <= $current));
            $future = array_values(array_filter($s['points'], fn ($p) => $p[0] > $current));

            $latest = count($actual) > 2 ? end($actual) : null;          // latest actual month, locked
            $free = $latest ? array_slice($actual, 0, -1) : $actual;
            $locked = array_merge($latest ? [$latest] : [], $future);

            $s['latest_actual'] = $latest ? $latest[0] : null;
            $s['locked_months'] = array_map(fn ($p) => $p[0], $locked);
            $s['outlook'] = $unlocked ? $this->outlook($s['name'], $actual, $future) : null;
            $s['points'] = $unlocked ? array_merge($actual, $future) : $free;

            // Weekly prices: same rule, by week (latest week up to the current week + later weeks locked)
            $s['weekly'] = $this->gateWeekly($s['weekly'] ?? [], $unlocked);

            if ($free) {
                $latestFree = max($latestFree ?? '', end($free)[0]);
            }
            return $s;
        }, $t['series']);

        $t['latest_month'] = $latestFree;
        $t['has_locked'] = (bool) array_filter($t['series'], fn ($s) => count($s['locked_months']) > 0);
        return $t;
    }

    public function currentWeek(): string
    {
        return now()->startOfWeek(\Carbon\Carbon::MONDAY)->format('Y-m-d');
    }

    protected function gateWeekly(array $points, bool $unlocked): ?array
    {
        if (!$points) {
            return null;
        }
        $cw = $this->currentWeek();
        $actual = array_values(array_filter($points, fn ($p) => $p[0] <= $cw));
        $future = array_values(array_filter($points, fn ($p) => $p[0] > $cw));
        $latest = count($actual) > 2 ? end($actual) : null;
        $free = $latest ? array_slice($actual, 0, -1) : $actual;
        $locked = array_merge($latest ? [$latest] : [], $future);

        return [
            'latest_actual' => $latest ? $latest[0] : null,
            'locked_weeks' => array_map(fn ($p) => $p[0], $locked),
            'points' => $unlocked ? array_merge($actual, $future) : $free,
        ];
    }

    /**
     * Analyst outlook, worked out from the uploaded data:
     * with forecast months it compares the last forecast with the latest actual price,
     * otherwise it describes the last three months.
     */
    protected function outlook(string $region, array $actual, array $future): ?array
    {
        if (!$actual) {
            return null;
        }
        $last = end($actual);
        $month = fn ($m) => \Carbon\Carbon::createFromFormat('Y-m-d', $m . '-01')->format('M Y');

        if ($future) {
            $to = end($future);
            $pct = ($to[1] / $last[1] - 1) * 100;
            $verb = $pct > 1.5 ? 'rise' : ($pct < -1.5 ? 'ease' : 'hold broadly steady');
            $text = "We expect {$region} prices to {$verb} by about " . number_format(abs($pct), 1) . '% from '
                . $month($last[0]) . ' to ' . $month($to[0]) . ', reaching around $' . rtrim(rtrim(number_format($to[1], 4, '.', ','), '0'), '.') . '.';
            $toMonth = $to[0];
        } else {
            $ref = $actual[max(0, count($actual) - 4)];
            $pct = ($last[1] / $ref[1] - 1) * 100;
            $verb = $pct > 1.5 ? 'risen' : ($pct < -1.5 ? 'eased' : 'held broadly steady');
            $text = "{$region} prices have {$verb} by about " . number_format(abs($pct), 1) . '% over the three months to ' . $month($last[0]) . '.';
            $toMonth = $last[0];
        }

        return [
            'label' => $pct > 1.5 ? 'Firming' : ($pct < -1.5 ? 'Softening' : 'Stable'),
            'pct' => round($pct, 2),
            'to' => $toMonth,
            'basis' => $future ? 'forecast' : 'trend',
            'text' => $text,
        ];
    }

    public function forReport(int $reportListId, bool $unlocked): ?array
    {
        // Only the tracker linked to this report is loaded, not every tracker
        $slug = $this->withData(PriceTracker::active())->where('report_id', $reportListId)->value('slug');
        return $slug ? $this->oneForVisitor($slug, $unlocked) : null;
    }

    /** JSON for the page script. */
    public function payload(array $trackers, ?string $selected, bool $unlocked, Request $request, string $mode): array
    {
        return [
            'mode' => $mode,                      // hub | embed
            'trackers' => $trackers,
            'selected' => $selected,
            'unlocked' => $unlocked,
            'current_month' => now()->format('Y-m'),
            'current_week' => $this->currentWeek(),
            'base_url' => url('/price-tracker'),
            'endpoints' => [
                'unlock' => route('price-tracker.unlock'),
                'alert' => route('price-tracker.alert'),
                'sample' => route('price-tracker.request'),
            ],
            'regions' => self::regionsWithCountries(),
            'recaptcha_site_key' => config('services.recaptcha.site_key'),
            'lead' => $this->lead($request),
        ];
    }

    /** The five regions always shown on the page, with the countries in each dropdown group. */
    public static function regionsWithCountries(): array
    {
        $out = [];
        foreach (PriceTracker::$regionCountries as $key => $countries) {
            $out[] = ['key' => $key, 'name' => PriceTracker::regionLabel($key), 'countries' => $countries];
        }
        return $out;
    }

    /** Labels of the older fixed alert options (leads created before alert conditions). */
    public static function alertTriggers(): array
    {
        return [
            'monthly' => 'Every monthly update is published',
            'move_5' => 'Price moves more than ±5% month on month',
            'move_10' => 'Price moves more than ±10% month on month',
        ];
    }

    /** schema.org Dataset markup for search engines. */
    public function datasetSchema(array $t, string $url): string
    {
        $months = collect($t['series'])->flatMap(fn ($s) => array_column($s['points'], 0))->sort()->values();
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Dataset',
            'name' => $t['name'] . ' Price Tracker',
            'description' => 'Monthly ' . $t['name'] . ' prices in ' . $t['currency'] . ' per ' . $t['unit']
                . ' by region' . ($t['drivers'] ? ', with key price drivers: ' . implode('; ', array_slice($t['drivers'], 0, 3)) : '') . '.',
            'url' => $url,
            'creator' => ['@type' => 'Organization', 'name' => 'Epignosis Insights', 'url' => url('/')],
            'variableMeasured' => $t['name'] . ' price (' . $t['currency'] . '/' . $t['unit'] . ')',
            'spatialCoverage' => implode(', ', array_column($t['series'], 'name')),
            'isAccessibleForFree' => false,
        ];
        if ($months->count()) {
            $schema['temporalCoverage'] = $months->first() . '/' . $months->last();
        }
        return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
    }
}
