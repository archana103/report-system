<?php

namespace App\Services;

/**
 * Reads the price tracker upload (CSV text) and checks every row.
 *
 * Expected columns (header names are matched loosely, order does not matter):
 *   Month | Pricing in Dollar | Pricing Growth Rate in Percentage (optional)
 *
 * The admin form turns .xlsx files into CSV text in the browser before upload,
 * so this class only has to read CSV.
 *
 * No Laravel dependencies, so it can be tested on its own.
 */
class PriceTrackerFileParser
{
    /** Allowed gap (in percentage points) between an uploaded growth rate and the calculated one. */
    public const GROWTH_TOLERANCE = 0.2;

    public static function parse(string $csv): array
    {
        $out = ['rows' => [], 'errors' => [], 'warnings' => [], 'decimals' => 0];

        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);           // strip Excel BOM
        $lines = preg_split('/\r\n|\r|\n/', trim($csv));
        if (!$lines || trim($lines[0] ?? '') === '') {
            $out['errors'][] = 'The file is empty.';
            return $out;
        }

        // Excel in some locales saves CSV with ";" — detect it
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';

        // Find the header row (first row with a "month" cell), allowing title rows above it
        $headerIndex = null;
        $cols = ['month' => null, 'price' => null, 'growth' => null];
        foreach (array_slice($lines, 0, 10, true) as $i => $line) {
            $cells = array_map(fn ($c) => strtolower(trim($c)), str_getcsv($line, $delimiter));
            foreach ($cells as $c => $name) {
                if ($cols['month'] === null && str_contains($name, 'month')) {
                    $cols['month'] = $c;
                } elseif ($cols['growth'] === null && (str_contains($name, 'growth') || str_contains($name, '%') || str_contains($name, 'change'))) {
                    $cols['growth'] = $c;
                } elseif ($cols['price'] === null && preg_match('/pric|dollar|usd|value/', $name)) {
                    $cols['price'] = $c;
                }
            }
            if ($cols['month'] !== null) {
                $headerIndex = $i;
                break;
            }
            $cols = ['month' => null, 'price' => null, 'growth' => null];
        }

        if ($headerIndex === null || $cols['price'] === null) {
            $out['errors'][] = 'Could not find the header row. The first row must contain "Month" and "Pricing in Dollar" (and optionally "Pricing Growth Rate in Percentage").';
            return $out;
        }

        $seen = [];
        foreach (array_slice($lines, $headerIndex + 1, null, true) as $i => $line) {
            $rowNo = $i + 1; // spreadsheet row number
            if (trim(str_replace([$delimiter, '"'], '', $line)) === '') {
                continue;
            }
            $cells = str_getcsv($line, $delimiter);
            $monthRaw = trim($cells[$cols['month']] ?? '');
            $priceRaw = trim($cells[$cols['price']] ?? '');
            $growthRaw = $cols['growth'] !== null ? trim($cells[$cols['growth']] ?? '') : '';

            if ($priceRaw === '' && $growthRaw === '') {
                $out['skipped'] = ($out['skipped'] ?? 0) + 1;   // e.g. empty template rows
                continue;
            }
            $month = static::parseMonth($monthRaw);
            if ($month === null) {
                $out['errors'][] = "Row $rowNo: month \"$monthRaw\" is not valid. Use YYYY-MM, e.g. 2026-09.";
                continue;
            }
            if (isset($seen[$month])) {
                $out['errors'][] = "Row $rowNo: month $month appears more than once (also row {$seen[$month]}).";
                continue;
            }
            $price = static::parseNumber($priceRaw, $delimiter === ';');
            if ($price === null || $price <= 0) {
                $out['errors'][] = "Row $rowNo ($month): price \"$priceRaw\" must be a number above 0.";
                continue;
            }
            $growth = null;
            if ($growthRaw !== '') {
                $growth = static::parseNumber($growthRaw, $delimiter === ';');
                if ($growth === null) {
                    $out['errors'][] = "Row $rowNo ($month): growth rate \"$growthRaw\" is not a number.";
                    continue;
                }
            }

            $seen[$month] = $rowNo;
            $out['decimals'] = max($out['decimals'], static::decimalsOf($delimiter === ';' ? str_replace(['.', ','], ['', '.'], $priceRaw) : $priceRaw));
            $out['rows'][] = ['month' => $month, 'price' => round($price, 6), 'growth' => $growth === null ? null : round($growth, 4)];
        }

