<?php

namespace App\Services;

/**
 * Reads the Trade Data workbook and checks every row.
 *
 * The admin form turns each sheet of the .xlsx into CSV text in the browser (same
 * approach as the price tracker), so this class only reads CSV. Header names are
 * matched loosely and column order does not matter.
 *
 * Sheets (as in "Trade Data Export - Sample.xlsx"):
 *   Monthly Trade  (required)  Month | Flow | HS code | Product | Unit | Value (USD m) | Quantity
 *   Partner Split  (optional)  Flow | HS code | Product | Partner ISO | Partner country | Value <period> (USD m)
 *   Shipments      (optional)  Record ID | Date | Flow | HS code | Product | Partner ISO | Partner country |
 *                              Indian port | Buyer ID | Supplier ID | Quantity | Unit | Unit value (USD) | Value (USD) | Mode
 *   Read Me        (optional)  label | value pairs (client, period, currency ...)
 * "HS Summary" and "Lead Fields" are ignored: the website works them out from the data.
 *
 * Values are stored in USD. A value column whose header says "USD m", "million" or "mn" is multiplied by 1,000,000.
 * No Laravel dependencies, so it can be tested on its own.
 */
class TradeDataFileParser
{
    public const MAX_ERRORS_PER_SHEET = 25;

    /** Column keys and how to recognise their headers. Checked in this order for every header cell. */
    protected const COLUMNS = [
        'implied'         => '/implied/',
        'unit_value'      => '/unit\s*(value|price)|price\s*per/',
        'partner_iso'     => '/iso|partner\s*code|country\s*code/',
        'buyer'           => '/buyer|importer|consignee/',
        'supplier'        => '/supplier|exporter|shipper/',
        'record_id'       => '/record|shipment\s*(id|no)|^id$|bill\s*(no|number)/',
        'port'            => '/port\b|port\s*of|customs\s*station/',
        'partner_country' => '/partner|country|origin|destination/',
        'month'           => '/month|period/',
        'date'            => '/date/',
        'flow'            => '/flow|trade\s*type|direction|import\s*\/\s*export/',
        'hs_code'         => '/hs\b|hs\s*code|hsn|tariff/',
        'product'         => '/product|description|commodity|goods/',
        'quantity'        => '/quantity|qty|volume/',
        'unit'            => '/^unit$|^uom$|unit\s*of\s*measure|^unit\s*\(/',
        'mode'            => '/mode|transport/',
        'value'           => '/value|amount|usd/',
    ];

    /**
     * @param array $sheets ['monthly' => csv, 'partner' => csv, 'shipments' => csv, 'readme' => csv]
     */
    public static function parse(array $sheets): array
    {
        $out = [
            'monthly' => [], 'partner' => [], 'shipments' => [], 'meta' => [], 'partner_period_label' => null,
            'errors' => [], 'warnings' => [],
        ];

        // ---- Monthly Trade (required) ------------------------------------
        $monthlyCsv = trim((string) ($sheets['monthly'] ?? ''));
        if ($monthlyCsv === '') {
            $out['errors'][] = 'Monthly Trade: this sheet is missing or empty. It is needed for the charts.';
        } else {
            static::parseMonthly($monthlyCsv, $out);
        }

        $products = [];
        foreach ($out['monthly'] as $r) {
            $products[$r['hs_code']] ??= $r['product'];
        }

        // ---- Partner Split (optional) ------------------------------------
        $partnerCsv = trim((string) ($sheets['partner'] ?? ''));
        if ($partnerCsv !== '') {
            static::parsePartner($partnerCsv, $out, $products);
        } else {
            $out['warnings'][] = 'No Partner Split sheet: the partner country charts will be empty.';
        }

        // ---- Shipments (optional) ----------------------------------------
        $shipCsv = trim((string) ($sheets['shipments'] ?? ''));
        if ($shipCsv !== '') {
            static::parseShipments($shipCsv, $out, $products);
        } else {
            $out['warnings'][] = 'No Shipments sheet: the shipment records table and port flows will be empty.';
        }

        // ---- Read Me (optional) -------------------------------------------
        $readme = trim((string) ($sheets['readme'] ?? ''));
        if ($readme !== '') {
            $out['meta'] = static::parseReadMe($readme);
        }

        return $out;
    }

