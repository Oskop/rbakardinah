<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Katalog Event & Template Pesan Notifikasi (Modular Lintas Fitur)
        Schema::create('notification_events', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('module')->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('default_channel')->default('whatsapp');
            $table->text('message_template');
            $table->json('available_variables')->nullable();
            $table->json('allowed_roles')->nullable();
            $table->timestamps();
        });

        // 2. Multi-Tujuan Penerima Notifikasi per User (1 user dapat memiliki > 1 tujuan)
        Schema::create('user_notification_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel')->default('whatsapp')->index();
            $table->string('label')->nullable();
            $table->string('recipient');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_primary')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'channel', 'recipient'], 'user_notif_recipient_unique');
        });

        // 3. Preferensi Langganan Event per User (Default: tidak berlangganan / false)
        Schema::create('user_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('notification_event_id')->constrained('notification_events')->cascadeOnDelete();
            $table->string('channel')->default('whatsapp');
            $table->boolean('is_enabled')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'notification_event_id', 'channel'], 'user_notif_pref_unique');
        });

        // 4. Riwayat & Audit Pengiriman Notifikasi Eksternal
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_event_id')->nullable()->constrained('notification_events')->nullOnDelete();
            $table->string('event_key')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained('user_notification_recipients')->nullOnDelete();
            $table->string('channel')->index();
            $table->string('recipient_target');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('message');
            $table->json('payload')->nullable();
            $table->string('status')->default('pending')->index(); // pending, sent, failed, skipped
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('response_body')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });

        $this->seedInitialRkbmdEvents();
        $this->seedInitialNotificationSettings();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('user_notification_preferences');
        Schema::dropIfExists('user_notification_recipients');
        Schema::dropIfExists('notification_events');

        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')->where('group', 'notifications')->delete();
        }
    }

    protected function seedInitialRkbmdEvents(): void
    {
        $now = now();
        $baseVars = [
            'nomor_permohonan' => 'Nomor tiket RKBMD (contoh: RKBMD/2026/11/0001)',
            'judul' => 'Judul perihal permohonan RKBMD',
            'tahun' => 'Tahun anggaran usulan',
            'pemohon' => 'Nama pegawai pemohon',
            'sub_unit_asal' => 'Nama sub-unit / unit asal pemohon',
            'sub_unit_tujuan' => 'Nama sub-unit / unit tujuan penerima',
            'penerima_tujuan' => 'Nama PIC tujuan saat ini',
            'jumlah_item' => 'Jumlah jenis barang yang diajukan',
            'status' => 'Status terkini permohonan RKBMD',
            'catatan' => 'Catatan atau deskripsi permohonan',
            'url' => 'Tautan langsung menuju halaman detail permohonan RKBMD',
        ];

        $events = [
            [
                'key' => 'rkbmd.submitted',
                'module' => 'rkbmd',
                'name' => 'Permohonan RKBMD Masuk',
                'description' => 'Dikirim kepada PIC tujuan dan anggota sub-unit kerja penerima (termasuk staf non-PIC yang mengaktifkan notifikasi), serta Supervisor/Admin terkait yang berlangganan saat permohonan baru diajukan.',
                'is_active' => true,
                'default_channel' => 'whatsapp',
                'message_template' => "📥 *PERMOHONAN RKBMD MASUK*\n\nNo. Tiket: *{nomor_permohonan}*\nJudul: {judul}\nPemohon: {pemohon} ({sub_unit_asal})\nTujuan: {sub_unit_tujuan} - PIC {penerima_tujuan}\nJumlah Item: {jumlah_item} jenis barang\nCatatan: {catatan}\n\nTinjau berkas:\n{url}",
                'available_variables' => json_encode($baseVars),
                'allowed_roles' => json_encode(['Operator', 'Supervisor', 'Administrator']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'rkbmd.forwarded',
                'module' => 'rkbmd',
                'name' => 'Permohonan RKBMD Dialihkan',
                'description' => 'Dikirim kepada sub-unit/PIC tujuan pengalihan baru dan sub-unit pemohon asli saat berkas RKBMD dialihkan.',
                'is_active' => true,
                'default_channel' => 'whatsapp',
                'message_template' => "↪️ *PERMOHONAN RKBMD DIALIHKAN*\n\nNo. Tiket: *{nomor_permohonan}*\nJudul: {judul}\nPemohon: {pemohon} ({sub_unit_asal})\nDialihkan oleh: {pengalih}\nTujuan Baru: {sub_unit_tujuan} - PIC {penerima_tujuan}\nAlasan Pengalihan: {alasan_pengalihan}\n\nTinjau berkas:\n{url}",
                'available_variables' => json_encode(array_merge($baseVars, [
                    'pengalih' => 'Nama operator yang mengalihkan berkas',
                    'alasan_pengalihan' => 'Alasan pengalihan permohonan RKBMD',
                ])),
                'allowed_roles' => json_encode(['Operator', 'Supervisor', 'Administrator']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'rkbmd.replied',
                'module' => 'rkbmd',
                'name' => 'Permohonan RKBMD Dibalas',
                'description' => 'Dikirim kepada pemohon asli, rekan sub-unit pemohon, dan operator yang pernah mengalihkan berkas saat PIC tujuan memberikan tanggapan keputusan.',
                'is_active' => true,
                'default_channel' => 'whatsapp',
                'message_template' => "💬 *BALASAN PERMOHONAN RKBMD*\n\nNo. Tiket: *{nomor_permohonan}*\nJudul: {judul}\nStatus Keputusan: *{status}*\nDitanggapi oleh: {penanggap} ({sub_unit_tujuan})\nCatatan Balasan: {catatan_balasan}\n\nLihat detail keputusan:\n{url}",
                'available_variables' => json_encode(array_merge($baseVars, [
                    'penanggap' => 'Nama PIC yang memberikan balasan',
                    'catatan_balasan' => 'Isi catatan balasan dari PIC tujuan',
                ])),
                'allowed_roles' => json_encode(['Operator', 'Supervisor', 'Administrator']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'rkbmd.reply_updated',
                'module' => 'rkbmd',
                'name' => 'Revisi Balasan Permohonan RKBMD',
                'description' => 'Dikirim kepada pemohon, rekan sub-unit pemohon, dan pengalih sebelumnya ketika PIC tujuan memperbarui isi balasan/status keputusan.',
                'is_active' => true,
                'default_channel' => 'whatsapp',
                'message_template' => "📝 *REVISI BALASAN RKBMD*\n\nNo. Tiket: *{nomor_permohonan}*\nJudul: {judul}\nStatus Terbaru: *{status}*\nDiperbarui oleh: {penanggap}\nCatatan Terbaru: {catatan_balasan}\n\nLihat detail:\n{url}",
                'available_variables' => json_encode(array_merge($baseVars, [
                    'penanggap' => 'Nama PIC yang memperbarui balasan',
                    'catatan_balasan' => 'Isi catatan balasan terbaru',
                ])),
                'allowed_roles' => json_encode(['Operator', 'Supervisor', 'Administrator']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('notification_events')->insertOrIgnore($events);
    }

    protected function seedInitialNotificationSettings(): void
    {
        if (!Schema::hasTable('system_settings')) {
            return;
        }

        $now = now();
        $settings = [
            [
                'key' => 'external_notifications_enabled',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'notifications',
                'label' => 'Aktifkan Notifikasi Eksternal Global',
                'description' => 'Sakelar utama pengiriman notifikasi ke gateway eksternal.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'external_notifications_dry_run',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'notifications',
                'label' => 'Mode Simulasi (Dry-Run)',
                'description' => 'Jika aktif, notifikasi disimulasikan dan dicatat di log tanpa memanggil API gateway eksternal.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'notification_dispatch_mode',
                'value' => 'after_response',
                'type' => 'string',
                'group' => 'notifications',
                'label' => 'Mode Pengiriman Antrean',
                'description' => 'after_response (otomatis setelah respons HTTP), queue (butuh queue:work), atau sync.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'notification_allow_user_self_service',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'notifications',
                'label' => 'Izinkan User Mengatur Notifikasi Pribadi',
                'description' => 'Jika aktif, setiap user dapat menambah nomor tujuan dan memilih langganan event di halaman Profil.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'wa_gateway_enabled',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'notifications',
                'label' => 'Aktifkan Channel WhatsApp Gateway',
                'description' => 'Mengaktifkan pengiriman melalui channel WhatsApp TemanErat Gateway.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'wa_gateway_base_url',
                'value' => 'http://172.16.61.112',
                'type' => 'string',
                'group' => 'notifications',
                'label' => 'Base URL WhatsApp Gateway',
                'description' => 'Alamat server TemanErat WhatsApp Gateway.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'wa_gateway_send_path',
                'value' => '/api/v1/send',
                'type' => 'string',
                'group' => 'notifications',
                'label' => 'Path Endpoint Kirim Gateway',
                'description' => 'Path endpoint API pengiriman pesan TemanErat.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'wa_gateway_timeout',
                'value' => '5',
                'type' => 'integer',
                'group' => 'notifications',
                'label' => 'Timeout Koneksi Gateway (Detik)',
                'description' => 'Batas waktu tunggu permintaan HTTP ke gateway eksternal.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'wa_gateway_api_key_encrypted',
                'value' => null,
                'type' => 'string',
                'group' => 'notifications',
                'label' => 'X-API-Key WhatsApp Gateway (Terenkripsi)',
                'description' => 'Opsional override X-API-Key melalui database secara terenkripsi. Jika kosong, menggunakan WA_GATEWAY_API_KEY di .env.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('system_settings')->insertOrIgnore($settings);
    }
};
