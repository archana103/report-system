<?php

namespace App\Services;

use App\Models\ArenaMarket;
use Illuminate\Support\Facades\Cache;

/**
 * Data for the public Epignosis Arena pages.
 *
 * Free view: every market-level figure (intensity score, signals, top-3 share, HHI, market size,
 * share by player group) is open. Company-level detail is open for about open_percent of the named
 * companies: the companies ranked 1st, then every Nth (N = 100 / open_percent) in the latest year.
 * The other companies' names, headquarters and shares never leave the server; they are shown as
 * "Locked company" rows. The page asks for the rest through the request form.
 */
class ArenaPublicService
{
    protected function key(string $k): string
    {
        return 'arena-public-v1:' . Cache::get('userview_cache_version', 1) . ':' . $k;
    }

    /** Every active market with data, for the hub page and the cross-market chart. */
    public function list(): array
    {
        return Cache::remember($this->key('list'), 600, function () {
            return ArenaMarket::active()
                ->with('report.reportDetail:id,report_list_id,slug_url,status')
                ->orderBy('sort_order')->orderBy('name')->get()
                ->filter(fn ($m) => !empty($m->stats['score']) || !empty($m->stats['years']))
                ->map(fn ($m) => $this->light($m))
                ->values()->all();
        });
    }