    // ------------------------------------------------------------------

    protected static function parseMonthly(string $csv, array &$out): void
    {
        [$lines, $delim, $hi, $cols] = static::header($csv, ['month', 'flow', 'hs_code', 'value']);
        if ($hi === null) {
            $out['errors'][] = 'Monthly Trade: could not find the header row. It must contain Month, Flow, HS code, Product and Value (USD m).';
            return;
        }
        $scale = static::valueScale($cols['value_header']);
        $seen = [];
        $errs = 0;
        $err = function (string $m) use (&$out, &$errs) {
            if (++$errs <= self::MAX_ERRORS_PER_SHEET) {
                $out['errors'][] = 'Monthly Trade ' . $m;
            }
        };

        foreach (array_slice($lines, $hi + 1, null, true) as $i => $line) {
            $rowNo = $i + 1;
            $c = static::cells($line, $delim);
            if ($c === null) {
                continue;
            }
            $get = fn ($k) => isset($cols[$k]) ? trim($c[$cols[$k]] ?? '') : '';

            $month = static::parseMonth($get('month'));
            $flow = static::parseFlow($get('flow'));
            $hs = static::parseHs($get('hs_code'));
            $value = static::parseNumber($get('value'));
            $product = $get('product');

            if ($month === null) { $err("row $rowNo: month \"{$get('month')}\" is not valid. Use YYYY-MM, e.g. 2026-11."); continue; }
            if ($flow === null) { $err("row $rowNo: flow \"{$get('flow')}\" must be Import or Export."); continue; }
            if ($hs === null) { $err("row $rowNo: HS code \"{$get('hs_code')}\" is not valid (2 to 10 digits)."); continue; }
            if ($value === null || $value < 0) { $err("row $rowNo: value \"{$get('value')}\" must be a number of 0 or more."); continue; }
            if ($product === '') { $err("row $rowNo: product name is empty."); continue; }

            $key = "$month|$flow|$hs";
            if (isset($seen[$key])) { $err("row $rowNo: $flow of HS $hs for $month appears twice (also row {$seen[$key]})."); continue; }
            $seen[$key] = $rowNo;

            $qty = $get('quantity') === '' ? null : static::parseNumber($get('quantity'));
            $out['monthly'][] = [
                'month' => $month . '-01', 'flow' => $flow, 'hs_code' => $hs, 'product' => mb_substr($product, 0, 255),
                'unit' => mb_substr($get('unit'), 0, 20) ?: null,
                'value_usd' => round($value * $scale, 2), 'quantity' => $qty,
            ];
        }
        if ($errs > self::MAX_ERRORS_PER_SHEET) {
            $out['errors'][] = 'Monthly Trade: and ' . ($errs - self::MAX_ERRORS_PER_SHEET) . ' more errors.';
        }
        if (!$out['monthly'] && !$errs) {
            $out['errors'][] = 'Monthly Trade: no rows found under the header.';
        }
        usort($out['monthly'], fn ($a, $b) => [$a['hs_code'], $a['flow'], $a['month']] <=> [$b['hs_code'], $b['flow'], $b['month']]);

        // Months missing inside the range are allowed but worth flagging
        $months = array_unique(array_column($out['monthly'], 'month'));
        sort($months);
        if (count($months) > 1) {
            $expected = 0;
            $d = new \DateTime(reset($months));
            $end = new \DateTime(end($months));
            while ($d <= $end) { $expected++; $d->modify('+1 month'); }
            if ($expected > count($months)) {
                $out['warnings'][] = 'Monthly Trade: ' . ($expected - count($months)) . ' month(s) are missing between ' . substr(reset($months), 0, 7) . ' and ' . substr(end($months), 0, 7) . '.';
            }
        }
    }

