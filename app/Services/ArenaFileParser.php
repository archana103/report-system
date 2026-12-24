<?php

namespace App\Services;

/**
 * Reads ONE market from the "Epignosis Arena - Upload Format" workbook and checks it.
 * The admin form turns each sheet into CSV text in the browser (as for Price Tracker),
 * so this class only reads CSV. Header names are matched loosely; column order does not matter.
 *
 * Sheets: Markets, Market Size, Company Shares (required), Entries & Exits,
 *         Price & Imports, Score Settings. "Read Me" and "Checks" are ignored.
 * No Laravel dependencies, so it can be tested on its own.
 */
class ArenaFileParser
{
    public const MAX_ERRORS = 30;
    public const GROUPS = ['global leader' => 'Global leader', 'global' => 'Global', 'regional' => 'Regional', 'local' => 'Local', 'others' => 'Others', 'other' => 'Others'];

    /** Market IDs listed in the workbook (Markets sheet, else Company Shares). */
    public static function marketCodes(array $sheets): array
    {
        $codes = [];
        foreach (['markets', 'shares'] as $k) {
            [$rows, $cols] = static::table($sheets[$k] ?? '', ['id' => '/market\s*id|^id$|market\s*code/']);
            foreach ($rows as $r) {
                $c = trim($r[$cols['id']] ?? '');
                if ($c !== '') {
                    $codes[strtoupper($c)] = $c;
                }
            }
            if ($codes) {
                break;
            }
        }
        return array_values($codes);
    }

