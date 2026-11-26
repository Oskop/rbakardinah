<?php

namespace App\Services\Notifications;

use App\Services\Notifications\Contracts\NotificationChannelInterface;
use App\Services\Notifications\Contracts\NotificationEventHandlerInterface;

class NotificationEventRegistry
{
    /** @var array<string, NotificationEventHandlerInterface> */
    protected array $handlers = [];

    /** @var array<string, NotificationChannelInterface> */
    protected array $channels = [];

    public function registerHandler(NotificationEventHandlerInterface $handler): self
    {
        $this->handlers[$handler->eventKey()] = $handler;

        return $this;
    }

    public function getHandler(string $eventKey): ?NotificationEventHandlerInterface
    {
        return $this->handlers[$eventKey] ?? null;
    }

    public function registerChannel(NotificationChannelInterface $driver): self
    {
        $this->channels[$driver->channelKey()] = $driver;

        return $this;
    }

    public function getChannel(string $channelKey): ?NotificationChannelInterface
    {
        return $this->channels[$channelKey] ?? null;
    }

    /**
     * @return array<int, string>
     */
    public function registeredEventKeys(): array
    {
        return array_keys($this->handlers);
    }

    /**
     * @return array<int, string>
     */
    public function registeredChannelKeys(): array
    {
        return array_keys($this->channels);
    }
}