    protected static function parsePartner(string $csv, array &$out, array $products): void
    {
        [$lines, $delim, $hi, $cols] = static::header($csv, ['flow', 'hs_code', 'value']);
        if ($hi === null || (!isset($cols['partner_country']) && !isset($cols['partner_iso']))) {
            $out['errors'][] = 'Partner Split: could not find the header row. It must contain Flow, HS code, Partner country and Value.';
            return;
        }
        $scale = static::valueScale($cols['value_header']);
        // "Value Jan–Nov 2026 (USD m)" -> "Jan–Nov 2026"
        if (preg_match('/value\s+(.+?)\s*\(/iu', $cols['value_header'], $m)) {
            $out['partner_period_label'] = mb_substr(trim($m[1]), 0, 100);
        }
        $seen = [];
        $errs = 0;
        $unknown = [];
        foreach (array_slice($lines, $hi + 1, null, true) as $i => $line) {
            $rowNo = $i + 1;
            $c = static::cells($line, $delim);
            if ($c === null) {
                continue;
            }
            $get = fn ($k) => isset($cols[$k]) ? trim($c[$cols[$k]] ?? '') : '';
            $flow = static::parseFlow($get('flow'));
            $hs = static::parseHs($get('hs_code'));
            $value = static::parseNumber($get('value'));
            $iso = strtoupper($get('partner_iso'));
            $country = $get('partner_country') ?: $iso;
            $msg = null;
            if ($flow === null) $msg = "flow \"{$get('flow')}\" must be Import or Export.";
            elseif ($hs === null) $msg = "HS code \"{$get('hs_code')}\" is not valid.";
            elseif ($country === '') $msg = 'partner country is empty.';
            elseif ($value === null || $value < 0) $msg = "value \"{$get('value')}\" must be a number of 0 or more.";
            elseif ($iso !== '' && !preg_match('/^[A-Z]{2,3}$/', $iso)) $msg = "partner ISO \"$iso\" must be a 2 or 3 letter code.";
            if ($msg) {
                if (++$errs <= self::MAX_ERRORS_PER_SHEET) $out['errors'][] = "Partner Split row $rowNo: $msg";
                continue;
            }
            $key = "$flow|$hs|" . strtolower($country);
            if (isset($seen[$key])) {
                if (++$errs <= self::MAX_ERRORS_PER_SHEET) $out['errors'][] = "Partner Split row $rowNo: $country appears twice for $flow of HS $hs (also row {$seen[$key]}).";
                continue;
            }
            $seen[$key] = $rowNo;
            if ($products && !isset($products[$hs])) {
                $unknown[$hs] = true;
            }
            $out['partner'][] = [
                'flow' => $flow, 'hs_code' => $hs,
                'product' => mb_substr($products[$hs] ?? ($get('product') ?: 'HS ' . $hs), 0, 255),
                'partner_iso' => $iso ?: null, 'partner_country' => mb_substr($country, 0, 100),
                'value_usd' => round($value * $scale, 2),
            ];
        }
        if ($errs > self::MAX_ERRORS_PER_SHEET) {
            $out['errors'][] = 'Partner Split: and ' . ($errs - self::MAX_ERRORS_PER_SHEET) . ' more errors.';
        }
        if ($unknown) {
            $out['warnings'][] = 'Partner Split: HS ' . implode(', ', array_keys($unknown)) . ' not found in Monthly Trade.';
        }
    }

