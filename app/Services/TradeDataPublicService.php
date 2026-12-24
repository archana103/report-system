<?php

namespace App\Services;

use App\Models\TradeDataset;
use App\Models\TradeShipment;
use Illuminate\Support\Facades\Cache;

/**
 * Builds what the public Trade Data pages show.
 *
 * The free share is applied HERE, on the server: locked figures are sent to the
 * browser as null, so they cannot be read from the page source.
 *   - HS lines ticked "shown in full" in admin: every figure is open.
 *   - Every other line: only the latest months (the free share of the months),
 *     every Nth partner rank and every Nth shipment (N = 100 / free share).
 */
class TradeDataPublicService
{
    public const SHIPMENTS_PER_PAGE = 10;

    /** Active datasets for the hub page. */
    public function list(): array
    {
        return Cache::remember($this->key('list'), 600, function () {
            $datasets = TradeDataset::active()
                ->orderBy('sort_order')->orderByDesc('created_at')
                ->get()
                ->filter(fn ($d) => !empty($d->stats['months']));
            // HS codes and product names of every page, so the hub search can find them (one query)
            $lines = \App\Models\TradeMonthlyValue::whereIn('trade_dataset_id', $datasets->pluck('id'))
                ->select('trade_dataset_id', 'hs_code', 'product')->distinct()->get()
                ->groupBy('trade_dataset_id');

            return $datasets->map(fn ($d) => [
                'title' => $d->title, 'slug' => $d->slug, 'summary' => $d->summary,
                'reporter' => $d->reporter_country, 'stats' => $d->stats,
                'hs' => ($lines[$d->id] ?? collect())->pluck('hs_code')->map(fn ($c) => (string) $c)->unique()->values()->all(),
                'products' => ($lines[$d->id] ?? collect())->pluck('product')->unique()->values()->all(),
            ])->values()->all();
        });
    }

    public function find(string $slug): ?TradeDataset
    {
        return TradeDataset::active()->where('slug', $slug)->first();
    }

    /** Every N-th item is open, e.g. 20% -> every 5th. */
    public static function step(TradeDataset $d): int
    {
        return max(1, (int) round(100 / max(1, $d->open_percent ?: 20)));
    }

    /** JSON for the page script (already masked). */
    public function payload(TradeDataset $d): array
    {
        return Cache::remember($this->key('payload:' . $d->id . ':' . $d->updated_at?->timestamp), 600, fn () => $this->build($d));
    }

