<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Email sent to a visitor when their price alert condition is met. */
class SendPriceAlertJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $to, public string $subjectLine, public array $data)
    {
    }

    public function handle(): void
    {
        Mail::send('emails.price-alert', $this->data, function ($message) {
            $message->to($this->to)->subject($this->subjectLine);
        });
    }
}
