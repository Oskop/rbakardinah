<?php

namespace Tests\Unit\Services\Notifications;

use App\Models\SystemSetting;
use App\Models\UserNotificationRecipient;
use App\Services\Notifications\Drivers\TemanEratWhatsAppDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TemanEratWhatsAppDriverTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalizes_whatsapp_recipients_consistently(): void
    {
        $this->assertSame('6281234567890', UserNotificationRecipient::normalizeRecipient('whatsapp', '081234567890'));
        $this->assertSame('6281234567890', UserNotificationRecipient::normalizeRecipient('whatsapp', '812-3456-7890'));
        $this->assertSame('6281234567890', UserNotificationRecipient::normalizeRecipient('whatsapp', '+62 812 3456 7890'));
        $this->assertSame('120363041234567890@g.us', UserNotificationRecipient::normalizeRecipient('whatsapp', ' 120363041234567890@g.us '));
    }

    public function test_sends_exact_temaneerat_gateway_payload_and_header(): void
    {
        SystemSetting::set('wa_gateway_enabled', true);
        SystemSetting::set('wa_gateway_base_url', 'http://172.16.61.112');
        SystemSetting::set('wa_gateway_send_path', '/api/v1/send');
        SystemSetting::set('external_notifications_dry_run', false);
        SystemSetting::setWhatsappApiKey('secret-api-key-123');

        Http::fake([
            'http://172.16.61.112/api/v1/send' => Http::response(['status' => 'ok', 'id' => 'msg-1'], 200),
        ]);

        $driver = new TemanEratWhatsAppDriver();
        $result = $driver->send('081234567890', 'Halo dari RKBMD!');

        $this->assertTrue($result->success);
        $this->assertFalse($result->isSkipped);
        $this->assertSame(200, $result->httpStatus);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://172.16.61.112/api/v1/send'
                && $request->method() === 'POST'
                && $request->hasHeader('X-API-Key', 'secret-api-key-123')
                && $request->data() === [
                    'channel' => 'whatsapp',
                    'recipient' => '6281234567890',
                    'type' => 'text',
                    'text' => 'Halo dari RKBMD!',
                ];
        });
    }

    public function test_skips_when_whatsapp_channel_is_disabled(): void
    {
        SystemSetting::set('wa_gateway_enabled', false);
        Http::fake();

        $driver = new TemanEratWhatsAppDriver();
        $result = $driver->send('6281234567890', 'Pesan tidak terkirim');

        $this->assertFalse($result->success);
        $this->assertTrue($result->isSkipped);
        $this->assertNull($result->httpStatus);
        Http::assertNothingSent();
    }

    public function test_dry_run_mode_simulates_success_without_http_call(): void
    {
        SystemSetting::set('wa_gateway_enabled', true);
        SystemSetting::set('external_notifications_dry_run', true);
        Http::fake();

        $driver = new TemanEratWhatsAppDriver();
        $result = $driver->send('081234567890', 'Uji simulasi');

        $this->assertTrue($result->success);
        $this->assertFalse($result->isSkipped);
        $this->assertSame(200, $result->httpStatus);
        $this->assertStringContainsString('"dry_run":true', (string) $result->responseBody);
        Http::assertNothingSent();
    }

    public function test_returns_failed_result_when_api_key_is_missing(): void
    {
        SystemSetting::set('wa_gateway_enabled', true);
        SystemSetting::set('external_notifications_dry_run', false);
        SystemSetting::setWhatsappApiKey(null);
        Http::fake();

        $driver = new TemanEratWhatsAppDriver();
        $missingKeyResult = $driver->send('6281234567890', 'Test');

        $this->assertFalse($missingKeyResult->success);
        $this->assertFalse($missingKeyResult->isSkipped);
        $this->assertStringContainsString('X-API-Key', (string) $missingKeyResult->errorMessage);
        Http::assertNothingSent();
    }

    public function test_returns_failed_result_on_gateway_http_500(): void
    {
        SystemSetting::set('wa_gateway_enabled', true);
        SystemSetting::set('external_notifications_dry_run', false);
        SystemSetting::setWhatsappApiKey('valid-key');

        Http::fake([
            '*' => Http::response(['message' => 'Gateway Internal Error'], 500),
        ]);

        $driver = new TemanEratWhatsAppDriver();
        $httpErrorResult = $driver->send('6281234567890', 'Test HTTP 500');

        $this->assertFalse($httpErrorResult->success);
        $this->assertSame(500, $httpErrorResult->httpStatus);
        $this->assertSame('Gateway Internal Error', $httpErrorResult->errorMessage);
    }

    public function test_returns_failed_result_on_connection_timeout(): void
    {
        SystemSetting::set('wa_gateway_enabled', true);
        SystemSetting::set('external_notifications_dry_run', false);
        SystemSetting::setWhatsappApiKey('valid-key');

        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $driver = new TemanEratWhatsAppDriver();
        $networkErrorResult = $driver->send('6281234567890', 'Test Timeout');

        $this->assertFalse($networkErrorResult->success);
        $this->assertNull($networkErrorResult->httpStatus);
        $this->assertStringContainsString('Connection timed out', (string) $networkErrorResult->errorMessage);
    }
}