    protected function build(TradeDataset $d): array
    {
        $rows = $d->monthlyValues()->orderBy('month')->get(['month', 'flow', 'hs_code', 'product', 'unit', 'value_usd', 'quantity']);
        $months = $rows->map(fn ($r) => $r->month->format('Y-m'))->unique()->sort()->values()->all();
        $n = count($months);
        $openCount = max(1, (int) round($n * ($d->open_percent ?: 20) / 100));
        $openFrom = $n - $openCount; // index of the first open month
        // No free sample lines: every HS line gets the same free share (latest months, every Nth row)
        $openHs = [];
        $step = static::step($d);
        $mIndex = array_flip($months);

        // HS lines
        $lines = [];
        foreach ($rows as $r) {
            $lines[$r->hs_code] ??= ['code' => (string) $r->hs_code, 'product' => $r->product, 'unit' => $r->unit, 'open' => in_array((string) $r->hs_code, $openHs, true)];
        }
        ksort($lines, SORT_STRING);

        // Full series (server only), then masked copies for the browser
        $val = $qty = [];
        foreach ($rows as $r) {
            $i = $mIndex[$r->month->format('Y-m')];
            $val[$r->hs_code][$r->flow][$i] = (float) $r->value_usd;
            $qty[$r->hs_code][$r->flow][$i] = $r->quantity === null ? null : (float) $r->quantity;
        }
        $series = [];
        $heat = [];
        $totals = [];      // latest 12 months, by flow
        $balance = [];
        $growth = [];
        $flows = ['Import', 'Export'];
        $last12 = range(max(0, $n - 12), $n - 1);
        // Growth: the latest k months against the same k months a year earlier (k up to 12)
        $k = min(12, $n - 12);
        $recent = $k > 0 ? range($n - $k, $n - 1) : [];
        $yearAgo = $k > 0 ? range($n - $k - 12, $n - 13) : [];
        $base = range(0, min(11, $n - 1)); // heatmap baseline: first 12 months

        foreach ($lines as $code => $line) {
            $open = $line['open'];
            foreach ($flows as $f) {
                $full = [];
                for ($i = 0; $i < $n; $i++) {
                    $full[$i] = $val[$code][$f][$i] ?? null;
                }
                $series[$code][$f] = array_map(
                    fn ($v, $i) => ($open || $i >= $openFrom) && $v !== null ? round($v, 2) : null,
                    $full, array_keys($full)
                );

                // Heatmap: % against the line's average month in the baseline year
                $bv = array_filter(array_map(fn ($i) => $full[$i], $base), fn ($v) => $v !== null && $v > 0);
                $avg = $bv ? array_sum($bv) / count($bv) : null;
                $heat[$code][$f] = array_map(
                    fn ($v, $i) => ($open || $i >= $openFrom) && $v !== null && $avg ? round(($v / $avg - 1) * 100, 1) : null,
                    $full, array_keys($full)
                );

                $sum = array_sum(array_map(fn ($i) => $full[$i] ?? 0, $last12));
                $totals[$f][$code] = $sum;

                // Value and volume change, latest 12 months against the 12 before (open lines only)
                if ($open && $recent) {
                    $v1 = array_sum(array_map(fn ($i) => $full[$i] ?? 0, $recent));
                    $v0 = array_sum(array_map(fn ($i) => $full[$i] ?? 0, $yearAgo));
                    $q1 = array_sum(array_map(fn ($i) => $qty[$code][$f][$i] ?? 0, $recent));
                    $q0 = array_sum(array_map(fn ($i) => $qty[$code][$f][$i] ?? 0, $yearAgo));
                    $growth[$f][$code] = [
                        'value' => $v0 > 0 ? round(($v1 / $v0 - 1) * 100, 1) : null,
                        'volume' => $q0 > 0 ? round(($q1 / $q0 - 1) * 100, 1) : null,
                        'size' => $sum,
                    ];
                }
            }
            $balance[$code] = $open ? round(($totals['Export'][$code] ?? 0) - ($totals['Import'][$code] ?? 0), 2) : null;
        }

        // Mix (treemap): tile sizes as whole-% shares; values only for open lines
        $mix = [];
        foreach ($flows as $f) {
            $t = array_sum($totals[$f] ?? []);
            arsort($totals[$f]);
            foreach ($totals[$f] as $code => $v) {
                $mix[$f][] = [
                    'code' => (string) $code,
                    'share' => $t > 0 ? max(0.5, round($v / $t * 100)) : 0,
                    'value' => $lines[$code]['open'] ? round($v, 2) : null,
                ];
            }
        }

        return [
            'dataset' => [
                'id' => $d->id, 'title' => $d->title, 'slug' => $d->slug, 'reporter' => $d->reporter_country,
                'open_percent' => $d->open_percent, 'partner_period' => $d->partner_period_label, 'stats' => $d->stats,
            ],
            'months' => $months,
            'open_from' => $openFrom,
            'step' => $step,
            'lines' => array_values($lines),
            'series' => $series,
            'heat' => $heat,
            'heat_base' => $n ? substr($months[0], 0, 4) : null,
            'mix' => $mix,
            'balance' => $balance,
            'growth' => $growth,
            'window' => $n ? [$months[max(0, $n - 12)], $months[$n - 1]] : null,
            'growth_window' => $k > 0 ? [$months[$n - $k], $months[$n - 1]] : null,
            'partners' => $this->partners($d, $lines, $step),
            'flows' => $this->portFlows($d, $step),
        ];
    }

    /** Partner ranking per HS line and flow: names shown, every N-th value open. */
    protected function partners(TradeDataset $d, array $lines, int $step): array
    {
        $out = [];
        foreach ($d->partnerValues()->orderByDesc('value_usd')->get() as $p) {
            $out[$p->hs_code][$p->flow][] = $p;
        }
        $res = [];
        foreach ($out as $code => $byFlow) {
            $open = $lines[$code]['open'] ?? false;
            foreach ($byFlow as $f => $list) {
                $max = (float) ($list[0]->value_usd ?? 0);
                foreach ($list as $i => $p) {
                    $show = $open || $i % $step === 0;
                    $res[$code][$f][] = [
                        'country' => $p->partner_country, 'iso' => $p->partner_iso,
                        'value' => $show ? round((float) $p->value_usd, 2) : null,
                        'pct' => $show && $max > 0 ? round($p->value_usd / $max * 100, 1) : null,
                    ];
                }
            }
        }
        return $res;
    }

