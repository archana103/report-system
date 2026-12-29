<?php

namespace App\Services;

/**
 * Reads ONE product from the "Epignosis Capacity Atlas - Upload Format" workbook and checks it.
 * The admin form turns each sheet into CSV text in the browser (as for Arena and Price Tracker),
 * so this class only reads CSV. Header names are matched loosely; column order does not matter.
 *
 * Sheets: Products, Plants (required), Capacity (required), Projects. "Read me" and "Lists" are ignored.
 * Errors stop the upload; warnings are shown after saving.
 */
class CapacityFileParser
{
    public const MAX_ERRORS = 30;
    public const MAX_WARNINGS = 25;

    protected const PRODUCT = '/product\s*(code|id)|^code$/';

    /** Product codes in the workbook (Products sheet, else Plants). */
    public static function productCodes(array $sheets): array
    {
        $codes = [];
        foreach (['products', 'plants'] as $k) {
            [$rows, $cols] = static::table($sheets[$k] ?? '', ['code' => self::PRODUCT]);
            foreach ($rows as $r) {
                $c = trim($r[$cols['code']] ?? '');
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

    /**
     * @param  array  $sheets  CSV text per sheet: products, plants, capacity, projects
     * @param  int|null  $lastActual  last actual year from the form (else the file's)
     */
    public static function parse(array $sheets, string $productCode, ?int $lastActual = null): array
    {
        $out = ['product' => [], 'plants' => [], 'values' => [], 'projects' => [], 'years' => [],
            'value_rows' => 0, 'errors' => [], 'warnings' => []];
        $code = strtoupper(trim($productCode));
        $err = function (string $m) use (&$out) {
            if (count($out['errors']) < self::MAX_ERRORS) {
                $out['errors'][] = $m;
            }
        };
        $warnCounts = [];
        $warn = function (string $key, string $m) use (&$out, &$warnCounts) {
            $warnCounts[$key] = ($warnCounts[$key] ?? 0) + 1;
            if ($warnCounts[$key] <= 3 && count($out['warnings']) < self::MAX_WARNINGS) {
                $out['warnings'][] = $m;
            }
        };
        $mine = fn ($v) => strtoupper(trim((string) $v)) === $code;
        $in = function (string $value, array $allowed): ?string {
            foreach ($allowed as $a) {
                if (strcasecmp(trim($value), $a) === 0) {
                    return $a;
                }
            }
            return null;
        };
        $P = \App\Models\CapacityProduct::class;

        if ($code === '') {
            $out['errors'][] = 'Choose which product in the file to upload.';
            return $out;
        }

        // ---- Products (details, optional) ---------------------------------------
        [$rows, $cols] = static::table($sheets['products'] ?? '', [
            'code' => self::PRODUCT, 'name' => '/product\s*name|^name$/', 'vertical' => '/vertical|sector|industry/',
            'unit' => '/unit/', 'last' => '/last\s*actual|actual\s*year/', 'summary' => '/summary|description/', 'hs' => '/hs/',
        ]);
        foreach ($rows as $r) {
            if (isset($cols['code']) && $mine($r[$cols['code']] ?? '')) {
                foreach (['name', 'vertical', 'unit', 'summary', 'hs'] as $k) {
                    $out['product'][$k] = isset($cols[$k]) ? trim($r[$cols[$k]] ?? '') : '';
                }
                $out['product']['last_actual_year'] = isset($cols['last']) ? static::year($r[$cols['last']] ?? '') : null;
                break;
            }
        }
        if (!$out['product']) {
            $warn('product', "Products: no row for $productCode, so the product details were not read from the file. Fill them in on the form.");
        } elseif (($v = $out['product']['vertical'] ?? '') !== '' && !$in($v, $P::$verticals)) {
            $warn('vertical', "Products: vertical \"$v\" is not in the Lists sheet. It is saved as written.");
        }
        $lastActual ??= $out['product']['last_actual_year'] ?? null;

        // ---- Plants (required) -----------------------------------------------------
        [$rows, $cols, $hdr] = static::table($sheets['plants'] ?? '', [
            'code' => self::PRODUCT, 'plant' => '/plant\s*(id|code)/', 'name' => '/plant\s*name|^name$|^site/',
            'group' => '/group|tier/', 'company' => '/company|owner|operator/', 'country' => '/country/', 'city' => '/city|town|location/',
            'lat' => '/^lat/', 'lon' => '/^lon|^lng/', 'status' => '/status/', 'start' => '/start|commission/',
            'tech' => '/process|technolog/', 'notes' => '/note|comment|source/',
        ]);
        $need = ['code' => 'Product Code', 'plant' => 'Plant ID', 'name' => 'Plant Name', 'company' => 'Company', 'group' => 'Company Group',
            'country' => 'Country', 'lat' => 'Latitude', 'lon' => 'Longitude', 'status' => 'Status'];
        $missing = array_values(array_diff_key($need, $cols));
        if ($missing) {
            $out['errors'][] = 'Plants: could not find the column' . (count($missing) > 1 ? 's ' : ' ') . implode(', ', $missing) . '. Use the headers of the upload format.';
            return $out;
        }
        $plants = [];
        $rejected = []; // plants with an error: their Capacity and Projects rows are skipped without more errors
        foreach ($rows as $n => $r) {
            if (!$mine($r[$cols['code']] ?? '')) {
                continue;
            }
            $row = $n + $hdr + 2; // spreadsheet row number
            $get = fn ($k) => isset($cols[$k]) ? trim((string) ($r[$cols[$k]] ?? '')) : '';
            $id = $get('plant');
            $label = $id !== '' ? $id : "row $row";
            if ($id === '') { $err("Plants row $row: Plant ID is empty."); continue; }
            if (isset($plants[strtoupper($id)])) { $err("Plants row $row: Plant ID $id is used twice (also row {$plants[strtoupper($id)]['row']})."); continue; }
            $name = $get('name');
            $company = $get('company');
            $group = $in($get('group'), $P::$groups);
            $countryRaw = $get('country');
            $lat = static::num($get('lat'));
            $lon = static::num($get('lon'));
            $status = $in($get('status'), $P::$plantStatuses);
            $startRaw = $get('start');
            $start = $startRaw === '' ? null : static::year($startRaw);
            $bad = false;
            foreach ([[$name, 'Plant Name'], [$company, 'Company'], [$countryRaw, 'Country']] as [$v, $what]) {
                if ($v === '') { $err("Plants row $row ($label): $what is empty."); $bad = true; }
            }
            if ($group === null) { $err("Plants row $row ($label): Company Group must be Global, Regional or Local."); $bad = true; }
            if ($status === null) { $err("Plants row $row ($label): Status must be one of " . implode(', ', $P::$plantStatuses) . '.'); $bad = true; }
            if ($lat === null || $lat < -90 || $lat > 90) { $err("Plants row $row ($label): Latitude must be a number from -90 to 90."); $bad = true; }
            if ($lon === null || $lon < -180 || $lon > 180) { $err("Plants row $row ($label): Longitude must be a number from -180 to 180."); $bad = true; }
            if ($startRaw !== '' && $start === null) { $err("Plants row $row ($label): Start Year \"$startRaw\" is not a year."); $bad = true; }
            if ($bad) {
                $rejected[strtoupper($id)] = true;
                continue;
            }
            if (abs($lat) < 0.001 && abs($lon) < 0.001) {
                $warn('zero', "Plants row $row ($label): latitude and longitude are both 0, so the plant is drawn off the coast of Africa.");
            }
            $country = CapacityRegions::canonical($countryRaw);
            if ($country === null) {
                $warn('country', "Plants row $row ($label): country \"$countryRaw\" is not recognised, so it is grouped under region \"Other\".");
                $country = $countryRaw;
            }
            $plants[strtoupper($id)] = [
                'row' => $row, 'plant_code' => mb_substr($id, 0, 40), 'name' => mb_substr($name, 0, 150), 'company' => mb_substr($company, 0, 150),
                'company_group' => $group, 'country' => mb_substr($country, 0, 100), 'region' => CapacityRegions::of($country),
                'city' => mb_substr($get('city'), 0, 100) ?: null, 'latitude' => round($lat, 5), 'longitude' => round($lon, 5),
                'status' => $status, 'start_year' => $start, 'technology' => mb_substr($get('tech'), 0, 150) ?: null,
                'notes' => mb_substr($get('notes'), 0, 1000) ?: null,
            ];
        }
        if (!$plants && !$out['errors']) {
            $out['errors'][] = "Plants: no rows for product $productCode.";
            return $out;
        }

        // ---- Capacity (required) ---------------------------------------------------
        [$rows, $cols, $hdr] = static::table($sheets['capacity'] ?? '', [
            'code' => self::PRODUCT, 'plant' => '/plant\s*(id|code)/', 'year' => '/year/', 'capacity' => '/capacity/',
            'production' => '/production|output/', 'note' => '/note|comment/',
        ]);
        $missing = array_values(array_diff_key(['code' => 'Product Code', 'plant' => 'Plant ID', 'year' => 'Year', 'capacity' => 'Capacity'], $cols));
        if ($missing) {
            $err('Capacity: could not find the column' . (count($missing) > 1 ? 's ' : ' ') . implode(', ', $missing) . '.');
            return $out;
        }
        $values = [];
        $years = [];
        foreach ($rows as $n => $r) {
            if (!$mine($r[$cols['code']] ?? '')) {
                continue;
            }
            $row = $n + $hdr + 2;
            $id = strtoupper(trim($r[$cols['plant']] ?? ''));
            $yRaw = trim($r[$cols['year']] ?? '');
            $year = static::year($yRaw);
            $cap = static::num($r[$cols['capacity']] ?? '');
            $prodRaw = isset($cols['production']) ? trim($r[$cols['production']] ?? '') : '';
            $prod = $prodRaw === '' ? null : static::num($prodRaw);
            if ($id === '') { $err("Capacity row $row: Plant ID is empty."); continue; }
            if (isset($rejected[$id])) { continue; }
            if (!isset($plants[$id])) { $err("Capacity row $row: Plant ID $id is not in the Plants sheet for $productCode."); continue; }
            if ($year === null) { $err("Capacity row $row ($id): year \"$yRaw\" is not valid."); continue; }
            if ($cap === null || $cap < 0) { $err("Capacity row $row ($id, $year): Capacity must be a number of 0 or more."); continue; }
            if ($prodRaw !== '' && ($prod === null || $prod < 0)) { $err("Capacity row $row ($id, $year): Production must be a number of 0 or more, or empty."); continue; }
            if ($prod !== null && $prod > $cap * 1.0005 + 0.001) { $err("Capacity row $row ($id, $year): production ($prod) is more than capacity ($cap)."); continue; }
            if (isset($values[$id][$year])) { $err("Capacity row $row: $id has two rows for $year."); continue; }
            $values[$id][$year] = ['capacity' => round($cap, 3), 'production' => $prod === null ? null : round($prod, 3),
                'note' => isset($cols['note']) ? (mb_substr(trim($r[$cols['note']] ?? ''), 0, 255) ?: null) : null];
            $years[$year] = true;
            $out['value_rows']++;
        }
        if (!$out['value_rows'] && !$out['errors']) {
            $err("Capacity: no rows for product $productCode.");
        }
        $years = array_keys($years);
        sort($years);

        // ---- Projects (optional) ----------------------------------------------------
        [$rows, $cols, $hdr] = static::table($sheets['projects'] ?? '', [
            'code' => self::PRODUCT, 'plant' => '/plant\s*(id|code)/', 'year' => '/year/', 'type' => '/type/',
            'change' => '/change|capacity/', 'status' => '/status/', 'note' => '/note|comment/',
        ]);
        $projects = [];
        if ($rows && isset($cols['code'], $cols['plant'], $cols['year'], $cols['type'], $cols['change'], $cols['status'])) {
            foreach ($rows as $n => $r) {
                if (!$mine($r[$cols['code']] ?? '')) {
                    continue;
                }
                $row = $n + $hdr + 2;
                $id = strtoupper(trim($r[$cols['plant']] ?? ''));
                $year = static::year($r[$cols['year']] ?? '');
                $type = $in($r[$cols['type']] ?? '', $P::$projectTypes);
                $change = static::num($r[$cols['change']] ?? '');
                $status = $in($r[$cols['status']] ?? '', $P::$projectStatuses);
                if (isset($rejected[$id])) { continue; }
                if (!isset($plants[$id])) { $err("Projects row $row: Plant ID " . ($id ?: '(empty)') . " is not in the Plants sheet for $productCode."); continue; }
                if ($year === null) { $err("Projects row $row ($id): year is not valid."); continue; }
                if ($type === null) { $err("Projects row $row ($id): Project Type must be one of " . implode(', ', $P::$projectTypes) . '.'); continue; }
                if ($change === null) { $err("Projects row $row ($id): Capacity Change must be a number (negative for a closure)."); continue; }
                if ($status === null) { $err("Projects row $row ($id): Project Status must be one of " . implode(', ', $P::$projectStatuses) . '.'); continue; }
                if ($type === 'Closure' && $change > 0) {
                    $warn('closure', "Projects row $row ($id): a closure adds capacity ($change). It is saved as " . (-$change) . '.');
                    $change = -$change;
                }
                $projects[] = ['plant' => $id, 'year' => $year, 'project_type' => $type, 'capacity_change' => round($change, 3),
                    'project_status' => $status, 'note' => isset($cols['note']) ? (mb_substr(trim($r[$cols['note']] ?? ''), 0, 500) ?: null) : null];
            }
        } elseif (trim($sheets['projects'] ?? '') !== '' && $rows) {
            $warn('projects', 'Projects: the header row was not recognised, so this sheet was skipped.');
        }

        if ($out['errors']) {
            return $out;
        }

        // ---- checks that do not stop the upload ------------------------------------
        if (count($years) < 2) {
            $warn('years', 'Capacity: only one year of data, so the charts over time will be empty.');
        }
        if ($lastActual === null) {
            $warn('last', 'Last Actual Year is not set, so no year is marked as a forecast.');
        } elseif ($years && ($lastActual < $years[0] || $lastActual > end($years))) {
            $warn('last', "Last Actual Year $lastActual is outside the years in the Capacity sheet ({$years[0]}–" . end($years) . ').');
        }
        foreach ($plants as $id => $p) {
            $v = $values[$id] ?? [];
            if (!$v) {
                $warn('novalues', "Plant {$p['plant_code']} ({$p['name']}) has no rows in the Capacity sheet; it is shown on the map without figures.");
                continue;
            }
            if (count($v) < count($years)) {
                $warn('gaps', "Plant {$p['plant_code']} has rows for " . count($v) . ' of ' . count($years) . ' years; missing years count as 0.');
            }
            if ($p['start_year']) {
                foreach ($v as $y => $x) {
                    if ($y < $p['start_year'] && $x['capacity'] > 0) {
                        $warn('prestart', "Plant {$p['plant_code']}: capacity in $y, before its start year {$p['start_year']}.");
                        break;
                    }
                }
            }
            if ($lastActual && $p['status'] === 'Closed' && ($v[$lastActual]['capacity'] ?? 0) > 0) {
                $warn('closed', "Plant {$p['plant_code']} is Closed but has capacity in $lastActual.");
            }
            if ($lastActual && $p['status'] === 'Operating' && $p['start_year'] && $p['start_year'] > $lastActual) {
                $warn('opfuture', "Plant {$p['plant_code']} is Operating but starts in {$p['start_year']}, after the last actual year $lastActual.");
            }
        }
        foreach ($projects as $pr) {
            if ($lastActual && $pr['project_status'] === 'Completed' && $pr['year'] > $lastActual) {
                $warn('donefuture', "Project at {$pr['plant']} ({$pr['project_type']}, {$pr['year']}) is Completed but its year is after the last actual year $lastActual.");
            }
        }
        $labels = ['zero' => 'plants at 0, 0', 'country' => 'unrecognised countries', 'closure' => 'closures with a positive change',
            'novalues' => 'plants without capacity rows', 'gaps' => 'plants with missing years', 'prestart' => 'plants with capacity before their start year',
            'closed' => 'closed plants with capacity', 'opfuture' => 'operating plants that start after the last actual year',
            'donefuture' => 'completed projects dated after the last actual year'];
        foreach ($warnCounts as $k => $c) {
            if ($c > 3) {
                $out['warnings'][] = '… and ' . ($c - 3) . ' more ' . ($labels[$k] ?? 'warnings like these') . '.';
            }
        }

        $out['plants'] = $plants;
        $out['values'] = $values;
        $out['projects'] = $projects;
        $out['years'] = $years;
        $out['last_actual_year'] = $lastActual;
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
            $cells = array_map(fn ($c) => trim(str_replace('*', '', strtolower(trim($c)))), str_getcsv($line, $delim, '"', ''));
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
            return $y >= 1900 && $y <= 2100 ? $y : null;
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
        $v = preg_replace('/[,\s]/', '', $v);
        $v = str_replace('−', '-', $v);
        $v = preg_replace('/^\((.*)\)$/', '-$1', $v);
        return is_numeric($v) ? (float) $v : null;
    }
}
