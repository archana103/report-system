<?php

namespace App\Services;

use App\Models\CapacityProduct;
use Illuminate\Support\Facades\Cache;

/**
 * Data for the public Epignosis Capacity Atlas pages.
 *
 * Free view (CapacityProduct::OPEN_PERCENT, 20%): global capacity, plant and country counts, the names
 * and figures of up to 20% of plants and companies (the largest is always one of them), and 1 figure in
 * every 5 of each chart, list and table (item 1, 6, 11...). Everything else never leaves the server: it
 * arrives as null and the page shows it as XX.X or a hatched, locked placeholder with the request form.
 * Locked plants are sent with their country and a location rounded to whole degrees, not the exact site.
 */
class CapacityPublicService
{
    public const MAX_PIPELINE = 10;

    protected function key(string $k): string
    {
        return 'capacity-public-v1:' . Cache::get('userview_cache_version', 1) . ':' . $k;
    }

    protected static function step(): int
    {
        return max(1, (int) round(100 / CapacityProduct::OPEN_PERCENT));
    }

    /** Every active product with data, for the hub page (headline figures only). */
    public function list(): array
    {
        return Cache::remember($this->key('list'), 600, function () {
            return CapacityProduct::active()
                ->with('report.reportDetail:id,report_list_id,slug_url,status')
                ->orderBy('sort_order')->orderBy('name')->get()
                ->filter(fn ($p) => !empty($p->stats['plants']))
                ->map(function ($p) {
                    $s = $p->stats;
                    return [
                        'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'short' => static::shortName($p->name),
                        'vertical' => (string) $p->vertical, 'summary' => (string) $p->summary, 'unit' => $p->unit,
                        'plants' => (int) $s['plants'], 'countries' => (int) $s['countries'], 'companies' => (int) $s['companies'],
                        'first_year' => $s['first_year'], 'last_year' => $s['last_year'], 'ref_year' => $s['ref_year'],
                        'capacity' => (float) $s['capacity'], 'pipeline' => (int) ($s['pipeline'] ?? 0),
                    ];
                })->values()->all();
        });
    }

    /** Plants of every product for the hub map: named plants exactly, the rest rounded and unnamed. */
    public function mapPoints(): array
    {
        return Cache::remember($this->key('map'), 600, function () {
            $out = [];
            foreach ($this->list() as $pi => $l) {
                $product = CapacityProduct::find($l['id']);
                if (!$product) {
                    continue;
                }
                foreach ($this->payload($product)['plants'] as $p) {
                    $out[] = $p['open']
                        ? ['p' => $pi, 'open' => true, 'lat' => $p['lat'], 'lon' => $p['lon'], 'name' => $p['name'], 'company' => $p['company'], 'country' => $p['country'], 'r' => $p['r']]
                        : ['p' => $pi, 'open' => false, 'lat' => $p['lat'], 'lon' => $p['lon'], 'country' => $p['country']];
                    if (count($out) >= 4000) {
                        break 2;
                    }
                }
            }
            return $out;
        });
    }