    protected static function parseShipments(string $csv, array &$out, array $products): void
    {
        [$lines, $delim, $hi, $cols] = static::header($csv, ['date', 'flow', 'hs_code']);
        if ($hi === null) {
            $out['errors'][] = 'Shipments: could not find the header row. It must contain Date, Flow, HS code and Value (USD).';
            return;
        }
        $scale = isset($cols['value']) ? static::valueScale($cols['value_header']) : 1;
        $seen = [];
        $errs = 0;
        $unknown = [];
        foreach (array_slice($lines, $hi + 1, null, true) as $i => $line) {
            $rowNo = $i + 1;
            $c = static::cells($line, $delim);
            if ($c === null) {
                continue;
            }
            $get = fn ($k) => isset($cols[$k]) ? trim($c[$cols[$k]] ?? '') : '';
            $date = static::parseDate($get('date'));
            $flow = static::parseFlow($get('flow'));
            $hs = static::parseHs($get('hs_code'));
            $qty = $get('quantity') === '' ? null : static::parseNumber($get('quantity'));
            $price = $get('unit_value') === '' ? null : static::parseNumber($get('unit_value'));
            $value = $get('value') === '' ? null : static::parseNumber($get('value'));
            if ($value !== null) {
                $value *= $scale;
            } elseif ($qty !== null && $price !== null) {
                $value = $qty * $price;
            }
            $record = $get('record_id');

            $msg = null;
            if ($date === null) $msg = "date \"{$get('date')}\" is not valid. Use YYYY-MM-DD.";
            elseif ($flow === null) $msg = "flow \"{$get('flow')}\" must be Import or Export.";
            elseif ($hs === null) $msg = "HS code \"{$get('hs_code')}\" is not valid.";
            elseif ($value === null || $value < 0) $msg = 'value must be a number (or give Quantity and Unit value).';
            elseif ($record !== '' && isset($seen[$record])) $msg = "record ID $record appears twice (also row {$seen[$record]}).";
            if ($msg) {
                if (++$errs <= self::MAX_ERRORS_PER_SHEET) $out['errors'][] = "Shipments row $rowNo: $msg";
                continue;
            }
            if ($record !== '') {
                $seen[$record] = $rowNo;
            }
            if ($products && !isset($products[$hs])) {
                $unknown[$hs] = true;
            }
            $iso = strtoupper($get('partner_iso'));
            $out['shipments'][] = [
                'record_id' => mb_substr($record, 0, 50) ?: null,
                'shipment_date' => $date, 'flow' => $flow, 'hs_code' => $hs,
                'product' => mb_substr($products[$hs] ?? ($get('product') ?: 'HS ' . $hs), 0, 255),
                'partner_iso' => preg_match('/^[A-Z]{2,3}$/', $iso) ? $iso : null,
                'partner_country' => mb_substr($get('partner_country'), 0, 100) ?: null,
                'port' => mb_substr($get('port'), 0, 120) ?: null,
                'buyer' => mb_substr($get('buyer'), 0, 150) ?: null,
                'supplier' => mb_substr($get('supplier'), 0, 150) ?: null,
                'quantity' => $qty, 'unit' => mb_substr($get('unit'), 0, 20) ?: null,
                'unit_value_usd' => $price, 'value_usd' => round($value, 2),
                'mode' => mb_substr($get('mode'), 0, 20) ?: null,
            ];
        }
        if ($errs > self::MAX_ERRORS_PER_SHEET) {
            $out['errors'][] = 'Shipments: and ' . ($errs - self::MAX_ERRORS_PER_SHEET) . ' more errors.';
        }
        if ($unknown) {
            $out['warnings'][] = 'Shipments: HS ' . implode(', ', array_keys($unknown)) . ' not found in Monthly Trade.';
        }
        usort($out['shipments'], fn ($a, $b) => strcmp($b['shipment_date'], $a['shipment_date']));
    }

    /** Label | value pairs from the Read Me sheet (sheet descriptions are skipped). */
    protected static function parseReadMe(string $csv): array
    {
        $skip = ['sheet', 'shipments', 'monthly trade', 'partner split', 'hs summary', 'lead fields', 'report details'];
        $meta = [];
        foreach (preg_split('/\r\n|\r|\n/', $csv) as $line) {
            $c = str_getcsv($line, ',', '"', '');
            $k = trim($c[0] ?? '');
            $v = trim($c[1] ?? '');
            if ($k === '' || $v === '' || in_array(strtolower($k), $skip, true) || str_starts_with($v, '(')) {
                continue;
            }
            $meta[mb_substr($k, 0, 60)] = mb_substr($v, 0, 255);
            if (count($meta) >= 20) {
                break;
            }
        }
        return $meta;
    }

    // ---- helpers -------------------------------------------------------

    /**
     * Finds the header row (first of the first 10 rows that has every required column).
     * Returns [lines, delimiter, headerIndex|null, cols] where cols maps key => column index,
     * plus 'value_header' => the value column's header text.
     */
    protected static function header(string $csv, array $required): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lines = preg_split('/\r\n|\r|\n/', trim($csv));
        $delim = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';