    public static function parse(array $sheets, string $marketCode): array
    {
        $out = ['market' => [], 'years' => [], 'companies' => [], 'events' => [], 'signals' => [], 'sizes' => [],
            'weights' => null, 'scales' => null, 'share_rows' => 0, 'errors' => [], 'warnings' => []];
        $code = strtoupper(trim($marketCode));
        $err = function (string $m) use (&$out) {
            if (count($out['errors']) < self::MAX_ERRORS) {
                $out['errors'][] = $m;
            }
        };
        $mine = fn ($v) => strtoupper(trim((string) $v)) === $code;

        if ($code === '') {
            $out['errors'][] = 'Choose which market in the file to upload.';
            return $out;
        }

        // ---- Markets (details, optional) ------------------------------------
        [$rows, $cols] = static::table($sheets['markets'] ?? '', [
            'id' => '/market\s*id|^id$|market\s*code/', 'name' => '/market\s*name|^name$/', 'category' => '/category/',
            'geography' => '/geograph|country|region/', 'unit' => '/unit/',
        ]);
        foreach ($rows as $r) {
            if (isset($cols['id']) && $mine($r[$cols['id']] ?? '')) {
                foreach (['name', 'category', 'geography', 'unit'] as $k) {
                    $out['market'][$k] = isset($cols[$k]) ? trim($r[$cols[$k]] ?? '') : '';
                }
                break;
            }
        }

        // ---- Company Shares (required) ----------------------------------------
        [$rows, $cols, $hdr] = static::table($sheets['shares'] ?? '', [
            'id' => '/market\s*id|^id$|market\s*code/', 'year' => '/year/', 'company' => '/company|player|name/',
            'group' => '/group|type|tier/', 'hq' => '/hq|head|country/', 'share' => '/share|%/',
        ]);
        if (!isset($cols['id'], $cols['year'], $cols['company'], $cols['share'])) {
            $out['errors'][] = 'Company Shares: could not find the header row. It must contain Market ID, Year, Company, Group and Share (%).';
            return $out;
        }
        $companies = [];
        $seen = [];
        $totals = [];
        foreach ($rows as $n => $r) {
            if (!$mine($r[$cols['id']] ?? '')) {
                continue;
            }
            $row = $n + $hdr + 2; // spreadsheet row number
            $year = static::year($r[$cols['year']] ?? '');
            $company = trim($r[$cols['company']] ?? '');
            $groupRaw = strtolower(trim($r[$cols['group']] ?? ''));
            $group = self::GROUPS[$groupRaw] ?? null;
            $share = static::num($r[$cols['share']] ?? '');
            if ($year === null) { $err("Company Shares row $row: year \"" . ($r[$cols['year']] ?? '') . '" is not valid.'); continue; }
            if ($company === '') { $err("Company Shares row $row: company name is empty."); continue; }
            if ($group === null) { $err("Company Shares row $row ($company): group must be Global leader, Global, Regional, Local or Others."); continue; }
            if ($share === null || $share < 0 || $share > 100) { $err("Company Shares row $row ($company, $year): share must be a number from 0 to 100."); continue; }
            $key = mb_strtolower($company);
            if (isset($seen["$key|$year"])) { $err("Company Shares row $row: $company appears twice in $year (also row {$seen["$key|$year"]})."); continue; }
            $seen["$key|$year"] = $row;
            $companies[$key] ??= ['company' => $company, 'group' => $group, 'hq' => '', 'shares' => []];
            if ($companies[$key]['group'] !== $group) {
                $out['warnings'][] = "$company is \"{$companies[$key]['group']}\" in one year and \"$group\" in another; \"$group\" ($year) is used.";
            }
            $companies[$key]['group'] = $group;
            if (isset($cols['hq']) && trim($r[$cols['hq']] ?? '') !== '') {
                $companies[$key]['hq'] = mb_substr(trim($r[$cols['hq']]), 0, 100);
            }
            $companies[$key]['shares'][$year] = round($share, 2);
            $totals[$year] = ($totals[$year] ?? 0) + $share;
            $out['share_rows']++;
        }
        if (!$out['share_rows'] && !$out['errors']) {
            $out['errors'][] = "Company Shares: no rows for market $marketCode.";
            return $out;
        }
        $years = array_keys($totals);
        sort($years);
        if (count($years) < 2 && !$out['errors']) {
            $err('Company Shares: at least two years are needed to show share shifts.');
        }
        foreach ($years as $y) {
            if (abs($totals[$y] - 100) > 0.5) {
                $err(sprintf('Company Shares: shares for %d add up to %.1f%%. They must add up to 100 (add an "Others" row for everyone not named).', $y, $totals[$y]));
            }
            $named = count(array_filter($companies, fn ($c) => $c['group'] !== 'Others' && ($c['shares'][$y] ?? 0) > 0));
            if ($named < 3) {
                $err("Company Shares: $y has $named named companies; at least 3 are needed.");
            }
        }
        for ($i = 1; $i < count($years); $i++) {
            if ($years[$i] !== $years[$i - 1] + 1) {
                $out['warnings'][] = "Years {$years[$i - 1]} and {$years[$i]} are not next to each other; share volatility compares them directly.";
            }
        }
        foreach ($companies as &$c) {
            foreach ($years as $y) {
                $c['shares'][$y] ??= 0.0; // not listed in a year = 0 (not entered yet, or exited)
            }
            ksort($c['shares']);
        }
        unset($c);
        $out['years'] = $years;
        $out['companies'] = array_values($companies);

        // ---- Market Size (optional) ----------------------------------------------
        [$rows, $cols] = static::table($sheets['sizes'] ?? '', ['id' => '/market\s*id|^id$|market\s*code/', 'year' => '/year/', 'size' => '/size|value|usd/']);
        if (isset($cols['id'], $cols['year'], $cols['size'])) {
            foreach ($rows as $r) {
                if (!$mine($r[$cols['id']] ?? '')) continue;
                $y = static::year($r[$cols['year']] ?? '');
                $v = static::num($r[$cols['size']] ?? '');
                if ($y !== null && $v !== null && $v >= 0) {
                    $out['sizes'][$y] = round($v, 2);
                }
            }
        }
        $missing = array_diff($years, array_keys($out['sizes']));
        if ($years && $missing) {
            $out['warnings'][] = 'Market Size: no size for ' . implode(', ', $missing) . '.';
        }

        // ---- Entries & Exits (optional) ------------------------------------------
        [$rows, $cols] = static::table($sheets['events'] ?? '', ['id' => '/market\s*id|^id$|market\s*code/', 'year' => '/year/', 'company' => '/company|player/', 'event' => '/event|type/', 'note' => '/note|detail|comment/']);
        if (isset($cols['id'], $cols['year'], $cols['company'], $cols['event'])) {
            foreach ($rows as $r) {
                if (!$mine($r[$cols['id']] ?? '')) continue;
                $y = static::year($r[$cols['year']] ?? '');
                $ev = ucfirst(strtolower(trim($r[$cols['event']] ?? '')));
                $co = trim($r[$cols['company']] ?? '');
                if ($y === null || $co === '' || !in_array($ev, ['Entry', 'Exit'], true)) {
                    $err('Entries & Exits: each row needs a year, a company and Entry or Exit (' . ($co ?: 'empty company') . ').');
                    continue;
                }
                if ($years && ($y < reset($years) || $y > end($years))) {
                    $out['warnings'][] = "Entries & Exits: $co ($y) is outside the share years and is not counted in the score.";
                }
                $out['events'][] = ['year' => $y, 'company' => mb_substr($co, 0, 150), 'event' => $ev, 'note' => isset($cols['note']) ? mb_substr(trim($r[$cols['note']] ?? ''), 0, 500) : ''];
            }
        }

        // ---- Price & Imports (optional) ------------------------------------------
        [$rows, $cols] = static::table($sheets['signals'] ?? '', ['id' => '/market\s*id|^id$|market\s*code/', 'year' => '/year/', 'price' => '/price/', 'imports' => '/import/', 'note' => '/source|note/']);
        if (isset($cols['id'], $cols['year'])) {
            foreach ($rows as $r) {
                if (!$mine($r[$cols['id']] ?? '')) continue;
                $y = static::year($r[$cols['year']] ?? '');
                if ($y === null) continue;
                $p = isset($cols['price']) ? static::num($r[$cols['price']] ?? '') : null;
                $m = isset($cols['imports']) ? static::num($r[$cols['imports']] ?? '') : null;
                if ($m !== null && ($m < 0 || $m > 100)) {
                    $err("Price & Imports: import share for $y must be from 0 to 100.");
                    continue;
                }
                $out['signals'][$y] = ['price_change' => $p === null ? null : round($p, 2), 'import_share' => $m === null ? null : round($m, 2),
                    'note' => isset($cols['note']) ? mb_substr(trim($r[$cols['note']] ?? ''), 0, 255) : ''];
            }
        }
        $noPrice = array_filter($years, fn ($y) => ($out['signals'][$y]['price_change'] ?? null) === null);
        if ($years && count($noPrice) === count($years)) {
            $out['warnings'][] = 'Price & Imports: no price changes for this market, so price pressure is left out of the score.';
        }

        // ---- Score Settings (optional: pre-fills the form) ------------------------
        [$rows, $cols] = static::table($sheets['settings'] ?? '', ['component' => '/component/', 'weight' => '/weight/', 'scale' => '/full|scale/']);
        if (isset($cols['component'], $cols['weight'])) {
            $map = ['dominan' => 'dominance', 'volatil' => 'volatility', 'entr' => 'churn', 'exit' => 'churn', 'price' => 'price', 'import' => 'imports'];
            foreach ($rows as $r) {
                $name = strtolower($r[$cols['component']] ?? '');
                foreach ($map as $needle => $key) {
                    if (str_contains($name, $needle)) {
                        $w = static::num($r[$cols['weight']] ?? '');
                        $s = isset($cols['scale']) ? static::num($r[$cols['scale']] ?? '') : null;
                        if ($w !== null) $out['weights'][$key] = $w;
                        if ($s !== null && $s > 0) $out['scales'][$key] = $s;
                        break;
                    }
                }
            }
        }
        return $out;
    }

