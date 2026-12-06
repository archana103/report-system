<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PriceTracker extends Model
{
    use HasFactory;

    protected $fillable = [
        'report_id',
        'name',
        'slug',
        'category',
        'benchmark_label',
        'currency',
        'unit',
        'drivers',
        'decimal_places',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'drivers' => 'array',
        'decimal_places' => 'integer',
    ];

    // Kept for old records; category is now taken from the linked report.
    public static array $categories = [
        'Agriculture',
        'Chemicals',
        'Paper',
        'Energy',
        'Semiconductors',
    ];

    // Fixed region keys => labels
    public static array $regions = [
        'global'             => 'Global',
        'north_america'      => 'North America',
        'europe'             => 'Europe',
        'asia_pacific'       => 'Asia Pacific',
        'latin_america'      => 'Latin America',
        'middle_east_africa' => 'Middle East and Africa',
    ];

    // The five regions always shown on the website, with their country lists (dropdown).
    // A region's uploaded prices belong to one country chosen in the admin form; every other
    // country (and every region without data) opens the sample request form.
    public static array $regionCountries = [
        'north_america'      => ['United States', 'Canada', 'Mexico'],
        'europe'             => ['Germany', 'France', 'United Kingdom', 'Italy', 'Spain', 'Netherlands', 'Belgium', 'Poland', 'Sweden', 'Norway', 'Rest of Europe'],
        'asia_pacific'       => ['China', 'India', 'Japan', 'South Korea', 'Australia', 'Indonesia', 'Malaysia', 'Thailand', 'Vietnam', 'Singapore', 'Rest of Asia Pacific'],
        'latin_america'      => ['Brazil', 'Argentina', 'Chile', 'Colombia', 'Peru', 'Rest of Latin America'],
        'middle_east_africa' => ['Saudi Arabia', 'United Arab Emirates', 'Qatar', 'Turkey', 'Israel', 'South Africa', 'Egypt', 'Nigeria', 'Rest of Middle East and Africa'],
    ];

    // Suggestions for the unit field
    public static array $units = ['kg', 'tonne', 'MT', 'lb', 'litre', 'barrel', 'MWh', 'MMBtu', 'unit', 'wafer', 'sq m'];

    public static function regionLabel(string $key): string
    {
        return static::$regions[$key] ?? $key;
    }

    /** Slug from the name, made unique by adding -2, -3 ... */
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        // Keep addresses short: at most ~60 characters, cut at a word boundary
        $base = Str::slug($name) ?: 'price-tracker';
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
                $model->slug = static::uniqueSlug($model->name);
            }
        });

        // Clear the public site's cache whenever a tracker changes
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

    public function regionSeries()
    {
        return $this->hasMany(PriceTrackerRegionSeries::class);
    }

    public function leads()
    {
        return $this->hasMany(PriceTrackerLead::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** "What's driving prices", one per line, for the textarea. */
    public function getDriversAsText(): string
    {
        return implode("\n", $this->drivers ?? []);
    }

    public function setDriversFromText(?string $text): void
    {
        $this->drivers = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text))));
    }
}