    public static function shortName(string $name): string
    {
        return trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $name)) ?: $name;
    }

    public static function reportUrl(CapacityProduct $p): ?string
    {
        $d = $p->report?->reportDetail ?? null;
        return $d && $d->slug_url ? url('/reports/' . $d->slug_url) : null;
    }

    public function find(string $slug): ?CapacityProduct
    {
        $p = CapacityProduct::active()->with('report.reportDetail:id,report_list_id,slug_url,status')->where('slug', $slug)->first();
        return $p && !empty($p->stats['plants']) ? $p : null;
    }

    /** The free (masked) data for one product page. */
    public function payload(CapacityProduct $p): array
    {
        return Cache::remember($this->key('payload:' . $p->id . ':' . $p->updated_at?->timestamp), 600, fn () => $this->build($p));
    }

    /** Which items of a ranked list are named: rank 1, then every Nth, at most the percentage (at least 1). */
    public static function openSet(array $keysByRank): array
    {
        $n = count($keysByRank);
        if (!$n) {
            return [];
        }
        $step = static::step();
        $want = max(1, (int) floor($n * CapacityProduct::OPEN_PERCENT / 100));
        $open = [];
        foreach (array_values($keysByRank) as $i => $k) {
            if ($i % $step === 0 && count($open) < $want) {
                $open[$k] = true;
            }
        }
        return $open;
    }

    protected function build(CapacityProduct $product): array
    {
        $data = CapacityImportService::loadData($product);
        $Y = $data['years'];
        $N = count($Y);
        $E = $N - 1;
        $L = array_search($product->stats['ref_year'] ?? end($Y), $Y, true);
        $L = $L === false ? $E : $L;
        $step = static::step();
        $openIdx = fn (int $i) => $i % $step === 0;
        $unit = $product->unit;
        $r1 = fn ($v) => $v === null ? null : round((float) $v, 1);

        // ---- plants with yearly series ----
        $plants = [];
        foreach ($data['plants'] as $code => $p) {
            $v = $data['values'][$code] ?? [];
            $cap = array_map(fn ($y) => (float) ($v[$y]['capacity'] ?? 0), $Y);
            $prod = array_map(fn ($y) => (float) ($v[$y]['production'] ?? 0), $Y);
            $plants[$code] = $p + ['code' => $code, 'cap' => $cap, 'prod' => $prod, 'key' => max($cap[$L], $cap[$E])];
        }
        $ranked = array_values($plants);
        usort($ranked, fn ($a, $b) => $b['key'] <=> $a['key'] ?: strcmp($a['code'], $b['code']));
        $named = static::openSet(array_map(fn ($p) => $p['code'], $ranked));
        $maxKey = $ranked ? max(1e-9, $ranked[0]['key']) : 1;

        $sum = fn (array $list, string $k) => array_map(fn ($i) => array_sum(array_map(fn ($p) => $p[$k][$i], $list)), array_keys($Y));
        $cap = $sum($ranked, 'cap');
        $prod = $sum($ranked, 'prod');
        $hasProd = (bool) array_filter($data['values'], fn ($ys) => (bool) array_filter($ys, fn ($x) => $x['production'] !== null));

        $group = function (string $k) use ($ranked, $Y, $L, $E) {
            $g = [];
            foreach ($ranked as $p) {
                $key = $p[$k];
                $g[$key] ??= ['name' => $key, 'region' => $p['region'], 'cap' => array_fill(0, count($Y), 0.0), 'prod' => array_fill(0, count($Y), 0.0), 'plants' => 0];
                foreach ($p['cap'] as $i => $c) {
                    $g[$key]['cap'][$i] += $c;
                    $g[$key]['prod'][$i] += $p['prod'][$i];
                }
                if ($p['cap'][$L] > 0 || $p['cap'][$E] > 0) {
                    $g[$key]['plants']++;
                }
            }
            $g = array_values($g);
            usort($g, fn ($a, $b) => $b['cap'][$L] <=> $a['cap'][$L] ?: ($b['cap'][$E] <=> $a['cap'][$E] ?: strcmp($a['name'], $b['name'])));
            return $g;
        };
        $countries = $group('country');
        $companies = $group('company');
        $regions = $group('region');
        $companyNamed = static::openSet(array_map(fn ($c) => $c['name'], $companies));
        $total = $cap[$L] ?: 1;

        // ---- KPIs (6): every Nth open ----
        $top3 = array_sum(array_map(fn ($c) => $c['cap'][$L], array_slice($companies, 0, 3)));
        $cagr = $L > 0 && $cap[0] > 0 && $cap[$L] > 0 ? (pow($cap[$L] / $cap[0], 1 / $L) - 1) * 100 : null;
        $pct = fn ($v) => $v === null ? '—' : number_format($v, 1) . '%';
        $kpiAll = [
            ['Utilisation, ' . $Y[$L], $hasProd && $cap[$L] > 0 ? $pct($prod[$L] / $cap[$L] * 100) : '—', 'production ÷ capacity'],
            ['Production, ' . $Y[$L], $hasProd ? static::num($prod[$L], $unit) : '—', preg_replace('#/\s*yr$#i', '', $unit)],
            ['Capacity growth, ' . $Y[0] . '–' . $Y[$L], $cagr === null ? '—' : ($cagr >= 0 ? '+' : '') . number_format($cagr, 1) . '%', 'a year'],
            ['Top 3 producers\' share', $pct($top3 / $total * 100), 'of capacity, ' . $Y[$L]],
            ['Leading country\'s share', $pct(($countries[0]['cap'][$L] ?? 0) / $total * 100), 'of capacity, ' . $Y[$L]],
            ['Capacity added by ' . $Y[$E], ($cap[$E] - $cap[$L] >= 0 ? '+' : '−') . static::num(abs($cap[$E] - $cap[$L]), $unit), $unit],
        ];
        $kpis = array_map(fn ($k, $i) => ['label' => $k[0], 'value' => $openIdx($i) ? $k[1] : null, 'sub' => $k[2]], $kpiAll, array_keys($kpiAll));

        // ---- regions panel ----
        $regMax = max(1e-9, $regions[0]['cap'][$L] ?? 0);
        $regionRows = array_map(fn ($r, $i) => ['name' => $r['name'], 'plants' => $r['plants']]
            + ($openIdx($i) ? ['cap' => $r1($r['cap'][$L]), 'w' => round($r['cap'][$L] / $regMax * 100, 1)] : ['cap' => null, 'w' => null]), $regions, array_keys($regions));

        // ---- plants: map and table ----
        $plantRows = [];
        foreach ($ranked as $i => $p) {
            $isOpen = isset($named[$p['code']]);
            $plantRows[] = $isOpen ? [
                'rank' => $i + 1, 'open' => true, 'name' => $p['name'], 'company' => $p['company'], 'city' => (string) $p['city'],
                'country' => $p['country'], 'region' => $p['region'], 'status' => $p['status'], 'start' => $p['start_year'],
                'lat' => round((float) $p['latitude'], 3), 'lon' => round((float) $p['longitude'], 3),
                'cap_l' => $r1($p['cap'][$L]), 'cap_e' => $r1($p['cap'][$E]), 'prod_l' => $hasProd ? $r1($p['prod'][$L]) : null,
                'r' => round(sqrt($p['key'] / $maxKey), 3), 'future' => $p['cap'][$L] <= 0,
            ] : [
                'rank' => $i + 1, 'open' => false, 'country' => $p['country'], 'region' => $p['region'],
                'lat' => round((float) $p['latitude']), 'lon' => round((float) $p['longitude']),
            ];
        }

        // ---- capacity and production over time: 1 year in N open ----
        $trend = [
            'cap' => array_map(fn ($v, $i) => $openIdx($i) ? $r1($v) : null, $cap, array_keys($cap)),
            'prod' => array_map(fn ($v, $i) => $openIdx($i) && $hasProd ? $r1($v) : null, $prod, array_keys($prod)),
            'max' => static::nice(max($cap) * 1.12),
        ];

        // ---- bridge from the last actual year to the last forecast year ----
        $future = array_filter($data['projects'], fn ($x) => $x['year'] > $Y[$L] && $x['project_status'] !== 'Cancelled');
        $add = fn ($t) => array_sum(array_map(fn ($x) => $x['capacity_change'], array_filter($future, fn ($x) => $x['project_type'] === $t)));
        $bridgeAll = [['Capacity ' . $Y[$L], $cap[$L], 'total'], ['New plants', $add('New plant'), 'step'], ['Expansions', $add('Expansion'), 'step'], ['Closures', $add('Closure'), 'step']];
        $bridgeAll[] = ['Ramp-up and other', $cap[$E] - array_sum(array_column($bridgeAll, 1)), 'step'];
        $bridgeAll[] = ['Capacity ' . $Y[$E], $cap[$E], 'total'];
        $bridge = array_map(fn ($b, $i) => ['label' => $b[0], 'kind' => $b[2], 'value' => $openIdx($i) ? $r1($b[1]) : null], $bridgeAll, array_keys($bridgeAll));

        // ---- ranked bars ----
        $bar = function (array $rows, int $limit, callable $name, callable $sub) use ($L, $total, $openIdx, $r1) {
            $rows = array_slice(array_values(array_filter($rows, fn ($r) => $r['cap'][$L] > 0)), 0, $limit);
            $mx = max(1e-9, $rows[0]['cap'][$L] ?? 0);
            return array_map(fn ($r, $i) => ['name' => $name($r), 'sub' => $sub($r)]
                + ($openIdx($i) ? ['cap' => $r1($r['cap'][$L]), 'share' => round($r['cap'][$L] / $total * 100, 1), 'w' => round($r['cap'][$L] / $mx * 100, 1)]
                    : ['cap' => null, 'share' => null, 'w' => null]), $rows, array_keys($rows));
        };
        $plural = fn ($n) => $n . ' plant' . ($n === 1 ? '' : 's');
        $countryBars = $bar($countries, 12, fn ($r) => $r['name'], fn ($r) => $plural($r['plants']) . ' · ' . $r['region']);
        $companyBars = $bar($companies, 10, fn ($r) => isset($companyNamed[$r['name']]) ? $r['name'] : null, fn ($r) => $plural($r['plants']));

        // ---- utilisation by region and year: cells read row by row, 1 in N open ----
        $k = 0;
        $heat = [];
        foreach ($regions as $r) {
            $cells = [];
            foreach ($Y as $i => $yr) {
                $idx = $k++;
                if (!$hasProd || $r['cap'][$i] <= 0) {
                    $cells[] = ['none' => true];
                } elseif ($openIdx($idx)) {
                    $cells[] = ['v' => round($r['prod'][$i] / $r['cap'][$i] * 100, 1)];
                } else {
                    $cells[] = ['v' => null];
                }
            }
            $heat[] = ['name' => $r['name'], 'cells' => $cells];
        }

        // ---- pipeline: projects from two years before the last actual year ----
        $from = $Y[$L] - 2;
        $proj = array_values(array_filter($data['projects'], fn ($x) => $x['year'] >= $from && $x['project_status'] !== 'Cancelled'));
        usort($proj, fn ($a, $b) => $a['year'] <=> $b['year'] ?: $b['capacity_change'] <=> $a['capacity_change']);
        $pipeline = [];
        foreach (array_slice($proj, 0, self::MAX_PIPELINE) as $i => $x) {
            $p = $plants[$x['plant']] ?? null;
            if (!$p) {
                continue;
            }
            $plantOpen = isset($named[$p['code']]);
            $pipeline[] = $openIdx($i) ? [
                'open' => true, 'year' => $x['year'], 'type' => $x['project_type'], 'status' => $x['project_status'], 'change' => $r1($x['capacity_change']),
                'plant' => $plantOpen ? $p['name'] : null, 'city' => $plantOpen ? (string) $p['city'] : null, 'country' => $p['country'],
            ] : ['open' => false, 'year' => $x['year'], 'country' => $p['country']];
        }

        return [
            'product' => [
                'id' => $product->id, 'slug' => $product->slug, 'name' => $product->name, 'short' => static::shortName($product->name),
                'vertical' => (string) $product->vertical, 'unit' => $unit, 'summary' => (string) $product->summary,
                'report_url' => static::reportUrl($product), 'decimals' => static::decimals($unit),
            ],
            'open_percent' => CapacityProduct::OPEN_PERCENT,
            'step' => $step,
            'years' => $Y,
            'last' => $L,
            'hero' => [
                'capacity' => $r1($cap[$L]), 'plants' => count($ranked),
                'operating' => count(array_filter($ranked, fn ($p) => $p['cap'][$L] > 0)),
                'countries' => count(array_filter($countries, fn ($c) => $c['cap'][$L] > 0 || $c['cap'][$E] > 0)),
            ],
            'counts' => ['plants' => count($ranked), 'named' => count($named), 'companies' => count($companies), 'named_companies' => count($companyNamed)],
            'kpis' => $kpis,
            'regions' => $regionRows,
            'plants' => $plantRows,
            'trend' => $trend,
            'bridge' => $bridge,
            'bridge_change' => $r1($cap[$E] - $cap[$L]),
            'countries' => $countryBars,
            'companies' => $companyBars,
            'heat' => $heat,
            'pipeline' => ['items' => $pipeline, 'total' => count($proj), 'from' => $from],
        ];
    }

    /** Decimals to show for a unit: whole numbers, except for "thousand units". */
    public static function decimals(string $unit): int
    {
        return str_starts_with(strtolower($unit), 'thousand') ? 1 : 0;
    }

    public static function num(float $v, string $unit): string
    {
        return number_format($v, static::decimals($unit));
    }

    /** A round axis maximum at or above $v (1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6 or 8 times a power of ten). */
    protected static function nice(float $v): float
    {
        if ($v <= 0) {
            return 1;
        }
        $p = pow(10, floor(log10($v)));
        foreach ([1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $m) {
            if ($m * $p >= $v) {
                return $m * $p;
            }
        }
        return 10 * $p;
    }

    /** schema.org Dataset for search engines (description only). */
    public function schema(CapacityProduct $p, string $url): string
    {
        $s = $p->stats ?? [];
        $json = [
            '@context' => 'https://schema.org',
            '@type' => 'Dataset',
            'name' => $p->name . ': production capacity by plant and country',
            'description' => $p->summary ?: 'Production capacity and output of ' . ($s['plants'] ?? '') . ' ' . static::shortName($p->name) . ' plants in ' . ($s['countries'] ?? '') . ' countries, ' . ($s['first_year'] ?? '') . '–' . ($s['last_year'] ?? '') . '.',
            'url' => $url,
            'keywords' => array_values(array_filter([static::shortName($p->name) . ' production capacity', static::shortName($p->name) . ' plants', $p->vertical, 'factory capacity'])),
            'creator' => ['@type' => 'Organization', 'name' => 'Epignosis Insights', 'url' => url('/')],
            'temporalCoverage' => ($s['first_year'] ?? '') . '/' . ($s['last_year'] ?? ''),
            'spatialCoverage' => 'Global',
            'isAccessibleForFree' => false,
        ];
        return '<script type="application/ld+json">' . json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
    }
}