    // ---- helpers ------------------------------------------------------------

    /** Rows under the header (first of the first 10 rows matching at least two patterns), column map and header index. */
    protected static function table(string $csv, array $patterns): array
    {
        $csv = trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv));
        if ($csv === '') {
            return [[], [], 0];
        }
        $lines = preg_split('/\r\n|\r|\n/', $csv);
        $delim = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        foreach (array_slice($lines, 0, 10, true) as $i => $line) {
            $cells = array_map(fn ($c) => strtolower(trim($c)), str_getcsv($line, $delim, '"', ''));
            $cols = [];
            foreach ($cells as $idx => $name) {
                if ($name === '') continue;
                foreach ($patterns as $key => $re) {
                    if (!isset($cols[$key]) && preg_match($re, $name)) {
                        $cols[$key] = $idx;
                        break;
                    }
                }
            }
            if (count($cols) >= min(2, count($patterns))) {
                $rows = [];
                foreach (array_slice($lines, $i + 1) as $l) {
                    if (trim(str_replace([$delim, '"'], '', $l)) === '') {
                        $rows[] = [];
                        continue;
                    }
                    $rows[] = str_getcsv($l, $delim, '"', '');
                }
                return [$rows, $cols, $i];
            }
        }
        return [[], [], 0];
    }

    protected static function year($v): ?int
    {
        $v = trim((string) $v);
        if (preg_match('/^(\d{4})(\.0+)?$/', $v, $m)) {
            $y = (int) $m[1];
            return $y >= 1990 && $y <= 2100 ? $y : null;
        }
        if (preg_match('/^(\d{4})-\d{2}(-\d{2})?/', $v, $m)) { // a date cell: take its year
            return (int) $m[1];
        }
        return null;
    }

    protected static function num($v): ?float
    {
        $v = trim((string) $v);
        if ($v === '' || $v === '-') return null;
        $v = preg_replace('/[,\s$%]/', '', $v);
        $v = preg_replace('/^\((.*)\)$/', '-$1', $v);
        return is_numeric($v) ? (float) $v : null;
    }
}
