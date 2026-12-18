<?php

namespace App\Services;

use App\Models\TradeDataImport;
use App\Models\TradeDataset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Saves a parsed Trade Data workbook into one dataset.
 * A new upload REPLACES all of the dataset's rows (the workbook is a full export),
 * so a re-upload never leaves old shipments or months behind.
 */
class TradeDataImportService
{
    protected const CHUNK = 500;

    /** @param array $parsed Result of TradeDataFileParser::parse() with no errors */
    public function import(TradeDataset $dataset, array $parsed, ?UploadedFile $file, ?int $userId): TradeDataImport
    {
        $originalName = $file ? $file->getClientOriginalName() : 'trade-data.xlsx';
        $storagePath = $file ? $this->storeOnS3($dataset, $file) : '';

        return DB::transaction(function () use ($dataset, $parsed, $originalName, $storagePath, $userId) {
            $dataset->monthlyValues()->delete();
            $dataset->partnerValues()->delete();
            $dataset->shipments()->delete();

            $id = $dataset->id;
            $add = fn (array $rows) => array_map(fn ($r) => ['trade_dataset_id' => $id] + $r, $rows);
            foreach (array_chunk($add($parsed['monthly']), self::CHUNK) as $chunk) {
                DB::table('trade_monthly_values')->insert($chunk);
            }
            foreach (array_chunk($add($parsed['partner']), self::CHUNK) as $chunk) {
                DB::table('trade_partner_values')->insert($chunk);
            }
            foreach (array_chunk($add($parsed['shipments']), self::CHUNK) as $chunk) {
                DB::table('trade_shipments')->insert($chunk);
            }

            $hsCodes = array_values(array_unique(array_column($parsed['monthly'], 'hs_code')));
            // Keep only open HS lines that still exist; pick defaults when none are set
            $open = array_values(array_intersect(array_map('strval', $dataset->open_hs_codes ?? []), array_map('strval', $hsCodes)));
            if (!$open) {
                $open = static::defaultOpenHs($parsed['monthly'], $dataset->open_percent ?: 20);
            }

            $dataset->fill([
                'open_hs_codes' => $open,
                'partner_period_label' => $parsed['partner_period_label'] ?? $dataset->partner_period_label,
                'meta' => $parsed['meta'] ?: $dataset->meta,
                'stats' => static::stats($parsed),
            ])->save();

            return TradeDataImport::create([
                'trade_dataset_id' => $id,
                'original_filename' => mb_substr($originalName, 0, 255),
                'storage_path' => $storagePath,
                'status' => 'imported',
                'monthly_rows' => count($parsed['monthly']),
                'partner_rows' => count($parsed['partner']),
                'shipment_rows' => count($parsed['shipments']),
                'uploaded_by' => $userId,
            ]);
        });
    }

    public const DISK = 's3';

    /** Set when the last upload's file could not be saved to S3 (the data is still imported). */
    public ?string $storeError = null;

    /**
     * Saves the uploaded workbook to S3, e.g.
     * trade-data-imports/12/2026-12-18_164812-trade-data-export-sample.xlsx
     * Returns the S3 path, or '' if it could not be saved.
     */
    protected function storeOnS3(TradeDataset $dataset, UploadedFile $file): string
    {
        $this->storeError = null;
        $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        $base = \Illuminate\Support\Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'trade-data';
        $name = now()->format('Y-m-d_His') . '-' . substr($base, 0, 80) . '.' . $ext;
        try {
            $path = $file->storeAs('trade-data-imports/' . $dataset->id, $name, self::DISK);
            if ($path) {
                return $path;
            }
            $this->storeError = 'S3 did not accept the file.';
        } catch (\Throwable $e) {
            $this->storeError = $e->getMessage();
        }
        Log::warning('Trade data file could not be saved to S3: ' . $this->storeError);
        return '';
    }

    /** Counts and month range shown in admin and on the website. */
    public static function stats(array $parsed): array
    {
        $months = array_unique(array_column($parsed['monthly'], 'month'));
        sort($months);
        $partners = array_unique(array_merge(
            array_column($parsed['partner'], 'partner_country'),
            array_filter(array_column($parsed['shipments'], 'partner_country'))
        ));
        $dates = array_column($parsed['shipments'], 'shipment_date');

        return [
            'hs_lines' => count(array_unique(array_column($parsed['monthly'], 'hs_code'))),
            'months' => count($months),
            'month_from' => $months ? substr(reset($months), 0, 7) : null,
            'month_to' => $months ? substr(end($months), 0, 7) : null,
            'partners' => count($partners),
            'shipments' => count($parsed['shipments']),
            'shipment_from' => $dates ? min($dates) : null,
            'shipment_to' => $dates ? max($dates) : null,
            'flows' => array_values(array_unique(array_column($parsed['monthly'], 'flow'))),
        ];
    }

    /**
     * Default HS lines shown in full: the open share of lines (at least one),
     * taking the smaller lines so the biggest stay behind the form.
     */
    public static function defaultOpenHs(array $monthly, int $percent): array
    {
        $totals = [];
        foreach ($monthly as $r) {
            $totals[$r['hs_code']] = ($totals[$r['hs_code']] ?? 0) + $r['value_usd'];
        }
        if (!$totals) {
            return [];
        }
        asort($totals);
        $n = max(1, (int) round(count($totals) * $percent / 100));
        // array keys that look like numbers become integers in PHP: keep HS codes as text
        return array_map('strval', array_slice(array_keys($totals), 0, $n));
    }
}
