<?php

namespace Tests\Feature\Notifications;

use App\Models\MasterBarang;
use App\Models\NotificationEvent;
use App\Models\NotificationLog;
use App\Models\RkbmdSubmission;
use App\Models\SubUnit;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Models\UserNotificationRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RkbmdNotificationIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected Unit $unitPDE;
    protected SubUnit $subUnitPDE;
    protected User $userPDE;
    protected User $userDhimas;
    protected User $spvPDE;

    protected Unit $unitRajal;
    protected SubUnit $subUnitJantung;
    protected User $perawatA;
    protected User $perawatB;

    protected Unit $unitLogistik;
    protected SubUnit $subUnitLogistik;
    protected User $operatorLogistik;

    protected Unit $unitLain;
    protected SubUnit $subUnitLain;
    protected User $operatorLain;

    protected MasterBarang $barang;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // Unit & Sub-Unit PDE
        $this->unitPDE = Unit::create(['code' => 'PDE', 'name' => 'Instalasi PDE', 'is_active' => true]);
        $this->subUnitPDE = SubUnit::create([
            'unit_id' => $this->unitPDE->id,
            'name' => 'Sub-Unit PDE',
            'code' => 'PDE01',
            'is_active' => true,
        ]);

        $this->userPDE = User::factory()->create([
            'name' => 'PIC PDE',
            'role' => 'Operator',
            'unit_id' => $this->unitPDE->id,
            'sub_unit_id' => $this->subUnitPDE->id,
            'can_propose' => true,
            'is_active' => true,
        ]);

        $this->userDhimas = User::factory()->create([
            'name' => 'Staf PDE Non-PIC',
            'role' => 'Operator',
            'unit_id' => $this->unitPDE->id,
            'sub_unit_id' => $this->subUnitPDE->id,
            'can_propose' => false,
            'is_active' => true,
        ]);

        $this->spvPDE = User::factory()->create([
            'name' => 'Supervisor PDE',
            'role' => 'Supervisor',
            'unit_id' => $this->unitPDE->id,
            'is_active' => true,
        ]);

        // Unit & Sub-Unit Poli Jantung (Pemohon)
        $this->unitRajal = Unit::create(['code' => 'IRJ', 'name' => 'Instalasi Rawat Jalan', 'is_active' => true]);
        $this->subUnitJantung = SubUnit::create([
            'unit_id' => $this->unitRajal->id,
            'name' => 'Poliklinik Jantung',
            'code' => 'PJ01',
            'is_active' => true,
        ]);

        $this->perawatA = User::factory()->create([
            'name' => 'Perawat A',
            'role' => 'Operator',
            'unit_id' => $this->unitRajal->id,
            'sub_unit_id' => $this->subUnitJantung->id,
            'can_propose' => false,
            'is_active' => true,
        ]);

        $this->perawatB = User::factory()->create([
            'name' => 'Perawat B',
            'role' => 'Operator',
            'unit_id' => $this->unitRajal->id,
            'sub_unit_id' => $this->subUnitJantung->id,
            'can_propose' => false,
            'is_active' => true,
        ]);

        // Unit & Sub-Unit Logistik (Target pengalihan)
        $this->unitLogistik = Unit::create(['code' => 'LOG', 'name' => 'Instalasi Logistik', 'is_active' => true]);
        $this->subUnitLogistik = SubUnit::create([
            'unit_id' => $this->unitLogistik->id,
            'name' => 'Sub-Unit Logistik',
            'code' => 'LOG01',
            'is_active' => true,
        ]);

        $this->operatorLogistik = User::factory()->create([
            'name' => 'Operator Logistik',
            'role' => 'Operator',
            'unit_id' => $this->unitLogistik->id,
            'sub_unit_id' => $this->subUnitLogistik->id,
            'can_propose' => true,
            'is_active' => true,
        ]);

        // Unit lain yang tidak terlibat
        $this->unitLain = Unit::create(['code' => 'FAR', 'name' => 'Instalasi Farmasi', 'is_active' => true]);
        $this->subUnitLain = SubUnit::create([
            'unit_id' => $this->unitLain->id,
            'name' => 'Sub-Unit Farmasi',
            'code' => 'FAR01',
            'is_active' => true,
        ]);

        $this->operatorLain = User::factory()->create([
            'name' => 'Operator Farmasi',
            'role' => 'Operator',
            'unit_id' => $this->unitLain->id,
            'sub_unit_id' => $this->subUnitLain->id,
            'can_propose' => true,
            'is_active' => true,
        ]);

        $this->barang = MasterBarang::create([
            'kode_barang' => '1.1.7.01.01.01.099',
            'nama_barang' => 'Kabel Jaringan UTP Cat6',
            'satuan' => 'Roll',
            'is_active' => true,
        ]);
    }

    protected function enableGlobalWhatsappGateway(): void
    {
        SystemSetting::set('external_notifications_enabled', true);
        SystemSetting::set('external_notifications_dry_run', false);
        SystemSetting::set('notification_dispatch_mode', 'after_response');
        SystemSetting::set('wa_gateway_enabled', true);
        SystemSetting::set('wa_gateway_base_url', 'http://172.16.61.112');
        SystemSetting::set('wa_gateway_send_path', '/api/v1/send');
        SystemSetting::setWhatsappApiKey('test-gateway-key');
    }

    protected function optInUser(User $user, array $eventKeys, array $recipients): void
    {
        $user->update(['notifications_enabled' => true]);

        foreach ($recipients as $index => $rec) {
            $phone = is_array($rec) ? $rec['recipient'] : $rec;
            $isActive = is_array($rec) ? ($rec['is_active'] ?? true) : true;
            $label = is_array($rec) ? ($rec['label'] ?? 'HP') : 'HP';

            UserNotificationRecipient::create([
                'user_id' => $user->id,
                'channel' => 'whatsapp',
                'label' => $label,
                'recipient' => $phone,
                'is_active' => $isActive,
                'is_primary' => $index === 0,
            ]);
        }

        $events = NotificationEvent::whereIn('key', $eventKeys)->get();
        foreach ($events as $event) {
            UserNotificationPreference::create([
                'user_id' => $user->id,
                'notification_event_id' => $event->id,
                'channel' => 'whatsapp',
                'is_enabled' => true,
            ]);
        }
    }

    protected function submitRkbmdAsPerawatA(string $title = 'Pengadaan Kabel Jaringan Poli Jantung'): RkbmdSubmission
    {
        $pdf = UploadedFile::fake()->create('memo_jantung.pdf', 100, 'application/pdf');

        $response = $this->actingAs($this->perawatA)->post(route('operator.rkbmd.store'), [
            'target_operator_id' => $this->userPDE->id,
            'title' => $title,
            'year' => 2026,
            'attachment' => $pdf,
            'items' => [
                [
                    'master_barang_id' => $this->barang->id,
                    'volume' => 2,
                    'satuan' => 'Roll',
                ],
            ],
        ]);

        $response->assertSessionHasNoErrors();

        return RkbmdSubmission::latest('id')->firstOrFail();
    }

    public function test_notifications_default_to_disabled_creating_zero_logs_and_zero_http_calls(): void
    {
        Http::fake();

        // 1. Default sistem nonaktif & user nonaktif -> tidak ada request maupun log
        $this->submitRkbmdAsPerawatA('RKBMD Default Off 1');

        $this->assertSame(0, NotificationLog::count());
        Http::assertNothingSent();

        // 2. Global dinyalakan, tapi seluruh user masih default notifications_enabled = false
        $this->enableGlobalWhatsappGateway();
        UserNotificationRecipient::create([
            'user_id' => $this->userPDE->id,
            'channel' => 'whatsapp',
            'recipient' => '081111111111',
            'is_active' => true,
            'is_primary' => true,
        ]);

        $this->submitRkbmdAsPerawatA('RKBMD User Default Opt-Out');

        $this->assertSame(0, NotificationLog::count());
        Http::assertNothingSent();
    }

    public function test_rkbmd_submitted_notifies_opted_in_pic_multi_recipients_and_non_pic_staff_excluding_actor(): void
    {
        $this->enableGlobalWhatsappGateway();
        Http::fake([
            'http://172.16.61.112/api/v1/send' => Http::response(['status' => 'ok'], 200),
        ]);

        // PIC PDE punya 2 tujuan aktif + 1 nonaktif
        $this->optInUser($this->userPDE, ['rkbmd.submitted'], [
            ['recipient' => '081111111111', 'is_active' => true, 'label' => 'HP Utama'],
            ['recipient' => '082222222222', 'is_active' => true, 'label' => 'HP Cadangan'],
            ['recipient' => '083333333333', 'is_active' => false, 'label' => 'HP Lama'],
        ]);

        // Staf non-PIC di sub-unit PDE yang memilih opt-in harus menerima
        $this->optInUser($this->userDhimas, ['rkbmd.submitted'], ['084444444444']);

        // Supervisor PDE aktif notifikasi, tetapi hanya berlangganan rkbmd.forwarded (bukan submitted)
        $this->optInUser($this->spvPDE, ['rkbmd.forwarded'], ['085555555555']);

        // Pelaku pengajuan (perawatA) meski opt-in tidak boleh mendapat notifikasi aksinya sendiri
        $this->optInUser($this->perawatA, ['rkbmd.submitted'], ['086666666666']);

        // Unit lain yang tidak relevan
        $this->optInUser($this->operatorLain, ['rkbmd.submitted'], ['087777777777']);

        $submission = $this->submitRkbmdAsPerawatA('Pengadaan Switch Core PDE');

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => $r->data()['recipient'] === '6281111111111' && str_contains($r->data()['text'], 'Pengadaan Switch Core PDE'));
        Http::assertSent(fn (Request $r) => $r->data()['recipient'] === '6282222222222');
        Http::assertSent(fn (Request $r) => $r->data()['recipient'] === '6284444444444');

        $sentTargets = NotificationLog::orderBy('id')->pluck('recipient_target')->all();
        sort($sentTargets);
        $this->assertSame(['6281111111111', '6282222222222', '6284444444444'], $sentTargets);
        $this->assertSame(3, NotificationLog::where('status', 'sent')->where('subject_id', $submission->id)->count());
    }

    public function test_rkbmd_forwarded_replied_and_reply_updated_notify_expected_parties(): void
    {
        $this->enableGlobalWhatsappGateway();
        Http::fake([
            'http://172.16.61.112/api/v1/send' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->optInUser($this->perawatA, ['rkbmd.forwarded', 'rkbmd.replied', 'rkbmd.reply_updated'], ['081200000001']);
        $this->optInUser($this->perawatB, ['rkbmd.replied'], ['081200000002']);
        $this->optInUser($this->userPDE, ['rkbmd.replied'], ['081200000003']);
        $this->optInUser($this->operatorLogistik, ['rkbmd.forwarded'], ['081200000004']);

        $submission = $this->submitRkbmdAsPerawatA('Pengadaan UPS Server');

        // 1. PIC PDE mengalihkan permohonan ke Operator Logistik
        $this->actingAs($this->userPDE)->post(route('operator.rkbmd.forward', $submission), [
            'new_target_operator_id' => $this->operatorLogistik->id,
            'forward_reason' => 'Diteruskan ke Logistik untuk pengadaan UPS.',
        ])->assertSessionHasNoErrors();

        $forwardedLogs = NotificationLog::where('event_key', 'rkbmd.forwarded')->get();
        $forwardedTargets = $forwardedLogs->pluck('recipient_target')->sort()->values()->all();
        $this->assertSame(['6281200000001', '6281200000004'], $forwardedTargets);
        $this->assertStringContainsString('Diteruskan ke Logistik', (string) $forwardedLogs->first()->message);

        // 2. Operator Logistik membalas permohonan -> pemohon, rekan pemohon, & pengalih sebelumnya ternotifikasi
        $this->actingAs($this->operatorLogistik)->post(route('operator.rkbmd.reply', $submission), [
            'status' => 'Dipenuhi',
            'reply_notes' => 'UPS disetujui pada triwulan 2.',
        ])->assertSessionHasNoErrors();

        $repliedLogs = NotificationLog::where('event_key', 'rkbmd.replied')->get();
        $repliedTargets = $repliedLogs->pluck('recipient_target')->sort()->values()->all();
        $this->assertSame(['6281200000001', '6281200000002', '6281200000003'], $repliedTargets);
        $this->assertStringContainsString('UPS disetujui pada triwulan 2.', (string) $repliedLogs->first()->message);

        // 3. Operator Logistik mengedit balasan
        $this->actingAs($this->operatorLogistik)->put(route('operator.rkbmd.reply.update', $submission), [
            'status' => 'Dipenuhi Sebagian',
            'reply_notes' => 'Revisi volume menjadi 1 unit UPS.',
        ])->assertSessionHasNoErrors();

        $replyUpdatedLogs = NotificationLog::where('event_key', 'rkbmd.reply_updated')->get();
        $this->assertCount(1, $replyUpdatedLogs);
        $this->assertSame('6281200000001', $replyUpdatedLogs->first()->recipient_target);
        $this->assertStringContainsString('Revisi volume menjadi 1 unit UPS.', (string) $replyUpdatedLogs->first()->message);
    }

    public function test_gateway_failure_does_not_rollback_rkbmd_submission(): void
    {
        $this->enableGlobalWhatsappGateway();
        Http::fake([
            '*' => Http::response(['message' => 'Gateway down'], 500),
        ]);

        $this->optInUser($this->userPDE, ['rkbmd.submitted'], ['081199998888']);

        $submission = $this->submitRkbmdAsPerawatA('Permohonan Tetap Tersimpan');

        $this->assertDatabaseHas('rkbmd_submissions', ['id' => $submission->id]);

        $log = NotificationLog::where('subject_id', $submission->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('failed', $log->status);
        $this->assertSame(500, $log->http_status);
        $this->assertSame('Gateway down', $log->error_message);
    }
}
