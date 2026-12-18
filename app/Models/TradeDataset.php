<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One Trade Data page on the website, filled from one uploaded workbook.
 * Not linked to any report.
 */
class TradeDataset extends Model
{
    protected $fillable = [
        'title', 'slug', 'summary', 'reporter_country', 'currency', 'open_percent', 'open_hs_codes',
        'partner_period_label', 'meta', 'stats', 'seo_title', 'seo_description', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'open_hs_codes' => 'array',
        'meta' => 'array',
        'stats' => 'array',
        'is_active' => 'boolean',
        'open_percent' => 'integer',
        'sort_order' => 'integer',
    ];

    /** Choices for the "shown free" setting in admin. */
    public static array $openPercents = [10, 20, 25, 30, 50];

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'trade-data';
        if (strlen($base) > 60) {
            $base = rtrim(substr($base, 0, strrpos(substr($base, 0, 61), '-') ?: 60), '-');
        }
        $slug = $base;
        $i = 2;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->slug)) {
                $model->slug = static::uniqueSlug($model->title);
            }
        });

        // Clear the public site's cache whenever a dataset changes (same key as the price tracker)
        $bump = function () {
            if (!Cache::has('userview_cache_version')) {
                Cache::forever('userview_cache_version', 1);
            }
            Cache::increment('userview_cache_version');
        };
        static::saved($bump);
        static::deleted($bump);
    }

    public function imports()
    {
        return $this->hasMany(TradeDataImport::class)->latest();
    }

    public function monthlyValues()
    {
        return $this->hasMany(TradeMonthlyValue::class);
    }

    public function partnerValues()
    {
        return $this->hasMany(TradePartnerValue::class);
    }

    public function shipments()
    {
        return $this->hasMany(TradeShipment::class);
    }

    public function leads()
    {
        return $this->hasMany(TradeDataLead::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function hasData(): bool
    {
        return $this->monthlyValues()->exists();
    }

    /** HS lines in the stored data: [hs_code => product], ordered by code. */
    public function hsLines(): array
    {
        return $this->monthlyValues()->select('hs_code', 'product')->distinct()->orderBy('hs_code')
            ->get()->unique('hs_code')->mapWithKeys(fn ($r) => [(string) $r->hs_code => $r->product])->all();
    }
}
