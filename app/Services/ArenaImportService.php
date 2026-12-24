<?php

namespace App\Services;

use App\Models\ArenaImport;
use App\Models\ArenaMarket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Saves one parsed Arena market. A new upload REPLACES the market's shares, sizes,
 * events and signals (the workbook holds the market's full history).
 */
class ArenaImportService
{
    public const DISK = 's3';

    /** Set when the uploaded file could not be saved to S3 (the data is still imported). */
    public ?string $storeError = null;

    public function import(ArenaMarket $market, array $parsed, ?UploadedFile $file, ?int $userId): ArenaImport
    {
        $path = $file ? $this->store($market, $file) : '';

        return DB::transaction(function () use ($market, $parsed, $file, $path, $userId) {
            $market->shares()->delete();
            $market->sizes()->delete();
            $market->events()->delete();
            $market->signals()->delete();

            $id = $market->id;
            $rows = [];
            foreach ($parsed['companies'] as $c) {
                foreach ($c['shares'] as $y => $s) {
                    // a company with 0 in a year it did not exist is not stored
                    if ($s > 0 || $c['group'] === 'Others') {
                        $rows[] = ['arena_market_id' => $id, 'year' => $y, 'company' => mb_substr($c['company'], 0, 150), 'company_group' => $c['group'], 'hq_country' => $c['hq'] ?: null, 'share' => $s];
                    }
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('arena_shares')->insert($chunk);
            }
            foreach ($parsed['sizes'] as $y => $v) {
                DB::table('arena_market_sizes')->insert(['arena_market_id' => $id, 'year' => $y, 'size' => $v]);
            }
            foreach ($parsed['events'] as $e) {
                DB::table('arena_events')->insert(['arena_market_id' => $id] + $e);
            }
            foreach ($parsed['signals'] as $y => $s) {
                DB::table('arena_signals')->insert(['arena_market_id' => $id, 'year' => $y] + $s);
            }

            $this->refreshStats($market, $parsed);

            return ArenaImport::create([
                'arena_market_id' => $id,
                'original_filename' => $file ? mb_substr($file->getClientOriginalName(), 0, 255) : 'arena-data.xlsx',
                'storage_path' => $path,
                'share_rows' => count($rows),
                'years' => count($parsed['years']),
                'uploaded_by' => $userId,
            ]);
        });
    }

    /** Recalculate the saved summary (after an upload, or when the weights change). */
    public function refreshStats(ArenaMarket $market, ?array $data = null): void
    {
        $data ??= static::loadData($market);
        if (!$data['years']) {
            $market->stats = null;
            $market->save();
            return;
        }
        $analysis = ArenaScoreService::analyse($data['years'], $data['companies'], $data['events'], $data['signals'], $data['sizes'],
            $market->weightsOrDefault(), $market->scalesOrDefault());
        $market->stats = ArenaScoreService::stats($data['years'], $data['companies'], $analysis);
        $market->save();
    }

    /** Stored rows in the same shape the parser returns. */
    public static function loadData(ArenaMarket $market): array
    {
        $years = $market->shares()->distinct()->orderBy('year')->pluck('year')->map(fn ($y) => (int) $y)->all();
        $companies = [];
        foreach ($market->shares()->orderBy('year')->get() as $s) {
            $k = mb_strtolower($s->company);
            $companies[$k] ??= ['company' => $s->company, 'group' => $s->company_group, 'hq' => (string) $s->hq_country, 'shares' => array_fill_keys($years, 0.0)];
            $companies[$k]['group'] = $s->company_group;
            $companies[$k]['shares'][(int) $s->year] = (float) $s->share;
        }
        return [
            'years' => $years,
            'companies' => array_values($companies),
            'events' => $market->events()->get(['year', 'company', 'event', 'note'])->map(fn ($e) => ['year' => (int) $e->year, 'company' => $e->company, 'event' => $e->event, 'note' => (string) $e->note])->all(),
            'signals' => $market->signals()->get()->mapWithKeys(fn ($s) => [(int) $s->year => ['price_change' => $s->price_change, 'import_share' => $s->import_share]])->all(),
            'sizes' => $market->sizes()->get()->mapWithKeys(fn ($s) => [(int) $s->year => (float) $s->size])->all(),
        ];
    }

    protected function store(ArenaMarket $market, UploadedFile $file): string
    {
        $this->storeError = null;
        $name = now()->format('Y-m-d_His') . '-' . (\Illuminate\Support\Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'arena') . '.' . (strtolower($file->getClientOriginalExtension()) ?: 'xlsx');
        try {
            $path = $file->storeAs('arena-imports/' . $market->id, $name, self::DISK);
            if ($path) {
                return $path;
            }
            $this->storeError = 'S3 did not accept the file.';
        } catch (\Throwable $e) {
            $this->storeError = $e->getMessage();
        }
        Log::warning('Arena file could not be saved to S3: ' . $this->storeError);
        return '';
    }
}
