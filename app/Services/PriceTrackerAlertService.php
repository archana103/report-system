<?php

namespace App\Services;

use App\Jobs\SendPriceAlertJob;
use App\Models\PriceTracker;
use App\Models\PriceTrackerLead;
use App\Models\PriceTrackerRegionSeries;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Price alerts set by website visitors.
 *
 * A rule is stored on the lead (alert_rule) as:
 *   direction  down | up | any      (any = every new update)
 *   type       price | pct          (not used for "any")
 *   value      target price in USD, or a % move
 *   basis      month | week         (which update to check)
 *   region     region key of the series, plus region_name, unit and dp for display
 *
 * Alerts are checked after every price upload in admin and once a day
 * (php artisan price-tracker:check-alerts), because a forecast month in the
 * file becomes the "latest" month when the calendar reaches it.
 * Each subscriber gets at most one email per month (or week) of data.
 */
class PriceTrackerAlertService
{
    public const DIRECTIONS = ['down', 'up', 'any'];
    public const TYPES = ['price', 'pct'];
    public const BASES = ['month', 'week'];

    /** One-line description, e.g. "Price falls below $4.20/kg · Europe (Germany) · monthly". */
    public static function describe(array $rule): string
    {
        $dir = $rule['direction'] ?? 'any';
        $basis = ($rule['basis'] ?? 'month') === 'week' ? 'weekly' : 'monthly';
        $unit = !empty($rule['unit']) ? '/' . $rule['unit'] : '';
        $dp = (int) ($rule['dp'] ?? 2);

        if ($dir === 'any') {
            $text = 'Every ' . $basis . ' update';
        } elseif (($rule['type'] ?? 'price') === 'price') {
            $text = 'Price ' . ($dir === 'down' ? 'falls to or below ' : 'rises to or above ')
                . '$' . number_format((float) $rule['value'], $dp) . $unit;
        } else {
            $text = 'Price ' . ($dir === 'down' ? 'drops' : 'rises') . ' by ' . self::num((float) $rule['value']) . '% or more '
                . ($basis === 'weekly' ? 'week on week' : 'month on month');
        }

        $where = $rule['region_name'] ?? '';
        if (!empty($rule['country'])) {
            $where .= ' (' . $rule['country'] . ')';
        }
        $parts = [$text];
        if ($where !== '') $parts[] = $where;
        if ($dir !== 'any') $parts[] = $basis;

        return implode(' · ', $parts);
    }

    /** Rule from validated form input; series gives the region name, unit and decimals shown in emails. */
    public static function buildRule(array $in, PriceTracker $tracker, PriceTrackerRegionSeries $series): array
    {
        $dir = $in['direction'];
        return [
            'direction' => $dir,
            'type' => $dir === 'any' ? null : $in['type'],
            'value' => $dir === 'any' ? null : round((float) $in['value'], 4),
            'basis' => $in['basis'] ?? 'month',
            'region' => $series->region,
            'region_name' => PriceTracker::regionLabel($series->region),
            'country' => $series->country,
            'unit' => $tracker->unit,
            'dp' => (int) ($tracker->decimal_places ?? 2),
        ];
    }

    /**
     * Latest published period for the series up to today (month or week), with the
     * previous period when it is the one right before it.
     */
    public function latestPoint(PriceTrackerRegionSeries $series, string $basis): ?array
    {
        if ($basis === 'week') {
            $cw = now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
            $rows = $series->weeklyPrices()->reorder('week_start', 'desc')->whereDate('week_start', '<=', $cw)->limit(2)->get();
            if ($rows->isEmpty()) return null;
            $cur = $rows[0];
            $prev = isset($rows[1]) && $rows[1]->week_start->diffInDays($cur->week_start) == 7 ? $rows[1] : null;
            $period = $cur->week_start->format('Y-m-d');
            $label = 'week of ' . $cur->week_start->format('d M Y');
        } else {
            $cm = now()->startOfMonth()->toDateString();
            $rows = $series->monthlyPrices()->reorder('month', 'desc')->whereDate('month', '<=', $cm)->limit(2)->get();
            if ($rows->isEmpty()) return null;
            $cur = $rows[0];
            $prev = isset($rows[1]) && $rows[1]->month->copy()->addMonth()->format('Y-m') === $cur->month->format('Y-m') ? $rows[1] : null;
            $period = $cur->month->format('Y-m');
            $label = $cur->month->format('F Y');
        }

        $price = (float) $cur->price_usd;
        $change = $cur->growth_rate_percentage !== null ? (float) $cur->growth_rate_percentage
            : ($prev && (float) $prev->price_usd > 0 ? round(($price / (float) $prev->price_usd - 1) * 100, 2) : null);

        return ['period' => $period, 'label' => $label, 'price' => $price, 'change' => $change];
    }

