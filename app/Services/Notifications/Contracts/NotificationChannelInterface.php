<?php

namespace App\Services\Notifications\Contracts;

use App\Services\Notifications\GatewayResponse;

interface NotificationChannelInterface
{
    /**
     * Identitas unik channel (misal: 'whatsapp', 'email', 'telegram').
     */
    public function channelKey(): string;

    /**
     * Mengirim pesan ke satu tujuan penerima melalui channel ini.
     */
    public function send(string $recipient, string $message, array $options = []): GatewayResponse;
}