        foreach (array_slice($lines, 0, 10, true) as $i => $line) {
            $cells = array_map(fn ($c) => strtolower(trim($c)), str_getcsv($line, $delim, '"', ''));
            $cols = [];
            foreach ($cells as $idx => $name) {
                if ($name === '') {
                    continue;
                }
                foreach (self::COLUMNS as $key => $re) {
                    if (!isset($cols[$key]) && preg_match($re, $name)) {
                        $cols[$key] = $idx;
                        if ($key === 'value') {
                            $cols['value_header'] = trim(str_getcsv($line, $delim, '"', '')[$idx] ?? '');
                        }
                        break;
                    }
                }
            }
            if (count(array_intersect_key($cols, array_flip($required))) === count($required)) {
                $cols['value_header'] ??= '';
                return [$lines, $delim, $i, $cols];
            }
        }
        return [$lines, $delim, null, []];
    }

    /** Cells of one row, or null for a blank row. */
    protected static function cells(string $line, string $delim): ?array
    {
        if (trim(str_replace([$delim, '"'], '', $line)) === '') {
            return null;
        }
        $c = str_getcsv($line, $delim, '"', '');
        // Rows such as "Total" at the end of a sheet
        if (preg_match('/^(total|grand total|sum)$/i', trim($c[0] ?? ''))) {
            return null;
        }
        return $c;
    }

    /** 1,000,000 when the header says the values are in millions. */
    public static function valueScale(string $header): float
    {
        $h = strtolower($header);
        return preg_match('/usd\s*m\b|usd\s*mn\b|\(\s*m\s*\)|million|\bmn\b|\bmln\b|\$\s*m\b/', $h) ? 1_000_000.0 : 1.0;
    }

    public static function parseFlow(string $v): ?string
    {
        $v = strtolower(trim($v));
        if (in_array($v, ['import', 'imports', 'imp', 'i', 'm'], true)) return 'Import';
        if (in_array($v, ['export', 'exports', 'exp', 'e', 'x'], true)) return 'Export';
        return null;
    }

    /** Digits only; an odd length gets its lost leading zero back (Excel drops it, e.g. 90111 -> 090111). */
    public static function parseHs(string $v): ?string
    {
        $v = preg_replace('/\.0+$/', '', trim($v));
        $v = preg_replace('/[\s.\-]/', '', $v);
        if (!preg_match('/^\d{2,10}$/', $v)) {
            return null;
        }
        if (strlen($v) % 2 === 1) {
            $v = '0' . $v;
        }
        return $v;
    }

    public static function parseMonth(string $v): ?string
    {
        $v = trim($v, " \t\"'");
        $months = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
        $y = $m = null;
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})(?:[-\/.]\d{1,2})?(?:[ T].*)?$/', $v, $x)) { $y = (int) $x[1]; $m = (int) $x[2]; }
        elseif (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $v, $x)) { $y = (int) $x[2]; $m = (int) $x[1]; }
        elseif (preg_match('/^([A-Za-z]{3,9})[\s\-\/\',.]+(\d{2}|\d{4})$/', $v, $x)) {
            $idx = array_search(strtolower(substr($x[1], 0, 3)), $months, true);
            $m = $idx === false ? null : $idx + 1;
            $y = (int) $x[2];
        }
        if ($y !== null && $y < 100) $y += 2000;
        if (!$y || !$m || $m < 1 || $m > 12 || $y < 1990 || $y > 2100) return null;
        return sprintf('%04d-%02d', $y, $m);
    }

    public static function parseDate(string $v): ?string
    {
        $v = trim($v, " \t\"'");
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[ T].*)?$/', $v, $x)) {
            [$y, $m, $d] = [(int) $x[1], (int) $x[2], (int) $x[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $v, $x)) {
            [$d, $m, $y] = [(int) $x[1], (int) $x[2], (int) $x[3]]; // dd-mm-yyyy (Indian format)
        } else {
            return null;
        }
        if ($y < 1990 || $y > 2100 || !checkdate($m, $d, $y)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    public static function parseNumber(string $v): ?float
    {
        $v = trim($v);
        if ($v === '' || $v === '-') {
            return null;
        }
        $v = preg_replace('/[,\s$₹%]/u', '', $v);
        $v = preg_replace('/^\((.*)\)$/', '-$1', $v);
        return is_numeric($v) ? (float) $v : null;
    }
}