    /**
     * Partner -> port flows from the shipments (all HS lines), by flow.
     * Ribbon widths are shown; values only for the largest partner and port.
     */
    protected function portFlows(TradeDataset $d, int $step): array
    {
        $res = [];
        foreach (['Import', 'Export'] as $f) {
            $rows = $d->shipments()->where('flow', $f)->whereNotNull('port')
                ->selectRaw('COALESCE(partner_country, partner_iso) as partner, port, SUM(value_usd) as v')
                ->groupBy('partner', 'port')->get();
            if ($rows->isEmpty()) {
                continue;
            }
            $total = (float) $rows->sum('v');
            $byPartner = $rows->groupBy('partner')->map(fn ($g) => (float) $g->sum('v'))->sortDesc();
            $top = $byPartner->keys()->take(6)->all();
            $links = [];
            foreach ($rows as $r) {
                $key = in_array($r->partner, $top, true) ? $r->partner : 'Other partners';
                $links[$key . '|' . $r->port] = ($links[$key . '|' . $r->port] ?? 0) + (float) $r->v;
            }
            $ports = $rows->groupBy('port')->map(fn ($g) => (float) $g->sum('v'))->sortDesc();
            $res[$f] = [
                'partners' => collect($top)->map(fn ($p, $i) => ['name' => $p, 'share' => round($byPartner[$p] / $total * 100, 1), 'value' => $i === 0 ? round($byPartner[$p], 2) : null])
                    ->when(count($byPartner) > 6, fn ($c) => $c->push(['name' => 'Other partners', 'share' => round($byPartner->slice(6)->sum() / $total * 100, 1), 'value' => null]))
                    ->values()->all(),
                'ports' => $ports->keys()->values()->map(fn ($p, $i) => ['name' => $p, 'share' => round($ports[$p] / $total * 100, 1), 'value' => $i === 0 ? round($ports[$p], 2) : null])->all(),
                'links' => collect($links)->map(fn ($v, $k) => ['from' => explode('|', $k)[0], 'to' => explode('|', $k, 2)[1], 'share' => round($v / $total * 100, 2)])->values()->all(),
                'shipments' => $rows->count() ? (int) $d->shipments()->where('flow', $f)->count() : 0,
            ];
        }
        return $res;
    }

    /** One page of shipment records for an HS line and flow, masked. */
    public function shipments(TradeDataset $d, string $hs, string $flow, int $page): array
    {
        $open = false; // no line is fully open
        $step = static::step($d);
        $q = $d->shipments()->where('hs_code', $hs)->where('flow', $flow);
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / self::SHIPMENTS_PER_PAGE));
        $page = min(max(1, $page), $pages);
        $rows = $q->orderByDesc('shipment_date')->orderBy('id')
            ->skip(($page - 1) * self::SHIPMENTS_PER_PAGE)->take(self::SHIPMENTS_PER_PAGE)->get();

        return [
            'total' => $total, 'page' => $page, 'pages' => $pages, 'open_line' => $open,
            'rows' => $rows->values()->map(function (TradeShipment $s, $k) use ($open, $step, $page) {
                // The Nth, 2Nth ... record is open (e.g. 5th, 10th at 20%), so a line with fewer than N records shows none in full
                $show = $open || ((($page - 1) * self::SHIPMENTS_PER_PAGE + $k + 1) % $step === 0);
                return [
                    'open' => $show,
                    'date' => $s->shipment_date->format('Y-m-d'),
                    'record' => $s->record_id,
                    'partner' => $s->partner_country ?: $s->partner_iso,
                    'port' => $show ? $s->port : null,
                    'buyer' => $show ? $s->buyer : null,
                    'supplier' => $show ? $s->supplier : null,
                    'quantity' => $show ? $s->quantity : null,
                    'unit' => $s->unit,
                    'unit_value' => $show ? $s->unit_value_usd : null,
                    'value' => $show ? $s->value_usd : null,
                    'mode' => $show ? $s->mode : null,
                ];
            })->all(),
        ];
    }

    /** Schema.org Dataset for search engines (no locked figures). */
    public function datasetSchema(TradeDataset $d, string $url): string
    {
        $s = $d->stats ?? [];
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Dataset',
            'name' => $d->title,
            'description' => $d->seo_description ?: ($d->summary ?: 'Monthly import and export data by HS code for ' . $d->reporter_country . '.'),
            'url' => $url,
            'creator' => ['@type' => 'Organization', 'name' => 'Epignosis Insights', 'url' => url('/')],
            'spatialCoverage' => $d->reporter_country,
            'variableMeasured' => ['Import value (USD)', 'Export value (USD)', 'Quantity', 'Partner country', 'Port'],
            'isAccessibleForFree' => false,
        ];
        if (!empty($s['month_from'])) {
            $schema['temporalCoverage'] = $s['month_from'] . '/' . $s['month_to'];
        }
        return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
    }

    /** Cache key that changes whenever admin saves anything (same version key as the price tracker). */
    protected function key(string $k): string
    {
        return 'trade-data-v2:' . Cache::get('userview_cache_version', 1) . ':' . $k; // v2: masking rules changed, old cache not reused
    }
}
