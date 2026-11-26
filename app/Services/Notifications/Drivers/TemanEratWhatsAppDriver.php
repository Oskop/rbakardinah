<?php

namespace App\Services\Notifications\Drivers;

use App\Models\SystemSetting;
use App\Models\UserNotificationRecipient;
use App\Services\Notifications\Contracts\NotificationChannelInterface;
use App\Services\Notifications\GatewayResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TemanEratWhatsAppDriver implements NotificationChannelInterface
{
    public function channelKey(): string
    {
        return 'whatsapp';
    }

    /**
     * Kirim pesan WhatsApp melalui TemanErat Gateway (`POST /api/v1/send`).
     */
    public function send(string $recipient, string $message, array $options = []): GatewayResponse
    {
        $config = array_merge(
            SystemSetting::getNotificationChannelConfig('whatsapp'),
            $options['config_override'] ?? []
        );

        $normalizedRecipient = UserNotificationRecipient::normalizeRecipient('whatsapp', $recipient);
        $payload = [
            'channel' => 'whatsapp',
            'recipient' => $normalizedRecipient,
            'type' => 'text',
            'text' => $message,
        ];

        $isForceTest = (bool) ($options['force'] ?? false);
        $isDryRun = (bool) ($options['dry_run'] ?? SystemSetting::isNotificationDryRun());

        if (!$isForceTest && !($config['enabled'] ?? false)) {
            return GatewayResponse::skipped('Channel WhatsApp Gateway sedang nonaktif.', $payload);
        }

        if ($normalizedRecipient === '') {
            return GatewayResponse::failed(null, null, 'Nomor/ID tujuan WhatsApp kosong atau tidak valid.', $payload);
        }

        if ($isDryRun) {
            return GatewayResponse::sent(
                200,
                json_encode([
                    'dry_run' => true,
                    'status' => 'simulated',
                    'message' => 'Simulasi dry-run berhasil dicatat tanpa mengirim request jaringan.',
                ]),
                $payload
            );
        }

        $apiKey = (string) ($config['api_key'] ?? '');
        if ($apiKey === '') {
            return GatewayResponse::failed(
                null,
                null,
                'X-API-Key WhatsApp Gateway belum dikonfigurasi (.env WA_GATEWAY_API_KEY atau Pengaturan Admin).',
                $payload
            );
        }

        $baseUrl = rtrim((string) ($config['base_url'] ?? 'http://172.16.61.112'), '/');
        $sendPath = '/' . ltrim((string) ($config['send_path'] ?? '/api/v1/send'), '/');
        $endpoint = "{$baseUrl}{$sendPath}";
        $timeout = max(1, (int) ($config['timeout_seconds'] ?? 5));

        try {
            $response = Http::withHeaders([
                'X-API-Key' => $apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->post($endpoint, $payload);

            if ($response->successful()) {
                return GatewayResponse::sent($response->status(), $response->body(), $payload);
            }

            $errorDetail = $response->json('message')
                ?? $response->json('error')
                ?? "Gateway mengembalikan HTTP {$response->status()}";

            Log::warning('WhatsApp Gateway returned non-success response', [
                'endpoint' => $endpoint,
                'recipient' => $normalizedRecipient,
                'http_status' => $response->status(),
            ]);

            return GatewayResponse::failed(
                $response->status(),
                $response->body(),
                (string) $errorDetail,
                $payload
            );
        } catch (Throwable $e) {
            Log::error('WhatsApp Gateway HTTP request failed: ' . $e->getMessage(), [
                'endpoint' => $endpoint,
                'recipient' => $normalizedRecipient,
            ]);

            return GatewayResponse::failed(
                null,
                null,
                $e->getMessage(),
                $payload
            );
        }
    }
}
