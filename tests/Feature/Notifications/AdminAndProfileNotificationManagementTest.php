<?php

namespace Tests\Feature\Notifications;

use App\Models\NotificationEvent;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserNotificationRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminAndProfileNotificationManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $operatorA;
    protected User $operatorB;
    protected User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin Sistem',
            'role' => 'Administrator',
            'is_active' => true,
        ]);

        $this->supervisor = User::factory()->create([
            'name' => 'Supervisor Instalasi',
            'role' => 'Supervisor',
            'is_active' => true,
        ]);

        $this->operatorA = User::factory()->create([
            'name' => 'Operator A',
            'role' => 'Operator',
            'is_active' => true,
        ]);

        $this->operatorB = User::factory()->create([
            'name' => 'Operator B',
            'role' => 'Operator',
            'is_active' => true,
        ]);
    }

    public function test_non_admin_cannot_access_admin_notification_routes(): void
    {
        $this->actingAs($this->operatorA)
            ->get(route('admin.notifications.index'))
            ->assertStatus(403);

        $this->actingAs($this->supervisor)
            ->post(route('admin.notifications.settings.update'), [])
            ->assertStatus(403);

        $this->actingAs($this->operatorA)
            ->post(route('admin.notifications.test-send'), [])
            ->assertStatus(403);
    }

    public function test_admin_can_update_gateway_settings_and_run_dry_run_test_send(): void
    {
        Http::fake();

        $this->actingAs($this->admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('TemanErat WhatsApp Gateway');

        $response = $this->actingAs($this->admin)->post(route('admin.notifications.settings.update'), [
            'external_notifications_enabled' => '1',
            'external_notifications_dry_run' => '1',
            'notification_dispatch_mode' => 'after_response',
            'notification_allow_user_self_service' => '1',
            'wa_gateway_enabled' => '1',
            'wa_gateway_base_url' => 'http://172.16.61.112',
            'wa_gateway_send_path' => '/api/v1/send',
            'wa_gateway_timeout' => 7,
            'wa_gateway_api_key' => 'super-secret-wa-token',
        ]);

        $response->assertRedirect(route('admin.notifications.index', ['tab' => 'gateway']));
        $this->assertTrue(SystemSetting::isExternalNotificationsEnabled());
        $this->assertTrue(SystemSetting::isNotificationDryRun());
        $this->assertSame('after_response', SystemSetting::getNotificationDispatchMode());
        $this->assertTrue(SystemSetting::isUserNotificationSelfServiceAllowed());
        $this->assertSame('super-secret-wa-token', SystemSetting::getDecryptedWhatsappApiKey());

        $rawSetting = SystemSetting::where('key', 'wa_gateway_api_key_encrypted')->first();
        $this->assertNotNull($rawSetting);
        $this->assertNotSame('super-secret-wa-token', $rawSetting->value);

        // Test send with dry_run = true records sent status without HTTP request
        $testSendResponse = $this->actingAs($this->admin)->post(route('admin.notifications.test-send'), [
            'test_recipient' => '081234567890',
            'test_message' => 'Uji kirim dry-run',
        ]);

        $testSendResponse->assertRedirect(route('admin.notifications.index', ['tab' => 'gateway']));
        $testSendResponse->assertSessionHas('success');
        Http::assertNothingSent();

        $log = NotificationLog::where('event_key', 'system.test')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('6281234567890', $log->recipient_target);
        $this->assertSame('sent', $log->status);
        $this->assertStringContainsString('"dry_run":true', (string) $log->response_body);
    }

    public function test_admin_can_manage_events_user_preferences_multi_recipients_and_retry_failed_log(): void
    {
        $event = NotificationEvent::where('key', 'rkbmd.submitted')->firstOrFail();

        // Update template & toggle event
        $this->actingAs($this->admin)
            ->put(route('admin.notifications.events.update', $event), [
                'name' => 'RKBMD Masuk Custom',
                'description' => 'Template disesuaikan',
                'message_template' => 'Halo {penerima_tujuan}, ada berkas {nomor_permohonan} ({judul}).',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.notifications.index', ['tab' => 'events']));

        $this->assertSame('RKBMD Masuk Custom', $event->fresh()->name);

        $this->actingAs($this->admin)
            ->post(route('admin.notifications.events.toggle', $event))
            ->assertRedirect(route('admin.notifications.index', ['tab' => 'events']));
        $this->assertFalse($event->fresh()->is_active);

        $this->actingAs($this->admin)
            ->post(route('admin.notifications.events.toggle', $event))
            ->assertRedirect(route('admin.notifications.index', ['tab' => 'events']));
        $this->assertTrue($event->fresh()->is_active);

        // Kelola multi-recipient & preferensi user dari Admin UI
        $this->actingAs($this->admin)
            ->get(route('admin.notifications.users.edit', $this->operatorA))
            ->assertOk()
            ->assertSee($this->operatorA->name);

        $this->actingAs($this->admin)
            ->post(route('admin.notifications.users.recipients.store', $this->operatorA), [
                'channel' => 'whatsapp',
                'label' => 'HP Utama',
                'recipient' => '081111111111',
            ])
            ->assertRedirect(route('admin.notifications.users.edit', $this->operatorA));

        $this->actingAs($this->admin)
            ->post(route('admin.notifications.users.recipients.store', $this->operatorA), [
                'channel' => 'whatsapp',
                'label' => 'HP Cadangan',
                'recipient' => '082222222222',
                'is_primary' => '1',
            ])
            ->assertRedirect(route('admin.notifications.users.edit', $this->operatorA));

        $recipients = UserNotificationRecipient::where('user_id', $this->operatorA->id)->orderBy('id')->get();
        $this->assertCount(2, $recipients);
        $this->assertFalse((bool) $recipients[0]->is_primary);
        $this->assertTrue((bool) $recipients[1]->is_primary);
        $this->assertSame('6282222222222', $recipients[1]->recipient);

        $this->actingAs($this->admin)
            ->post(route('admin.notifications.users.recipients.toggle', [$this->operatorA, $recipients[0]]))
            ->assertRedirect(route('admin.notifications.users.edit', $this->operatorA));
        $this->assertFalse($recipients[0]->fresh()->is_active);

        $this->actingAs($this->admin)
            ->put(route('admin.notifications.users.preferences.update', $this->operatorA), [
                'notifications_enabled' => '1',
                'event_ids' => [$event->id],
            ])
            ->assertRedirect(route('admin.notifications.users.edit', $this->operatorA));

        $this->assertTrue($this->operatorA->fresh()->notifications_enabled);
        $this->assertTrue($this->operatorA->fresh()->hasNotificationEventEnabled($event->id));

        // Uji detail log JSON & retry failed log
        SystemSetting::set('wa_gateway_base_url', 'http://172.16.61.112');
        SystemSetting::set('wa_gateway_send_path', '/api/v1/send');
        SystemSetting::set('external_notifications_dry_run', false);
        SystemSetting::setWhatsappApiKey('retry-secret');

        $failedLog = NotificationLog::create([
            'notification_event_id' => $event->id,
            'event_key' => $event->key,
            'user_id' => $this->operatorA->id,
            'recipient_id' => $recipients[1]->id,
            'channel' => 'whatsapp',
            'recipient_target' => '6282222222222',
            'message' => 'Pesan gagal sebelumnya',
            'status' => 'failed',
            'http_status' => 502,
            'error_message' => 'Bad Gateway',
            'attempts' => 1,
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('admin.notifications.logs.show', $failedLog))
            ->assertOk()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('recipient_target', '6282222222222');

        Http::fake([
            'http://172.16.61.112/api/v1/send' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.notifications.logs.retry', $failedLog))
            ->assertRedirect(route('admin.notifications.index', ['tab' => 'logs']))
            ->assertSessionHas('success');

        $failedLog->refresh();
        $this->assertSame('sent', $failedLog->status);
        $this->assertSame(200, $failedLog->http_status);
        $this->assertSame(2, $failedLog->attempts);
    }

    public function test_user_can_manage_own_notification_preferences_and_multi_recipients_on_profile(): void
    {
        $event = NotificationEvent::where('key', 'rkbmd.submitted')->firstOrFail();

        $this->actingAs($this->operatorA)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Preferensi Notifikasi Eksternal (WhatsApp)');

        $this->actingAs($this->operatorA)
            ->post(route('profile.notifications.recipients.store'), [
                'channel' => 'whatsapp',
                'label' => 'HP Pribadi',
                'recipient' => '085611122233',
            ])
            ->assertRedirect(route('profile.edit'));

        $this->actingAs($this->operatorA)
            ->post(route('profile.notifications.recipients.store'), [
                'channel' => 'whatsapp',
                'label' => 'HP Ruangan',
                'recipient' => '085744455566',
            ])
            ->assertRedirect(route('profile.edit'));

        $recipients = UserNotificationRecipient::where('user_id', $this->operatorA->id)->orderBy('id')->get();
        $this->assertCount(2, $recipients);

        // User tidak boleh memodifikasi tujuan milik user lain
        $this->actingAs($this->operatorB)
            ->post(route('profile.notifications.recipients.toggle', $recipients[0]))
            ->assertStatus(404);

        $this->actingAs($this->operatorB)
            ->delete(route('profile.notifications.recipients.destroy', $recipients[0]))
            ->assertStatus(404);

        // Set primary & delete recipient milik sendiri
        $this->actingAs($this->operatorA)
            ->post(route('profile.notifications.recipients.primary', $recipients[1]))
            ->assertRedirect(route('profile.edit'));
        $this->assertTrue($recipients[1]->fresh()->is_primary);

        $this->actingAs($this->operatorA)
            ->delete(route('profile.notifications.recipients.destroy', $recipients[0]))
            ->assertRedirect(route('profile.edit'));
        $this->assertDatabaseMissing('user_notification_recipients', ['id' => $recipients[0]->id]);

        // Simpan preferensi self-service
        $this->actingAs($this->operatorA)
            ->put(route('profile.notifications.preferences.update'), [
                'notifications_enabled' => '1',
                'event_ids' => [$event->id],
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertTrue($this->operatorA->fresh()->notifications_enabled);
        $this->assertTrue($this->operatorA->fresh()->hasNotificationEventEnabled($event->id));
    }

    public function test_user_self_service_is_blocked_when_admin_disables_policy(): void
    {
        SystemSetting::set('notification_allow_user_self_service', false);
        $event = NotificationEvent::where('key', 'rkbmd.submitted')->firstOrFail();

        $this->actingAs($this->operatorA)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Mode Baca Saja');

        $this->actingAs($this->operatorA)
            ->put(route('profile.notifications.preferences.update'), [
                'notifications_enabled' => '1',
                'event_ids' => [$event->id],
            ])
            ->assertStatus(403);

        $this->actingAs($this->operatorA)
            ->post(route('profile.notifications.recipients.store'), [
                'channel' => 'whatsapp',
                'recipient' => '081234567890',
            ])
            ->assertStatus(403);
    }
}
