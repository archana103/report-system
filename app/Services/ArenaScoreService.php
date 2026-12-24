<?php

namespace App\Services;

/**
 * Epignosis Arena calculations: share shift and the competitive intensity score.
 * The same rules as the Arena page and the upload workbook's Read Me.
 *
 * Input (plain arrays, so it works on parsed files and on stored data alike):
 *   years     [2020, 2021, ...]
 *   companies [['company' => 'X', 'group' => 'Global', 'hq' => 'Japan', 'shares' => [2020 => 31.5, ...]], ...]
 *   events    [['year' => 2022, 'company' => 'Y', 'event' => 'Entry', 'note' => '...'], ...]
 *   signals   [2020 => ['price_change' => 1.2, 'import_share' => 9.5], ...]
 *   sizes     [2020 => 3133, ...]
 *
 * Intensity (0–100, higher = harder to compete) is a weighted average of five signals,
 * each 0–100:
 *   dominance  HHI of named companies (Others excluded) / full-score value
 *   volatility half the sum of every company's absolute share change on the previous year
 *   churn      (entries + exits in the year) / active named companies
 *   price      50 at 0% change; a fall of the full-score value or more = 100, a rise = 0
 *   imports    import share of the market; left out (weights rescaled) when empty
 * The first year has no score (volatility needs a previous year).
 */
class ArenaScoreService
{
    public static function band(?float $score): array
    {
        if ($score === null) {
            return ['—', '#9ca3af'];
        }
        return $score >= 70 ? ['Intense', '#dc2626'] : ($score >= 55 ? ['High', '#f97316'] : ($score >= 40 ? ['Elevated', '#f59e0b'] : ['Moderate', '#16a34a']));
    }

    /** Metrics per year. */
    public static function analyse(array $years, array $companies, array $events, array $signals, array $sizes, array $weights, array $scales): array
    {
        $clamp = fn ($v) => max(0, min(100, $v));
        $named = array_values(array_filter($companies, fn ($c) => $c['group'] !== 'Others'));
        $out = [];
        foreach ($years as $i => $y) {
            $sh = array_map(fn ($c) => (float) ($c['shares'][$y] ?? 0), $named);
            rsort($sh);
            $hhi = array_sum(array_map(fn ($c) => ((float) ($c['shares'][$y] ?? 0)) ** 2, $named));
            $players = count(array_filter($named, fn ($c) => ($c['shares'][$y] ?? 0) > 0));
            $ev = count(array_filter($events, fn ($e) => (int) $e['year'] === (int) $y));
            $price = $signals[$y]['price_change'] ?? null;
            $imp = $signals[$y]['import_share'] ?? null;
            $turn = null;
            $comp = null;
            $score = null;
            if ($i > 0) {
                $prev = $years[$i - 1];
                $turn = 0.5 * array_sum(array_map(fn ($c) => abs(((float) ($c['shares'][$y] ?? 0)) - ((float) ($c['shares'][$prev] ?? 0))), $companies));
                $comp = [
                    'dominance' => $clamp($hhi / max(1e-9, $scales['dominance']) * 100),
                    'volatility' => $clamp($turn / max(1e-9, $scales['volatility']) * 100),
                    'churn' => $clamp($players ? $ev / $players / max(1e-9, $scales['churn']) * 100 : 0),
                    'price' => $price === null ? null : $clamp(50 - $price * 50 / max(1e-9, $scales['price'])),
                    'imports' => $imp === null ? null : $clamp($imp / max(1e-9, $scales['imports']) * 100),
                ];
                $ws = 0;
                $t = 0;
                foreach ($comp as $k => $v) {
                    if ($v === null || empty($weights[$k])) {
                        continue;
                    }
                    $ws += $weights[$k];
                    $t += $weights[$k] * $v;
                }
                $score = $ws > 0 ? round($t / $ws, 1) : null;
                $comp = array_map(fn ($v) => $v === null ? null : round($v, 1), $comp);
            }
            $out[$y] = [
                'year' => (int) $y,
                'cr3' => round(array_sum(array_slice($sh, 0, 3)), 1),
                'cr5' => round(array_sum(array_slice($sh, 0, 5)), 1),
                'hhi' => round($hhi),
                'players' => $players,
                'events' => $ev,
                'turnover' => $turn === null ? null : round($turn, 2),
                'price' => $price,
                'imports' => $imp,
                'size' => $sizes[$y] ?? null,
                'components' => $comp,
                'score' => $score,
            ];
        }
        return $out;
    }

    /** Summary saved on the market (list pages, ticker, cards). */
    public static function stats(array $years, array $companies, array $analysis): array
    {
        $last = end($years);
        $prev = count($years) > 1 ? $years[count($years) - 2] : null;
        $score = $analysis[$last]['score'] ?? null;
        $prevScore = $prev !== null ? ($analysis[$prev]['score'] ?? null) : null;
        return [
            'first_year' => (int) reset($years),
            'last_year' => (int) $last,
            'years' => count($years),
            'companies' => count(array_filter($companies, fn ($c) => $c['group'] !== 'Others')),
            'score' => $score,
            'score_change' => $score !== null && $prevScore !== null ? round($score - $prevScore, 1) : null,
            'band' => static::band($score)[0],
            'cr3' => $analysis[$last]['cr3'] ?? null,
            'hhi' => $analysis[$last]['hhi'] ?? null,
            'turnover' => $analysis[$last]['turnover'] ?? null,
            'cr3_change' => $prev !== null && isset($analysis[$prev]['cr3']) ? round(($analysis[$last]['cr3'] ?? 0) - $analysis[$prev]['cr3'], 1) : null,
            'size' => $analysis[$last]['size'] ?? null,
        ];
    }
}
