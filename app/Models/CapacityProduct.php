<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** One Epignosis Capacity Atlas product page: production capacity and output by factory. */
class CapacityProduct extends Model
{
    protected $fillable = [
        'report_id', 'product_code', 'name', 'slug', 'vertical', 'unit', 'last_actual_year', 'summary', 'hs_codes',
        'open_percent', 'stats', 'seo_title', 'seo_description', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'stats' => 'array',
        'is_active' => 'boolean',
        'open_percent' => 'integer',
        'last_actual_year' => 'integer',
        'sort_order' => 'integer',
    ];

    /** Share of the data shown free on the public pages (1 figure in every 5). Same for every product, as in Arena and Trade Data. */
    public const OPEN_PERCENT = 20;

    /** Values accepted in the workbook (the Lists sheet of the upload format). */
    public static array $verticals = [
        'Chemicals & Materials', 'Energy & Power', 'Machinery & Equipment', 'Automotive & Transportation',
        'Food & Beverages', 'Healthcare', 'Semiconductors & Electronics', 'Consumer Goods', 'Agriculture',
        'Aerospace & Defense', 'Building & Construction', 'Packaging', 'Metals & Mining',
    ];
    public static array $groups = ['Global', 'Regional', 'Local'];
    public static array $plantStatuses = ['Operating', 'Under construction', 'Planned', 'Idle', 'Closed'];
    public static array $projectTypes = ['New plant', 'Expansion', 'Debottlenecking', 'Closure', 'Conversion'];
    public static array $projectStatuses = ['Announced', 'Under construction', 'Completed', 'Cancelled'];

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'capacity';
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
        static::creating(function (self $p) {
            if (empty($p->slug)) {
                $p->slug = static::uniqueSlug($p->name);
            }
        });
        // Remove the product's rows (also done by the foreign keys; this works on any database)
        static::deleting(function (self $p) {
            $p->values()->delete();
            $p->projects()->delete();
            $p->plants()->delete();
            $p->imports()->delete();
        });
        // Clear the public site's cache whenever a product changes (same key as the other data products)
        $bump = function () {
            if (!Cache::has('userview_cache_version')) {
                Cache::forever('userview_cache_version', 1);
            }
            Cache::increment('userview_cache_version');
        };
        static::saved($bump);
        static::deleted($bump);
    }

    public function report()
    {
        return $this->belongsTo(ReportList::class, 'report_id');
    }

    public function plants()
    {
        return $this->hasMany(CapacityPlant::class);
    }

    public function values()
    {
        return $this->hasMany(CapacityValue::class);
    }

    public function projects()
    {
        return $this->hasMany(CapacityProject::class)->orderBy('year');
    }

    public function imports()
    {
        return $this->hasMany(CapacityImport::class)->latest();
    }

    public function leads()
    {
        return $this->hasMany(CapacityLead::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function hasData(): bool
    {
        return $this->plants()->exists();
    }
}
