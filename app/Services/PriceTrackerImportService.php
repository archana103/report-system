<?php

namespace App\Services;

use App\Models\PriceTracker;
use App\Models\PriceTrackerImport;
use App\Models\PriceTrackerMonthlyPrice;
use App\Models\PriceTrackerRegionSeries;
use App\Models\PriceTrackerWeeklyPrice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Saves a parsed price file into one region series.
 * Months in the file are added or updated; months already stored but not in
 * the file are kept, so a monthly upload can contain only the new rows.
 */
class PriceTrackerImportService
{
    /**
     * @param array $parsed Result of PriceTrackerFileParser::parse() with no errors
     */
    public function import(PriceTrackerRegionSeries $series, array $parsed, ?UploadedFile $file, ?int $userId, ?array $weekly = null): PriceTrackerImport
    {
        $storagePath = '';
        $originalName = 'pasted-data.csv';
        if ($file) {
            $originalName = $file->getClientOriginalName();
            $storagePath = $file->store('price-tracker-imports/' . $series->price_tracker_id, 's3') ?: '';
        }

        $import = PriceTrackerImport::create([
            'price_tracker_region_series_id' => $series->id,
            'original_filename' => $originalName,
            'storage_path' => $storagePath,
            'status' => 'pending',
            'total_rows' => count($parsed['rows']) + count($weekly['rows'] ?? []),
            'uploaded_by' => $userId,
        ]);

        DB::transaction(function () use ($series, $parsed, $import, $weekly) {
            foreach ($parsed['rows'] as $row) {
                // whereDate keeps the match reliable on both MySQL and SQLite
                $point = PriceTrackerMonthlyPrice::where('price_tracker_region_series_id', $series->id)
                    ->whereDate('month', $row['month'] . '-01')
                    ->first() ?? new PriceTrackerMonthlyPrice([
                        'price_tracker_region_series_id' => $series->id,
                        'month' => $row['month'] . '-01',
                    ]);
                $point->price_usd = $row['price'];
                $point->growth_rate_percentage = $row['growth'];
                $point->save();
            }

            // Fill growth rates still missing, now that older stored months are available too
            $prev = null;
            foreach ($series->monthlyPrices()->get() as $p) {
                if ($p->growth_rate_percentage === null && $prev
                    && PriceTrackerFileParser::isNextMonth($prev->month->format('Y-m'), $p->month->format('Y-m'))
                    && (float) $prev->price_usd > 0) {
                    $p->growth_rate_percentage = round(((float) $p->price_usd / (float) $prev->price_usd - 1) * 100, 2);
                    $p->save();
                }
                $prev = $p;
            }

            // Weekly prices (optional "Weekly Data" sheet): same add-or-update rule
            if ($weekly && $weekly['rows']) {
                foreach ($weekly['rows'] as $row) {
                    $wp = PriceTrackerWeeklyPrice::where('price_tracker_region_series_id', $series->id)
                        ->whereDate('week_start', $row['week'])
                        ->first() ?? new PriceTrackerWeeklyPrice([
                            'price_tracker_region_series_id' => $series->id,
                            'week_start' => $row['week'],
                        ]);
                    $wp->price_usd = $row['price'];
                    $wp->growth_rate_percentage = $row['growth'];
                    $wp->save();
                }
                $prevW = null;
                foreach ($series->weeklyPrices()->get() as $wp) {
                    if ($wp->growth_rate_percentage === null && $prevW
                        && PriceTrackerFileParser::isNextWeek($prevW->week_start->format('Y-m-d'), $wp->week_start->format('Y-m-d'))
                        && (float) $prevW->price_usd > 0) {
                        $wp->growth_rate_percentage = round(((float) $wp->price_usd / (float) $prevW->price_usd - 1) * 100, 2);
                        $wp->save();
                    }
                    $prevW = $wp;
                }
            }

            $warnings = array_merge($parsed['warnings'], array_map(fn ($w) => 'Weekly: ' . $w, $weekly['warnings'] ?? []));
            $import->update([
                'status' => 'completed',
                'imported_rows' => count($parsed['rows']) + count($weekly['rows'] ?? []),
                'failed_rows' => 0,
                'error_summary' => $warnings ? ['warnings' => $warnings] : null,
            ]);
        });

        // Show prices with as many decimals as the most precise file uploaded
        $tracker = $series->tracker;
        $dp = max($parsed['decimals'], $weekly['decimals'] ?? 0);
        if ($tracker && $dp > (int) $tracker->decimal_places) {
            $tracker->update(['decimal_places' => $dp]);
        } else {
            $tracker?->touch(); // clears the public cache via the saved event
        }

        return $import;
    }

    /** Record a rejected file so the upload history shows it. */
    public function logFailed(PriceTrackerRegionSeries $series, array $parsed, ?UploadedFile $file, ?int $userId): void
    {
        PriceTrackerImport::create([
            'price_tracker_region_series_id' => $series->id,
            'original_filename' => $file ? $file->getClientOriginalName() : 'pasted-data.csv',
            'storage_path' => '',
            'status' => 'failed',
            'total_rows' => count($parsed['rows']) + count($parsed['errors']),
            'imported_rows' => 0,
            'failed_rows' => count($parsed['errors']),
            'error_summary' => ['errors' => array_slice($parsed['errors'], 0, 50)],
            'uploaded_by' => $userId,
        ]);
    }

    /** Summary used in the admin form for each region. */
    public static function seriesSummary(PriceTrackerRegionSeries $series): array
    {
        $prices = $series->relationLoaded('monthlyPrices') ? $series->monthlyPrices : $series->monthlyPrices()->get();
        // Same rule as the website: latest actual month + every later month are locked
        $endOfMonth = now()->endOfMonth();
        $actual = $prices->filter(fn ($p) => $p->month->lte($endOfMonth));
        $lockedCount = $prices->count() - $actual->count() + ($actual->count() > 2 ? 1 : 0);
        return [
            'count' => $prices->count(),
            'first' => optional($prices->first())->month?->format('M Y'),
            'last' => optional($prices->last())->month?->format('M Y'),
            'free' => $prices->count() - $lockedCount,
            'locked' => $lockedCount,
            'last_import' => $series->imports()->latest()->first(),
            'weeks' => $series->weeklyPrices()->count(),
        ];
    }
}
