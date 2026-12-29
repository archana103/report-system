<?php

namespace App\Providers;

use App\Models\ReportCategory;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Separate counters per route (key includes the path) so one busy endpoint cannot lock out another.
        RateLimiter::for('admin-login', fn (Request $r) => [
            Limit::perMinute(5)->by('login|' . strtolower((string) $r->input('email')) . '|' . $r->ip()),
            Limit::perMinute(20)->by('login-ip|' . $r->ip()),
        ]);
        RateLimiter::for('forms', fn (Request $r) => Limit::perMinute(5)->by('forms|' . $r->path() . '|' . $r->ip()));
        RateLimiter::for('data-api', fn (Request $r) => Limit::perMinute(120)->by('data|' . $r->path() . '|' . $r->ip()));
        RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(20)->by('checkout|' . $r->path() . '|' . $r->ip()));

        // Admin sidebar: number of enquiries still waiting for a first response
        View::composer('layouts.admin', function ($view) {
            $new = [];
            foreach ([
                'price' => \App\Models\PriceTrackerLead::class,
                'trade' => \App\Models\TradeDataLead::class,
                'arena' => \App\Models\ArenaLead::class,
                'capacity' => \App\Models\CapacityLead::class,
            ] as $key => $model) {
                try {
                    $new[$key] = $model::where('status', 'new')->count();
                } catch (\Throwable $e) {
                    $new[$key] = 0;
                }
            }
            $view->with('newLeads', $new)->with('newLeadsTotal', array_sum($new));
        });

        View::composer('partials.header', function ($view) {
            $view->with('headerCategories', ReportCategory::query()
                ->select('name', 'slug_url')
                ->where('status', 'Active')
                ->orderBy('name')
                ->get());

            $view->with('headerReportTypes', [
                'B2B Reports',
                'Brand Tracking Reports',
                'Pricing Tracker',
                'Product and Innovation Research',
                'CX Reports'
            ]);
        });
    }
}
