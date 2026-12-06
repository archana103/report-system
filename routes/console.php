<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reports:fix-base64', function () {
    $this->info('Scanning all detail models for base64 images...');
    
    $count = 0;
    $models = [
        \App\Models\ReportDetail::class,
        \App\Models\CaseStudyDetail::class,
        \App\Models\BlogDetail::class,
        \App\Models\PressReleaseDetail::class,
        \App\Models\ReportMethodology::class,
    ];

    foreach ($models as $modelClass) {
        $records = $modelClass::all();
        foreach ($records as $record) {
            $contentStr = json_encode($record->toArray());
            if (str_contains($contentStr, 'data:image')) {
                $this->info("Processing " . class_basename($modelClass) . " ID {$record->id}");
                $record->save();
                $count++;
            }
        }
    }
    
    $this->info("Done! Processed {$count} records.");
})->purpose('Find all base64 images in all detail models and upload them to S3');


// Price tracker alerts: emails visitors whose price condition is met.
// Also runs after each price upload in admin. Needs the scheduler cron:
//   * * * * * cd /path-to-project && php artisan schedule:run >> /dev/null 2>&1
Artisan::command('price-tracker:check-alerts {--tracker= : Only check one price tracker id}', function () {
    $sent = app(\App\Services\PriceTrackerAlertService::class)->checkAll($this->option('tracker') ? (int) $this->option('tracker') : null);
    $this->info("Price alerts sent: {$sent}");
})->purpose('Send price tracker alert emails whose condition is met');

// Test: send the alert email of a price alert lead to any address now (condition not checked).
//   php artisan price-tracker:test-alert you@company.com            (latest alert)
//   php artisan price-tracker:test-alert you@company.com --lead=12  (lead id from admin)
Artisan::command('price-tracker:test-alert {email} {--lead= : Lead id, default the latest price alert}', function () {
    $lead = \App\Models\PriceTrackerLead::whereNotNull('alert_rule')
        ->when($this->option('lead'), fn ($q, $id) => $q->whereKey($id))
        ->latest('id')->first();
    if (!$lead) {
        $this->error('No price alert with a condition found. Set one on the website first.');
        return 1;
    }
    try {
        [$subject] = app(\App\Services\PriceTrackerAlertService::class)->sendTest($lead, $this->argument('email'));
    } catch (\Throwable $e) {
        $this->error('Not sent: ' . $e->getMessage());
        return 1;
    }
    $this->info('Sent "[TEST] ' . $subject . '" to ' . $this->argument('email') . ' (alert #' . $lead->id . ').');
    return 0;
})->purpose('Send a test price alert email');

\Illuminate\Support\Facades\Schedule::command('price-tracker:check-alerts')->dailyAt('08:00')->timezone('Asia/Kolkata')->withoutOverlapping();