        if (!$out['rows'] && !$out['errors']) {
            $out['errors'][] = 'No price rows found under the header.';
        }
        if (!empty($out['skipped'])) {
            $out['warnings'][] = $out['skipped'] . ' month(s) without a price were skipped.';
        }

        usort($out['rows'], fn ($a, $b) => strcmp($a['month'], $b['month']));
        $out['decimals'] = min(4, $out['decimals']);

        // Check uploaded growth rates against the prices, and fill blanks
        $prev = null;
        foreach ($out['rows'] as &$r) {
            $calc = ($prev && static::isNextMonth($prev['month'], $r['month']))
                ? round(($r['price'] / $prev['price'] - 1) * 100, 2)
                : null;

            if ($r['growth'] === null) {
                $r['growth'] = $calc;
            } elseif ($calc === null && abs($r['growth']) < 0.0001) {
                $r['growth'] = null; // a 0 in the first month means "no previous month"
            } elseif ($calc !== null && abs($r['growth'] - $calc) > self::GROWTH_TOLERANCE) {
                $out['warnings'][] = sprintf('%s: growth rate in file is %s%%, but the prices give %s%%. The file value will be used.',
                    $r['month'], static::fmt($r['growth']), static::fmt($calc));
            }
            $prev = $r;
        }
        unset($r);

        // Gaps in the months are allowed but worth flagging
        for ($k = 1; $k < count($out['rows']); $k++) {
            if (!static::isNextMonth($out['rows'][$k - 1]['month'], $out['rows'][$k]['month'])) {
                $out['warnings'][] = "Months are missing between {$out['rows'][$k - 1]['month']} and {$out['rows'][$k]['month']}.";
            }
        }

