<?php

namespace App\Jobs;

use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendExternalNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $backoff = 10;

    public int $timeout = 30;

    public function __construct(
        public readonly int $notificationLogId,
        public readonly array $options = [],
    ) {}

    public function handle(NotificationDispatcher $dispatcher): void
    {
        $dispatcher->deliverLog($this->notificationLogId, $this->options);
    }
}