    protected function light(ArenaMarket $m): array
    {
        $s = $m->stats ?? [];
        // Older markets (saved before turnover was kept in stats) get it filled in once
        if (!array_key_exists('turnover', $s) && !empty($s['years'])) {
            app(ArenaImportService::class)->refreshStats($m);
            $s = $m->stats ?? [];
        }
        return [
            'id' => $m->id,
            'slug' => $m->slug,
            'name' => $m->name,
            'short' => static::shortName($m->name),
            'category' => (string) $m->category,
            'geography' => (string) $m->geography,
            'summary' => (string) $m->summary,
            'unit' => $m->unit ?: 'USD m',
            'stats' => $s,
            'report_url' => static::reportUrl($m),
        ];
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

    /** The masked data for one market page. */
    public function payload(ArenaMarket $m): array
    {
        return Cache::remember($this->key('payload:' . $m->id . ':' . $m->updated_at?->timestamp), 600, fn () => $this->build($m));
    }

    /** Which named companies are open: rank 1, then every Nth, about open_percent of them. */
    public static function openSet(array $namedByRank, int $percent): array
    {
        $n = count($namedByRank);
        if ($n === 0) {
            return [];
        }
        $percent = max(1, min(100, $percent));
        $step = max(1, (int) round(100 / $percent));
        $want = max(1, (int) ceil($n * $percent / 100));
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
        $weights = $m->weightsOrDefault();
        $scales = $m->scalesOrDefault();
        $analysis = ArenaScoreService::analyse($years, $data['companies'], $data['events'], $data['signals'], $data['sizes'], $weights, $scales);

        $named = array_values(array_filter($data['companies'], fn ($c) => $c['group'] !== 'Others'));
        usort($named, fn ($a, $b) => ($b['shares'][$last] ?? 0) <=> ($a['shares'][$last] ?? 0) ?: strcmp($a['company'], $b['company']));
        $keys = array_map(fn ($c) => mb_strtolower($c['company']), $named);
        $open = static::openSet($keys, (int) ($m->open_percent ?: 20));

        // Rank of every named company each year (among all named companies, open or not)
        $ranks = [];
        foreach ($years as $y) {
            $act = array_values(array_filter($named, fn ($c) => ($c['shares'][$y] ?? 0) > 0));
            usort($act, fn ($a, $b) => ($b['shares'][$y] ?? 0) <=> ($a['shares'][$y] ?? 0));
            foreach ($act as $i => $c) {
                $ranks[mb_strtolower($c['company'])][$y] = $i + 1;
            }
        }

        $series = fn (array $byYear) => array_map(fn ($y) => isset($byYear[$y]) ? round((float) $byYear[$y], 2) : null, $years);
        $companies = [];
        $lockedTotal = array_fill_keys($years, 0.0);
        $lockedN = 0;
        foreach ($named as $i => $c) {
            $k = mb_strtolower($c['company']);
            if (isset($open[$k])) {
                $companies[] = [
                    'company' => $c['company'], 'group' => $c['group'], 'hq' => $c['hq'], 'locked' => false,
                    'rank_now' => $i + 1,
                    'shares' => $series($c['shares']),
                    'ranks' => array_map(fn ($y) => $ranks[$k][$y] ?? null, $years),
                ];
            } else {
                $lockedN++;
                foreach ($years as $y) {
                    $lockedTotal[$y] += (float) ($c['shares'][$y] ?? 0);
                }
                $companies[] = ['company' => null, 'group' => null, 'hq' => null, 'locked' => true, 'rank_now' => $i + 1, 'shares' => null, 'ranks' => null];
            }
        }
        $othersRow = null;
        foreach ($data['companies'] as $c) {
            if ($c['group'] === 'Others') {
                $othersRow = ['company' => $c['company'] ?: 'Others', 'group' => 'Others', 'hq' => '', 'locked' => false, 'shares' => $series($c['shares'])];
            }
        }

        // Share held by each player group, for every start year (Top 3 = the three largest in that start year)
        $groupTotals = [];
        foreach ($years as $ai => $ya) {
            $sorted = $named;
            usort($sorted, fn ($a, $b) => ($b['shares'][$ya] ?? 0) <=> ($a['shares'][$ya] ?? 0));
            $top = array_map(fn ($c) => mb_strtolower($c['company']), array_slice($sorted, 0, 3));
            $res = [];
            foreach (static::$groups as $g) {
                $res[$g] = ['shares' => array_fill(0, count($years), 0.0), 'members' => 0, 'open' => []];
            }
            foreach ($data['companies'] as $c) {
                $k = mb_strtolower($c['company']);
                $g = static::groupOf($c, $top);
                $res[$g] ??= ['shares' => array_fill(0, count($years), 0.0), 'members' => 0, 'open' => []];
                foreach ($years as $bi => $yb) {
                    $res[$g]['shares'][$bi] += (float) ($c['shares'][$yb] ?? 0);
                }
                $res[$g]['members']++;
                if ($c['group'] !== 'Others' && isset($open[$k])) {
                    $res[$g]['open'][] = $c['company'];
                }
            }
            foreach ($res as $g => &$r) {
                $r['shares'] = array_map(fn ($v) => round($v, 2), $r['shares']);
            }
            unset($r);
            $groupTotals[] = $res;
        }

        // Entries and exits: the company is named only when it is an open company
        $openNames = [];
        foreach ($named as $c) {
            if (isset($open[mb_strtolower($c['company'])])) {
                $openNames[mb_strtolower($c['company'])] = true;
            }
        }
        $events = array_map(fn ($e) => isset($openNames[mb_strtolower((string) $e['company'])])
            ? ['year' => $e['year'], 'event' => $e['event'], 'company' => $e['company'], 'note' => $e['note'], 'locked' => false]
            : ['year' => $e['year'], 'event' => $e['event'], 'company' => null, 'note' => null, 'locked' => true], $data['events']);
        usort($events, fn ($a, $b) => $a['year'] <=> $b['year']);

        $an = array_values(array_map(fn ($a) => [
            'year' => $a['year'], 'cr3' => $a['cr3'], 'cr5' => $a['cr5'], 'hhi' => $a['hhi'], 'players' => $a['players'],
            'events' => $a['events'], 'turnover' => $a['turnover'], 'price' => $a['price'] === null ? null : (float) $a['price'],
            'imports' => $a['imports'] === null ? null : (float) $a['imports'], 'size' => $a['size'], 'components' => $a['components'], 'score' => $a['score'],
        ], $analysis));

        return [
            'market' => [
                'id' => $m->id, 'slug' => $m->slug, 'name' => $m->name, 'short' => static::shortName($m->name),
                'category' => (string) $m->category, 'geography' => (string) $m->geography, 'unit' => $m->unit ?: 'USD m',
                'summary' => (string) $m->summary, 'open_percent' => (int) ($m->open_percent ?: 20), 'report_url' => static::reportUrl($m),
            ],
            'years' => $years,
            'weights' => $weights,
            'scales' => $scales,
            'analysis' => $an,
            'companies' => $companies,
            'others' => $othersRow,
            'locked' => ['count' => $lockedN, 'shares' => $series($lockedTotal)],
            'named_count' => count($named),
            'groups' => $groupTotals,
            'events' => $events,
        ];
    }

    public static array $groups = ['Top 3', 'Other global players', 'Regional players', 'Local players', 'Long tail (Others)'];

    protected static function groupOf(array $c, array $top): string
    {
        if ($c['group'] === 'Others') {
            return 'Long tail (Others)';
        }
        if (in_array(mb_strtolower($c['company']), $top, true)) {
            return 'Top 3';
        }
        return match ($c['group']) {
            'Global', 'Global leader' => 'Other global players',
            'Regional' => 'Regional players',
            default => 'Local players',
        };
    }

    /** schema.org Dataset for search engines (market-level description only). */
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
