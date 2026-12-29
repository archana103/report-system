<?php

namespace App\Services;

use App\Models\CapacityImport;
use App\Models\CapacityProduct;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Saves one parsed Capacity Atlas product. A new upload REPLACES the product's plants,
 * yearly values and projects (the workbook holds the product's full data), in one transaction.
 */
class CapacityImportService
{
    public const DISK = 's3';

    /** Set when the uploaded file could not be saved to S3 (the data is still imported). */
    public ?string $storeError = null;

    public function import(CapacityProduct $product, array $parsed, ?UploadedFile $file, ?int $userId): CapacityImport
    {
        $path = $file ? $this->store($product, $file) : '';

        return DB::transaction(function () use ($product, $parsed, $file, $path, $userId) {
            $id = $product->id;
            $product->values()->delete();
            $product->projects()->delete();
            $product->plants()->delete();

            // plants first, to get their ids
            $plantIds = [];
            foreach (array_chunk($parsed['plants'], 200, true) as $chunk) {
                $rows = [];
                foreach ($chunk as $p) {
                    $rows[] = ['capacity_product_id' => $id] + array_diff_key($p, ['row' => 1]);
                }
                DB::table('capacity_plants')->insert($rows);
            }
            foreach (DB::table('capacity_plants')->where('capacity_product_id', $id)->get(['id', 'plant_code']) as $p) {
                $plantIds[strtoupper($p->plant_code)] = $p->id;
            }

            $values = [];
            foreach ($parsed['values'] as $code => $years) {
                foreach ($years as $y => $v) {
                    $values[] = ['capacity_product_id' => $id, 'capacity_plant_id' => $plantIds[$code], 'year' => $y] + $v;
                }
            }
            foreach (array_chunk($values, 500) as $chunk) {
                DB::table('capacity_values')->insert($chunk);
            }

            $projects = [];
            foreach ($parsed['projects'] as $pr) {
                $projects[] = ['capacity_product_id' => $id, 'capacity_plant_id' => $plantIds[$pr['plant']]] + array_diff_key($pr, ['plant' => 1]);
            }
            foreach (array_chunk($projects, 500) as $chunk) {
                DB::table('capacity_projects')->insert($chunk);
            }

            $product->stats = static::stats($parsed, $product->last_actual_year);
            $product->save();

            return CapacityImport::create([
                'capacity_product_id' => $id,
                'original_filename' => $file ? mb_substr($file->getClientOriginalName(), 0, 255) : 'capacity-data.xlsx',
                'storage_path' => $path,
                'plant_rows' => count($parsed['plants']),
                'value_rows' => count($values),
                'project_rows' => count($projects),
                'uploaded_by' => $userId,
            ]);
        });
    }

    /** Recalculate the saved summary from the stored rows (e.g. after the last actual year changes). */
    public function refreshStats(CapacityProduct $product): void
    {
        $product->stats = $product->hasData() ? static::stats(static::loadData($product), $product->last_actual_year) : null;
        $product->save();
    }

    /** Headline figures shown in the admin list and on the public page. */
    public static function stats(array $data, ?int $lastActual): ?array
    {
        $years = $data['years'];
        if (!$years || !$data['plants']) {
            return null;
        }
        $first = $years[0];
        $last = end($years);
        $ref = ($lastActual && in_array($lastActual, $years, true)) ? $lastActual : $last; // year the headline figures describe
        $cap = $prod = $capLast = 0.0;
        $byCountry = $byCompany = $regions = [];
        $prodKnown = false;
        foreach ($data['plants'] as $code => $p) {
            $v = $data['values'][$code] ?? [];
            $c = (float) ($v[$ref]['capacity'] ?? 0);
            $cap += $c;
            if (isset($v[$ref]['production'])) {
                $prod += (float) $v[$ref]['production'];
                $prodKnown = true;
            }
            $capLast += (float) ($v[$last]['capacity'] ?? 0);
            $byCountry[$p['country']] = ($byCountry[$p['country']] ?? 0) + $c;
            $byCompany[$p['company']] = ($byCompany[$p['company']] ?? 0) + $c;
            $regions[$p['region']] = true;
        }
        arsort($byCountry);
        arsort($byCompany);
        $pipeline = array_filter($data['projects'], fn ($pr) => !in_array($pr['project_status'], ['Completed', 'Cancelled'], true));
        $pct = fn ($a, $b) => $b > 0 ? round($a / $b * 100, 1) : null;

        return [
            'years' => count($years),
            'first_year' => $first,
            'last_year' => $last,
            'ref_year' => $ref,
            'plants' => count($data['plants']),
            'countries' => count($byCountry),
            'companies' => count($byCompany),
            'regions' => count($regions),
            'capacity' => round($cap, 1),
            'production' => $prodKnown ? round($prod, 1) : null,
            'utilisation' => $prodKnown ? $pct($prod, $cap) : null,
            'capacity_last' => round($capLast, 1),
            'capacity_growth' => $cap > 0 && $last > $ref ? round(($capLast / $cap - 1) * 100, 1) : null,
            'top_country' => array_key_first($byCountry),
            'top_country_share' => $pct(reset($byCountry), $cap),
            'top_company' => array_key_first($byCompany),
            'top_company_share' => $pct(reset($byCompany), $cap),
            'projects' => count($data['projects']),
            'pipeline' => count($pipeline),
            'pipeline_capacity' => round(array_sum(array_map(fn ($pr) => max(0, $pr['capacity_change']), $pipeline)), 1),
        ];
    }

    /** Stored rows in the same shape the parser returns. */
    public static function loadData(CapacityProduct $product): array
    {
        $plants = $codeOf = [];
        foreach ($product->plants()->get() as $p) {
            $code = strtoupper($p->plant_code);
            $codeOf[$p->id] = $code;
            $plants[$code] = $p->only(['plant_code', 'name', 'company', 'company_group', 'country', 'region', 'city', 'latitude', 'longitude', 'status', 'start_year', 'technology', 'notes']);
        }
        $values = $years = [];
        foreach ($product->values()->get(['capacity_plant_id', 'year', 'capacity', 'production', 'note']) as $v) {
            $values[$codeOf[$v->capacity_plant_id] ?? ''][(int) $v->year] = ['capacity' => (float) $v->capacity, 'production' => $v->production === null ? null : (float) $v->production, 'note' => $v->note];
            $years[(int) $v->year] = true;
        }
        $years = array_keys($years);
        sort($years);
        $projects = $product->projects()->get()->map(fn ($pr) => [
            'plant' => $codeOf[$pr->capacity_plant_id] ?? '', 'year' => (int) $pr->year, 'project_type' => $pr->project_type,
            'capacity_change' => (float) $pr->capacity_change, 'project_status' => $pr->project_status, 'note' => $pr->note,
        ])->all();

        return ['plants' => $plants, 'values' => $values, 'projects' => $projects, 'years' => $years];
    }

    protected function store(CapacityProduct $product, UploadedFile $file): string
    {
        $this->storeError = null;
        $name = now()->format('Y-m-d_His') . '-' . (Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'capacity') . '.' . (strtolower($file->getClientOriginalExtension()) ?: 'xlsx');
        try {
            $path = $file->storeAs('capacity-imports/' . $product->id, $name, self::DISK);
            if ($path) {
                return $path;
            }
            $this->storeError = 'S3 did not accept the file.';
        } catch (\Throwable $e) {
            $this->storeError = $e->getMessage();
        }
        Log::warning('Capacity Atlas file could not be saved to S3: ' . $this->storeError);
        return '';
    }
}
