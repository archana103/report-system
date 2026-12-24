<?php

namespace App\Services;

use App\Models\ArenaMarket;
use Illuminate\Support\Facades\Cache;

/**
 * Data for the public Epignosis Arena pages.
 *
 * Free view (ArenaMarket::OPEN_PERCENT, 20%): the latest intensity score and its band, the names of up to 20% of the named
 * companies (the market leader is always one of them), and 1 figure in every 5 of each table, chart
 * and list (item 1, 6, 11...). The other 4 in 5 never leave the server: they arrive as null and the
 * page shows them as XX.X or a hatched, locked placeholder with the request form.
 */
class ArenaPublicService
{
    protected function key(string $k): string
    {
        return 'arena-public-v2:' . Cache::get('userview_cache_version', 1) . ':' . $k;
    }

    /** Every active market with data, for the hub page (safe fields only). */
    public function list(): array
    {
        return array_map(fn ($m) => array_diff_key($m, ['_full' => 1]), $this->all());
    }

    /** Active markets with their full stats, cached. Only used inside this class. */
    protected function all(): array
    {
        return Cache::remember($this->key('list'), 600, function () {
            return ArenaMarket::active()
                ->with('report.reportDetail:id,report_list_id,slug_url,status')
                ->orderBy('sort_order')->orderBy('name')->get()
                ->filter(fn ($m) => !empty($m->stats['years']))
                ->map(fn ($m) => $this->light($m))
                ->values()->all();
        });
    }

    protected function light(ArenaMarket $m): array
    {
        $s = $m->stats ?? [];
        // Markets saved before turnover was kept in stats get it filled in once (needed for the map)
        if (!array_key_exists('turnover', $s)) {
            app(ArenaImportService::class)->refreshStats($m);
            $s = $m->stats ?? [];
        }
        $score = isset($s['score']) ? (float) $s['score'] : null;
        return [
            'id' => $m->id,
            'slug' => $m->slug,
            'name' => $m->name,
            'short' => static::shortName($m->name),
            'category' => (string) $m->category,
            'geography' => (string) $m->geography,
            'summary' => (string) $m->summary,
            'unit' => $m->unit ?: 'USD m',
            'score' => $score === null ? null : round($score),
            'band' => ArenaScoreService::band($score),
            'companies' => (int) ($s['companies'] ?? 0),
            'first_year' => $s['first_year'] ?? null,
            'last_year' => $s['last_year'] ?? null,
            'report_url' => static::reportUrl($m),
            '_full' => ['hhi' => $s['hhi'] ?? null, 'turnover' => $s['turnover'] ?? null, 'size' => $s['size'] ?? null],
        ];
    }

    /**
     * Points for the cross-market chart: position and bubble size as fractions of the chart (0 to 1),
     * so the page can place the bubbles without receiving HHI, turnover or market size.
     */
    public function mapPoints(): array
    {
        $pts = array_values(array_filter($this->all(), fn ($m) => $m['score'] !== null && $m['_full']['hhi'] !== null && $m['_full']['turnover'] !== null));
        if (!$pts) {
            return [];
        }
        $xm = max(2600, ...array_map(fn ($m) => (float) $m['_full']['hhi'], $pts)) * 1.08;
        $ym = max(6, ...array_map(fn ($m) => (float) $m['_full']['turnover'], $pts)) * 1.15;
        $sm = max(1, ...array_map(fn ($m) => (float) ($m['_full']['size'] ?? 0), $pts));
        return array_map(fn ($m) => [
            'slug' => $m['slug'], 'name' => $m['short'], 'score' => $m['score'],
            'x' => round($m['_full']['hhi'] / $xm, 2),
            'y' => round($m['_full']['turnover'] / $ym, 2),
            'r' => round(sqrt(((float) ($m['_full']['size'] ?? 0)) / $sm), 1),
            'xc' => round(1500 / $xm, 2), // where "concentrated" starts (HHI 1,500)
        ], $pts);
    }

    public static function shortName(string $name): string
    {
        return trim(preg_replace('/\s+Market$/i', '', $name)) ?: $name;
    }

    public static function reportUrl(ArenaMarket $m): ?string
    {
        $d = $m->report?->reportDetail ?? null;
        return $d && $d->slug_url ? url('/reports/' . $d->slug_url) : null;
    }

