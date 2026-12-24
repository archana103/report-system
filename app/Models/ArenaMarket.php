<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** One Epignosis Arena market page (share shift + competitive intensity). */
class ArenaMarket extends Model
{
    protected $fillable = [
        'report_id', 'market_code', 'name', 'slug', 'category', 'geography', 'unit', 'summary',
        'weights', 'scales', 'open_percent', 'stats', 'seo_title', 'seo_description', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'weights' => 'array',
        'scales' => 'array',
        'stats' => 'array',
        'is_active' => 'boolean',
        'open_percent' => 'integer',
        'sort_order' => 'integer',
    ];

    /** The five signals of the intensity score, in display order. */
    public static array $components = [
        'dominance'  => 'Leader dominance',
        'volatility' => 'Share volatility',
        'churn'      => 'Entries and exits',
        'price'      => 'Price pressure',
        'imports'    => 'Import competition',
    ];

    /** Default method (same as the upload template's Score Settings sheet). */
    public static array $defaultWeights = ['dominance' => 20, 'volatility' => 20, 'churn' => 15, 'price' => 25, 'imports' => 20];
    public static array $defaultScales = ['dominance' => 2500, 'volatility' => 6, 'churn' => 0.3, 'price' => 6, 'imports' => 60];

    public static array $groups = ['Global leader', 'Global', 'Regional', 'Local', 'Others'];

    /** Share of the data shown free on the public pages: 1 figure in every 100 / OPEN_PERCENT, and the same share of company names. Same for every market. */
    public const OPEN_PERCENT = 20;
    public static array $openPercents = [self::OPEN_PERCENT];

    public function weightsOrDefault(): array
    {
        return array_merge(static::$defaultWeights, array_map('floatval', $this->weights ?? []));
    }

    public function scalesOrDefault(): array
    {
        return array_merge(static::$defaultScales, array_map('floatval', $this->scales ?? []));
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'arena-market';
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
        static::creating(function (self $m) {
            if (empty($m->slug)) {
                $m->slug = static::uniqueSlug($m->name);
            }
        });
        // Remove the market's rows (also done by the database's foreign keys; this works on any database)
        static::deleting(function (self $m) {
            $m->shares()->delete();
            $m->sizes()->delete();
            $m->events()->delete();
            $m->signals()->delete();
            $m->imports()->delete();
        });
        // Clear the public site's cache whenever a market changes (same key as Price Tracker)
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

    public function sizes()
    {
        return $this->hasMany(ArenaMarketSize::class)->orderBy('year');
    }

    public function shares()
    {
        return $this->hasMany(ArenaShare::class);
    }

    public function events()
    {
        return $this->hasMany(ArenaEvent::class)->orderBy('year');
    }

    public function signals()
    {
        return $this->hasMany(ArenaSignal::class)->orderBy('year');
    }

    public function imports()
    {
        return $this->hasMany(ArenaImport::class)->latest();
    }

    public function leads()
    {
        return $this->hasMany(ArenaLead::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function hasData(): bool
    {
        return $this->shares()->exists();
    }
}