    /** Is the condition met for this point? */
    public static function conditionMet(array $rule, array $point): bool
    {
        $dir = $rule['direction'] ?? 'any';
        if ($dir === 'any') return true;
        $v = (float) ($rule['value'] ?? 0);
        if (($rule['type'] ?? 'price') === 'price') {
            return $dir === 'down' ? $point['price'] <= $v : $point['price'] >= $v;
        }
        if ($point['change'] === null) return false;
        return $dir === 'down' ? $point['change'] <= -$v : $point['change'] >= $v;
    }

    /**
     * Check one alert; sends the email when the condition is met for a period not alerted yet.
     * Returns 'sent', 'not_met', 'already_sent' or 'no_data'.
     */
    public function check(PriceTrackerLead $lead): string
    {
        $rule = $lead->alert_rule;
        $series = $lead->regionSeries;
        if (!$rule || !$series || !$lead->tracker || !$lead->tracker->is_active) return 'no_data';

        $point = $this->latestPoint($series, $rule['basis'] ?? 'month');
        if (!$point) return 'no_data';
        if ($lead->alert_last_period === $point['period']) return 'already_sent';
        if (!self::conditionMet($rule, $point)) return 'not_met';

        $this->send($lead, $rule, $point);
        $lead->forceFill(['alert_last_period' => $point['period'], 'alert_last_sent_at' => now()])->save();
        return 'sent';
    }

    /** Check all switched-on alerts, optionally for one tracker. Returns the number of emails sent. */
    public function checkAll(?int $trackerId = null): int
    {
        $sent = 0;
        PriceTrackerLead::activeAlerts()
            ->when($trackerId, fn ($q) => $q->where('price_tracker_id', $trackerId))
            ->with(['tracker', 'regionSeries'])
            ->chunkById(200, function ($leads) use (&$sent) {
                foreach ($leads as $lead) {
                    try {
                        if ($this->check($lead) === 'sent') $sent++;
                    } catch (\Throwable $e) {
                        Log::error('Price alert check failed for lead ' . $lead->id . ': ' . $e->getMessage());
                    }
                }
            });
        return $sent;
    }

    /**
     * Mark the period already published at sign-up as seen, so the first email
     * is about new data rather than the price the visitor is looking at now.
     */
    public function startFrom(PriceTrackerLead $lead): void
    {
        if (!$lead->alert_rule || !$lead->regionSeries) return;
        $point = $this->latestPoint($lead->regionSeries, $lead->alert_rule['basis'] ?? 'month');
        if ($point) $lead->forceFill(['alert_last_period' => $point['period']])->save();
    }

    protected function send(PriceTrackerLead $lead, array $rule, array $point): void
    {
        [$subject, $data] = $this->emailData($lead, $rule, $point);
        SendPriceAlertJob::dispatch($lead->work_email, $subject, $data);
    }

    /** Subject and view data of the alert email. */
    public function emailData(PriceTrackerLead $lead, array $rule, array $point): array
    {
        $t = $lead->tracker;
        $dp = (int) ($rule['dp'] ?? 2);
        $unit = !empty($rule['unit']) ? '/' . $rule['unit'] : '';
        $data = [
            'name' => $lead->full_name,
            'commodity' => $t->name,
            'where' => ($rule['region_name'] ?? '') . (!empty($rule['country']) ? ', ' . $rule['country'] : ''),
            'periodLabel' => $point['label'],
            'price' => '$' . number_format($point['price'], $dp) . $unit,
            'change' => $point['change'] === null ? null : ($point['change'] > 0 ? '+' : '') . self::num($point['change']) . '% ' . (($rule['basis'] ?? 'month') === 'week' ? 'week on week' : 'month on month'),
            'down' => $point['change'] !== null && $point['change'] < 0,
            'condition' => self::describe($rule),
            'trackerUrl' => url('/price-tracker/' . $t->slug),
            'stopUrl' => URL::signedRoute('price-tracker.alert.stop', ['lead' => $lead->id]),
        ];
        return [$t->name . ' price alert: ' . $data['price'] . ' (' . $point['label'] . ')', $data];
    }

    /**
     * Test email: sends the alert email for this lead to any address now, with the
     * latest price, whether or not the condition is met. Nothing on the lead changes.
     */
    public function sendTest(PriceTrackerLead $lead, string $to): array
    {
        $rule = $lead->alert_rule;
        $point = $lead->regionSeries ? $this->latestPoint($lead->regionSeries, $rule['basis'] ?? 'month') : null;
        if (!$point) {
            throw new \RuntimeException('No price data for this alert\'s region yet.');
        }
        [$subject, $data] = $this->emailData($lead, $rule, $point);
        \Illuminate\Support\Facades\Mail::send('emails.price-alert', $data, function ($m) use ($to, $subject) {
            $m->to($to)->subject('[TEST] ' . $subject);
        });
        return [$subject, $data];
    }

    protected static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