    public function find(string $slug): ?ArenaMarket
    {
        $m = ArenaMarket::active()->with('report.reportDetail:id,report_list_id,slug_url,status')->where('slug', $slug)->first();
        return $m && !empty($m->stats['years']) ? $m : null;
    }

    /** The free (masked) data for one market page. */
    public function payload(ArenaMarket $m): array
    {
        return Cache::remember($this->key('payload:' . $m->id . ':' . $m->updated_at?->timestamp), 600, fn () => $this->build($m));
    }

    /** Which named companies are named on the page: rank 1, then every Nth, at most the percentage (at least 1). */
    public static function openSet(array $namedByRank, int $percent): array
    {
        $n = count($namedByRank);
        if ($n === 0) {
            return [];
        }
        $percent = max(1, min(100, $percent));
        $step = max(1, (int) round(100 / $percent));
        $want = max(1, (int) floor($n * $percent / 100));
        $open = [];
        foreach ($namedByRank as $i => $key) {
            if ($i % $step === 0 && count($open) < $want) {
                $open[$key] = true;
            }
        }
        return $open;
    }

    protected function build(ArenaMarket $m): array
    {
        $data = ArenaImportService::loadData($m);
        $years = $data['years'];
        $last = end($years);
        $s = $m->stats ?? [];
        $score = isset($s['score']) ? (float) $s['score'] : null;

        $named = array_values(array_filter($data['companies'], fn ($c) => $c['group'] !== 'Others'));
        usort($named, fn ($a, $b) => ($b['shares'][$last] ?? 0) <=> ($a['shares'][$last] ?? 0) ?: strcmp($a['company'], $b['company']));
        $open = static::openSet(array_map(fn ($c) => mb_strtolower($c['company']), $named), ArenaMarket::OPEN_PERCENT);

        // Names only, in rank order; no shares, headquarters or groups
        $companies = [];
        foreach ($named as $i => $c) {
            $companies[] = isset($open[mb_strtolower($c['company'])])
                ? ['rank' => $i + 1, 'company' => $c['company'], 'locked' => false]
                : ['rank' => $i + 1, 'company' => null, 'locked' => true];
        }

        $weights = $m->weightsOrDefault();
        $scales = $m->scalesOrDefault();
        $an = ArenaScoreService::analyse($years, $data['companies'], $data['events'], $data['signals'], $data['sizes'], $weights, $scales);
        $A = $an[$last];
        $first = reset($years);
        // 20% rule: in every list of figures, item 1, 6, 11... is open (every Nth, N = 100 / OPEN_PERCENT); the rest stay null (masked)
        $step = max(1, (int) round(100 / ArenaMarket::OPEN_PERCENT));
        $pick = fn (array $values) => array_map(fn ($v, $i) => $i % $step === 0 ? $v : null, array_values($values), array_keys(array_values($values)));
        $r1 = fn ($v) => $v === null ? null : round((float) $v, 1);

        // KPIs (6): every Nth open
        $kpis = $pick([
            ['label' => 'Top 3 share, ' . $last, 'value' => $r1($A['cr3']), 'unit' => '%'],
            ['label' => 'HHI, ' . $last, 'value' => $A['hhi'], 'unit' => ''],
            ['label' => 'Share changing hands, ' . $last, 'value' => $r1($A['turnover']), 'unit' => ' pts'],
            ['label' => 'Market size ' . $last . ', ' . ($m->unit ?: 'USD m'), 'value' => $A['size'], 'unit' => ''],
            ['label' => 'Price change, ' . $last, 'value' => $r1($A['price']), 'unit' => '%'],
            ['label' => 'Import share, ' . $last, 'value' => $r1($A['imports']), 'unit' => '%'],
        ]);
        $kpis = array_map(fn ($k, $i) => $k ?? ['label' => [
            'Top 3 share, ' . $last, 'HHI, ' . $last, 'Share changing hands, ' . $last, 'Market size ' . $last . ', ' . ($m->unit ?: 'USD m'), 'Price change, ' . $last, 'Import share, ' . $last,
        ][$i], 'value' => null, 'unit' => ''], $kpis, array_keys($kpis));

        // Share table: rows = companies by rank, then Others, then market size; cells read row by row, every 10th open
        $rows = [];
        foreach ($named as $c) {
            $rows[] = array_map(fn ($y) => $r1($c['shares'][$y] ?? 0), $years);
        }
        $others = array_values(array_filter($data['companies'], fn ($c) => $c['group'] === 'Others'));
        if ($others) {
            $rows[] = array_map(fn ($y) => $r1($others[0]['shares'][$y] ?? 0), $years);
        }
        $rows[] = array_map(fn ($y) => isset($data['sizes'][$y]) ? round((float) $data['sizes'][$y]) : null, $years);
        $flat = $pick(array_merge(...$rows));
        $table = array_chunk($flat, count($years));

        // Who gained and who lost: one company in N (rank 1, 1+N, ...) with its start and end share
        $moves = array_map(fn ($c, $i) => $i % $step === 0 ? ['a' => $r1($c['shares'][$first] ?? 0), 'b' => $r1($c['shares'][$last] ?? 0)] : null, $named, array_keys($named));

        // Where the share went: one group in N (Top 3 is always one)
        $sorted = $named;
        usort($sorted, fn ($a, $b) => ($b['shares'][$first] ?? 0) <=> ($a['shares'][$first] ?? 0));
        $top3 = array_slice($sorted, 0, 3);
        $groups = [['start' => $r1(array_sum(array_map(fn ($c) => $c['shares'][$first] ?? 0, $top3))), 'end' => $r1(array_sum(array_map(fn ($c) => $c['shares'][$last] ?? 0, $top3)))], null, null, null, null];

        // Signals (5) and score history: every Nth open
        $signals = $pick(array_map(fn ($k) => $A['components'][$k] ?? null, ['dominance', 'volatility', 'churn', 'price', 'imports']));
        $history = $pick(array_values(array_map(fn ($a) => $a['score'], array_filter($an, fn ($a) => $a['score'] !== null))));
        $history[count($history) - 1] = $score === null ? null : round($score); // the latest score is always open

        // Entries and exits: every Nth open; the company is named only if its name is open
        $evs = $data['events'];
        usort($evs, fn ($a, $b) => $a['year'] <=> $b['year']);
        $events = array_map(function ($e, $i) use ($open, $step) {
            if ($i % $step !== 0) {
                return null;
            }
            $named = isset($open[mb_strtolower((string) $e['company'])]);
            return ['year' => $e['year'], 'event' => $e['event'], 'company' => $named ? $e['company'] : null, 'note' => $named ? $e['note'] : null];
        }, $evs, array_keys($evs));

        return [
            'market' => [
                'id' => $m->id, 'slug' => $m->slug, 'name' => $m->name, 'short' => static::shortName($m->name),
                'category' => (string) $m->category, 'geography' => (string) $m->geography, 'unit' => $m->unit ?: 'USD m',
                'report_url' => static::reportUrl($m),
            ],
            'open_percent' => ArenaMarket::OPEN_PERCENT,
            'years' => $years,
            'score' => $score === null ? null : round($score),
            'band' => ArenaScoreService::band($score),
            'companies' => $companies,
            'named_count' => count($named),
            'has_others' => (bool) $others,
            'kpis' => $kpis,
            'table' => $table,
            'moves' => $moves,
            'groups' => $groups,
            'signals' => $signals,
            'history' => $history,
            'events' => $events,
            // the method (not data): which signals count and how much
            'weights' => $weights,
            'scales' => $scales,
        ];
    }

    /** schema.org Dataset for search engines (description only). */
    public function schema(ArenaMarket $m, string $url): string
    {
        $s = $m->stats ?? [];
        $json = [
            '@context' => 'https://schema.org',
            '@type' => 'Dataset',
            'name' => $m->name . ': market share and competitive intensity',
            'description' => $m->summary ?: 'Company market shares ' . ($s['first_year'] ?? '') . '–' . ($s['last_year'] ?? '') . ', share shifts and a 0–100 competitive intensity score for the ' . static::shortName($m->name) . ' market.',
            'url' => $url,
            'creator' => ['@type' => 'Organization', 'name' => 'Epignosis Insights', 'url' => url('/')],
            'temporalCoverage' => ($s['first_year'] ?? '') . '/' . ($s['last_year'] ?? ''),
            'isAccessibleForFree' => false,
        ];
        if ($m->geography) {
            $json['spatialCoverage'] = $m->geography;
        }
        return '<script type="application/ld+json">' . json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
    }
}