        return $out;
    }

    /**
     * Weekly sheet: Week Starting (Monday) | Pricing in Dollar | Pricing Growth Rate in Percentage (optional).
     * Any date is moved to the Monday of its week. Returns the same shape as parse(), with 'week' keys.
     */
    public static function parseWeekly(string $csv): array
    {
        $out = ['rows' => [], 'errors' => [], 'warnings' => [], 'decimals' => 0];
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lines = preg_split('/\r\n|\r|\n/', trim($csv));
        if (!$lines || trim($lines[0] ?? '') === '') {
            return $out; // weekly data is optional
        }
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';

        $headerIndex = null;
        $cols = ['week' => null, 'price' => null, 'growth' => null];
        foreach (array_slice($lines, 0, 10, true) as $i => $line) {
            $cells = array_map(fn ($c) => strtolower(trim($c)), str_getcsv($line, $delimiter));
            foreach ($cells as $c => $name) {
                if ($cols['week'] === null && (str_contains($name, 'week') || $name === 'date')) {
                    $cols['week'] = $c;
                } elseif ($cols['growth'] === null && (str_contains($name, 'growth') || str_contains($name, '%') || str_contains($name, 'change'))) {
                    $cols['growth'] = $c;
                } elseif ($cols['price'] === null && preg_match('/pric|dollar|usd|value/', $name)) {
                    $cols['price'] = $c;
                }
            }
            if ($cols['week'] !== null) {
                $headerIndex = $i;
                break;
            }
            $cols = ['week' => null, 'price' => null, 'growth' => null];
        }
        if ($headerIndex === null || $cols['price'] === null) {
            $out['errors'][] = 'Weekly Data: could not find the header row. It must contain "Week Starting (Monday)" and "Pricing in Dollar".';
            return $out;
        }

        $seen = [];
        $skipped = 0;
        foreach (array_slice($lines, $headerIndex + 1, null, true) as $i => $line) {
            $rowNo = $i + 1;
            if (trim(str_replace([$delimiter, '"'], '', $line)) === '') {
                continue;
            }
            $cells = str_getcsv($line, $delimiter);
            $weekRaw = trim($cells[$cols['week']] ?? '');
            $priceRaw = trim($cells[$cols['price']] ?? '');
            $growthRaw = $cols['growth'] !== null ? trim($cells[$cols['growth']] ?? '') : '';
            if ($priceRaw === '' && $growthRaw === '') {
                $skipped++;
                continue;
            }
            $week = static::parseWeek($weekRaw);
            if ($week === null) {
                $out['errors'][] = "Weekly row $rowNo: date \"$weekRaw\" is not valid. Use YYYY-MM-DD, e.g. 2026-11-30.";
                continue;
            }
            if (isset($seen[$week])) {
                $out['errors'][] = "Weekly row $rowNo: week starting $week appears more than once (also row {$seen[$week]}).";
                continue;
            }
            $price = static::parseNumber($priceRaw, $delimiter === ';');
            if ($price === null || $price <= 0) {
                $out['errors'][] = "Weekly row $rowNo ($week): price \"$priceRaw\" must be a number above 0.";
                continue;
            }
            $growth = null;
            if ($growthRaw !== '') {
                $growth = static::parseNumber($growthRaw, $delimiter === ';');
                if ($growth === null) {
                    $out['errors'][] = "Weekly row $rowNo ($week): growth rate \"$growthRaw\" is not a number.";
                    continue;
                }
            }
            $seen[$week] = $rowNo;
            $out['decimals'] = max($out['decimals'], static::decimalsOf($delimiter === ';' ? str_replace(['.', ','], ['', '.'], $priceRaw) : $priceRaw));
            $out['rows'][] = ['week' => $week, 'price' => round($price, 6), 'growth' => $growth === null ? null : round($growth, 4)];
        }

        usort($out['rows'], fn ($a, $b) => strcmp($a['week'], $b['week']));
        $out['decimals'] = min(4, $out['decimals']);

        $prev = null;
        foreach ($out['rows'] as &$r) {
            $calc = ($prev && static::isNextWeek($prev['week'], $r['week'])) ? round(($r['price'] / $prev['price'] - 1) * 100, 2) : null;
            if ($r['growth'] === null) {
                $r['growth'] = $calc;
            } elseif ($calc === null && abs($r['growth']) < 0.0001) {
                $r['growth'] = null;
            } elseif ($calc !== null && abs($r['growth'] - $calc) > self::GROWTH_TOLERANCE) {
                $out['warnings'][] = sprintf('Week %s: growth rate in file is %s%%, but the prices give %s%%. The file value will be used.', $r['week'], static::fmt($r['growth']), static::fmt($calc));
            }
            $prev = $r;
        }
        unset($r);

        if ($skipped) {
            $out['warnings'][] = "$skipped week(s) without a price were skipped.";
        }
        return $out;
    }

    /** Returns the Monday (YYYY-MM-DD) of the week containing the date, or null. */
    public static function parseWeek(string $v): ?string
    {
        $v = trim($v, " \t\"'");
        $y = $m = $d = null;
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[ T].*)?$/', $v, $x)) {
            [$y, $m, $d] = [(int) $x[1], (int) $x[2], (int) $x[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $v, $x)) {
            // Day first (01/12/2026), unless that is impossible (12/31/2026)
            [$a, $b, $y] = [(int) $x[1], (int) $x[2], (int) $x[3]];
            [$d, $m] = $b > 12 ? [$b, $a] : [$a, $b];
        } elseif (preg_match('/^(\d{1,2})[\s\-]+([A-Za-z]{3,9})[\s\-,]+(\d{4})$/', $v, $x)) {
            [$d, $m, $y] = [(int) $x[1], static::monthFromName($x[2]), (int) $x[3]];
        }
        if (!$y || !$m || !$d || !checkdate($m, $d, $y) || $y < 1990 || $y > 2100) {
            return null;
        }
        $ts = gmmktime(0, 0, 0, $m, $d, $y);
        $dow = (int) gmdate('N', $ts); // 1 = Monday
        return gmdate('Y-m-d', $ts - ($dow - 1) * 86400);
    }

    public static function isNextWeek(string $a, string $b): bool
    {
        return (strtotime($b . ' UTC') - strtotime($a . ' UTC')) === 7 * 86400;
    }

    /** Returns YYYY-MM or null. Accepts 2026-09, 2026-09-01, Sep-26, Sep 2026, September 2026, 09/2026, 1/9/2026, 9/1/2026. */
    public static function parseMonth(string $v): ?string
    {
        $v = trim($v, " \t\"'");
        if ($v === '') {
            return null;
        }
        $y = $m = null;
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})(?:[-\/.](\d{1,2}))?(?:[ T].*)?$/', $v, $x)) {
            [$y, $m] = [(int) $x[1], (int) $x[2]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $v, $x)) {
            [$y, $m] = [(int) $x[2], (int) $x[1]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})$/', $v, $x)) {
            // A month's data is dated the 1st, so whichever part is 1 is the day
            $a = (int) $x[1];
            $b = (int) $x[2];
            $y = (int) $x[3];
            if ($a === 1 && $b >= 1 && $b <= 12) {
                $m = $b;            // 01/09/2026 (day/month)
            } elseif ($b === 1 && $a >= 1 && $a <= 12) {
                $m = $a;            // 9/1/2026 (month/day)
            }
        } elseif (preg_match('/^([A-Za-z]{3,9})[\s\-\/\',.]+(\d{2}|\d{4})$/', $v, $x)) {
            $m = static::monthFromName($x[1]);
            $y = (int) $x[2];
        } elseif (preg_match('/^(\d{2}|\d{4})[\s\-\/]+([A-Za-z]{3,9})$/', $v, $x)) {
            $m = static::monthFromName($x[2]);
            $y = (int) $x[1];
        }
        if ($y !== null && $y < 100) {
            $y += 2000;
        }
        if (!$y || !$m || $m < 1 || $m > 12 || $y < 1990 || $y > 2100) {
            return null;
        }
        return sprintf('%04d-%02d', $y, $m);
    }

    protected static function monthFromName(string $name): ?int
    {
        $i = array_search(strtolower(substr($name, 0, 3)), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
        return $i === false ? null : $i + 1;
    }

    public static function parseNumber(string $v, bool $decimalComma = false): ?float
    {
        $v = trim($v);
        if ($decimalComma) {
            $v = str_replace(['.', ','], ['', '.'], $v); // 1.234,56 -> 1234.56
        }
        $v = str_replace([',', '%', '$', ' ', "\u{00A0}"], '', $v);
        if (preg_match('/^\((.*)\)$/', $v, $x)) {
            $v = '-' . $x[1]; // (2.3) means -2.3
        }
        $v = str_replace(['−', '–'], '-', $v);
        return is_numeric($v) ? (float) $v : null;
    }

    protected static function decimalsOf(string $raw): int
    {
        $raw = str_replace([',', '$', ' '], '', $raw);
        if (is_numeric($raw)) {
            $raw = rtrim(rtrim(number_format((float) $raw, 6, '.', ''), '0'), '.'); // ignore float noise
        }
        return str_contains($raw, '.') ? strlen(rtrim(substr($raw, strpos($raw, '.') + 1), '0')) : 0;
    }

    public static function isNextMonth(string $a, string $b): bool
    {
        [$ya, $ma] = array_map('intval', explode('-', $a));
        [$yb, $mb] = array_map('intval', explode('-', $b));
        return ($yb * 12 + $mb) - ($ya * 12 + $ma) === 1;
    }

    protected static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
