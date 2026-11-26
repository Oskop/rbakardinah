# Implementation Plan: Sistem Notifikasi Modular & Integrasi WhatsApp Gateway (Fokus Awal RKBMD)

Dokumen ini merancang arsitektur fitur notifikasi eksternal yang modular dan *extensible* pada aplikasi SIPAKAR, dengan implementasi tahap pertama pada **modul RKBMD** (*Permohonan Masuk*, *Permohonan Dialihkan*, *Permohonan Dibalas*, serta *Revisi Balasan*) menggunakan **TemanErat WhatsApp Gateway (`http://172.16.61.112/api/v1/send`)**.

Arsitektur dirancang agar:
1. **Modular (*Channel-Agnostic & Event-Driven*)**: Mudah menambah channel baru di masa depan (Email, Telegram, Webhook, dll.) serta mudah mendaftarkan event perubahan data dari modul lain (RBA, Pagu, Pengumuman, Validasi Supervisor) tanpa mengubah logika inti pengiriman.
2. **Konfigurasi Fleksibel Per-User dengan Default Nonaktif**: Setiap pengguna memiliki status master notifikasi dan preferensi langganan per-event dengan nilai bawaan **NONAKTIF (`false`)**, sehingga tidak ada notifikasi terkirim sebelum secara eksplisit diaktifkan.
3. **Multi-Tujuan Penerima dalam 1 User**: Satu akun pengguna dapat memiliki **lebih dari 1 tujuan penerima** (misalnya nomor WA pribadi + nomor WA cadangan/admin ruangan), dengan normalisasi nomor otomatis dan proteksi anti-duplikasi.
4. **Aman di Lingkungan Offline / Non-Gateway**: Dilengkapi master switch gateway, mode *Dry-Run*, batas *timeout* aman di luar transaksi DB, log riwayat pengiriman (`notification_logs`), dan pengujian penuh berbasis `Http::fake()`.

---

## 1. Gambaran Arsitektur Sistem

```mermaid
flowchart LR
    A["Trigger Event Bisnis\n(RkbmdController: store / forward / reply)"] -->|"DB::afterCommit()"| B["NotificationDispatcher\n(Cek Master Switch & Event Aktif)"]
    B --> C["Event Handler Registry\n(RkbmdSubmitted / Forwarded / Replied)"]
    C -->|"Filter Ruang Lingkup Data\n+ User Active\n+ User Notifications Enabled\n+ Event Subscription Enabled"| D["Kumpulkan Multi-Recipient\n(user_notification_recipients)"]
    D --> E["Render Template Pesan\n(Placeholder Dinamis)"]
    E --> F{"Dispatch Mode\n(after_response / queue / sync)"}
    F --> G["SendExternalNotificationJob"]
    G -->|"Channel Driver Registry"| H["TemanEratWhatsAppDriver\nPOST /api/v1/send\nHeader: X-API-Key"]
    G -->|"Catat Sukses / Gagal / Skipped"| I[("notification_logs\n(+ Tombol Retry Admin)")]
```

### Prinsip Isolasi Transaksi & Keamanan:
- Seluruh pemanggilan notifikasi dieksekusi melalui `DB::afterCommit(...)` setelah transaksi RKBMD berhasil tersimpan ke database. Kegagalan jaringan atau server gateway **tidak akan pernah menggagalkan/me-rollback** pengajuan maupun balasan RKBMD.
- `X-API-Key` tidak pernah dicatat dalam teks terbuka pada tabel `notification_logs` maupun file log Laravel.

---

## 2. Skema Basis Data Baru

Akan dibuat 4 tabel baru dan 1 kolom tambahan pada tabel `users`:

### A. Tambahan Kolom pada `users`
- `notifications_enabled` (`boolean`, default `false`) — *Master switch* per user. Selama bernilai `false`, user tidak akan menerima notifikasi eksternal apa pun meskipun mendaftarkan nomor atau event.

### B. Tabel `notification_events` (Katalog Event & Template Pesan)
Menyimpan daftar event yang tersedia lintas modul beserta template pesan yang dapat disesuaikan Admin dari UI:
- `id` (PK)
- `key` (`string`, unique, index) — Contoh: `rkbmd.submitted`, `rkbmd.forwarded`, `rkbmd.replied`, `rkbmd.reply_updated`
- `module` (`string`, index) — Contoh: `'rkbmd'` (ke depan: `'rba'`, `'announcement'`, dll.)
- `name` (`string`) — Contoh: `'Permohonan RKBMD Masuk'`
- `description` (`text`, nullable) — Penjelasan kapan event terpicu dan siapa target penerimanya
- `is_active` (`boolean`, default `true`) — Sakelar global per event di level sistem
- `default_channel` (`string`, default `'whatsapp'`)
- `message_template` (`text`) — Template default menggunakan placeholder seperti `{nomor_permohonan}`, `{judul}`, `{pemohon}`, `{sub_unit_asal}`, `{sub_unit_tujuan}`, `{status}`, `{catatan}`, `{url}`
- `available_variables` (`json`, nullable) — Metadata placeholder yang didukung event ini (ditampilkan sebagai panduan di form edit template Admin)
- `allowed_roles` (`json`, nullable) — Pembatasan role yang relevan untuk berlangganan event ini (misal `['Operator', 'Supervisor', 'Administrator']`)
- `timestamps`

### C. Tabel `user_notification_recipients` (Multi-Tujuan Per User)
Mendukung **banyak tujuan penerima** per 1 user serta lintas channel di masa depan:
- `id` (PK)
- `user_id` (FK ke `users.id`, `cascadeOnDelete`)
- `channel` (`string`, default `'whatsapp'`, index) — `'whatsapp'` (ke depan: `'email'`, `'telegram'`)
- `label` (`string`, nullable) — Contoh: `'HP Pribadi'`, `'WA Ruangan PDE'`, `'HP Koordinator'`
- `recipient` (`string`) — Contoh: `'6281234567890'` (otomatis dinormalisasi dari format `08...` / `+62...`)
- `is_active` (`boolean`, default `true`) — Bisa nonaktifkan sementara satu nomor tanpa menghapus data
- `is_primary` (`boolean`, default `false`)
- `created_by`, `updated_by` (nullable FK ke `users.id`, `nullOnDelete`)
- `timestamps`
- **Unique Index**: `['user_id', 'channel', 'recipient']` agar tidak terjadi pengiriman ganda ke nomor identik pada user yang sama.

### D. Tabel `user_notification_preferences` (Langganan Event Per User)
Mengatur event apa saja yang diaktifkan untuk masing-masing user (seluruh baris/ketidakhadiran baris bernilai **default NONAKTIF**):
- `id` (PK)
- `user_id` (FK ke `users.id`, `cascadeOnDelete`)
- `notification_event_id` (FK ke `notification_events.id`, `cascadeOnDelete`)
- `channel` (`string`, default `'whatsapp'`)
- `is_enabled` (`boolean`, default `false`)
- `updated_by` (nullable FK ke `users.id`, `nullOnDelete`)
- `timestamps`
- **Unique Index**: `['user_id', 'notification_event_id', 'channel']`

### E. Tabel `notification_logs` (Riwayat Pengiriman, Debug & Retry)
- `id` (PK)
- `notification_event_id` (nullable FK ke `notification_events.id`, `nullOnDelete`)
- `event_key` (`string`, index)
- `user_id` (nullable FK ke `users.id`, `nullOnDelete`) — Penerima internal
- `recipient_id` (nullable FK ke `user_notification_recipients.id`, `nullOnDelete`)
- `channel` (`string`, index)
- `recipient_target` (`string`) — Nomor/target tujuan saat dikirim
- `subject_type` (`string`, nullable) & `subject_id` (`unsignedBigInteger`, nullable) — Referensi entitas pemicu (misal `RkbmdSubmission`)
- `message` (`text`) — Teks pesan final hasil render
- `payload` (`json`, nullable) — Body JSON yang dikirim ke API gateway (tanpa header sensitif)
- `status` (`string`, index) — `'pending'`, `'sent'`, `'failed'`, `'skipped'`
- `http_status` (`unsignedSmallInteger`, nullable)
- `response_body` (`text`, nullable)
- `error_message` (`text`, nullable)
- `attempts` (`unsignedInteger`, default `0`)
- `sent_at` (`timestamp`, nullable)
- `triggered_by` (nullable FK ke `users.id`, `nullOnDelete`) — User pelaku aksi pemicu
- `timestamps`

---

## 3. Spesifikasi Integrasi WhatsApp Gateway (TemanErat)

### A. Konfigurasi `config/notifications.php` & `.env.example`
Memisahkan konfigurasi gateway agar selaras dengan pola `config/simrs_oidc.php`:
```php
return [
    'enabled' => env('EXTERNAL_NOTIFICATIONS_ENABLED', false), // Default sistem NONAKTIF sampai siap diaktifkannya
    'dry_run' => env('EXTERNAL_NOTIFICATIONS_DRY_RUN', false), // Simulasi tulis log tanpa tembak HTTP
    'dispatch_mode' => env('NOTIFICATION_DISPATCH_MODE', 'after_response'), // 'after_response' | 'queue' | 'sync'

    'channels' => [
        'whatsapp' => [
            'driver' => 'temanerat',
            'enabled' => env('WA_GATEWAY_ENABLED', false),
            'base_url' => env('WA_GATEWAY_BASE_URL', 'http://172.16.61.112'),
            'send_path' => env('WA_GATEWAY_SEND_PATH', '/api/v1/send'),
            'api_key' => env('WA_GATEWAY_API_KEY', ''),
            'timeout_seconds' => (int) env('WA_GATEWAY_TIMEOUT', 5),
        ],
    ],
];
```
*(Pengaturan runtime seperti toggle global, URL gateway, mode dry-run, dan override API key terenkripsi juga akan disinkronkan lewat `SystemSetting` di panel Admin sehingga Admin tidak wajib mengedit file `.env` untuk mengaktifkan/menonaktifkan fitur, sementara `.env` tetap menjadi fallback aman).*

### B. Kontrak Driver & Payload Request
1. **Interface `App\Services\Notifications\Contracts\NotificationChannelInterface`**:
   - Method `channelKey(): string`
   - Method `send(string $recipient, string $message, array $options = []): GatewayResponse`
   - Memudahkan penambahan channel lain (misalnya `EmailChannelDriver`, `TelegramChannelDriver`) di masa mendatang.
2. **Driver `App\Services\Notifications\Drivers\TemanEratWhatsAppDriver`**:
   - Normalisasi nomor tujuan Indonesia (`0812...` $\rightarrow$ `62812...`, `+62812...` $\rightarrow$ `62812...`).
   - Melakukan HTTP `POST` ke `{base_url}{send_path}` (`http://172.16.61.112/api/v1/send`):
     ```php
     Http::withHeaders([
         'X-API-Key' => $apiKey,
         'Accept' => 'application/json',
     ])
     ->timeout($timeout)
     ->post($url, [
         'channel' => 'whatsapp',
         'recipient' => $normalizedRecipient,
         'type' => 'text',
         'text' => $message,
     ]);
     ```
   - Jika `dry_run` aktif, driver tidak menembak endpoint jaringan melainkan mengembalikan status sukses simulasi agar pengujian end-to-end dan penulisan log dapat diaudit di mesin yang terisolasi dari `172.16.61.112`.

---

## 4. Event Registry & Aturan Penerima Awal (Modul RKBMD)

### A. Pola *Extensible Event Handler Registry*
Setiap event diwakili kelas handler kecil berbasis `NotificationEventHandlerInterface`:
- `eventKey(): string`
- `resolveCandidateUsers(Model $subject, array $context = []): Collection`
- `buildVariables(Model $subject, array $context = []): array`
- *(Opsional)* `resolveCustomMessage(...)` bila perlu menyesuaikan teks sesuai konteks.

Untuk menambahkan notifikasi fitur lain di masa depan (contoh: `rba.validated`, `rba.rejected`, `announcement.published`), developer cukup membuat 1 class handler baru dan mendaftarkannya di `NotificationEventRegistry` + mendaftarkan baris definisi event di `notification_events`.

### B. Pemetaan 4 Event Awal pada RKBMD (`RkbmdController.php`)

| Event Key | Pemicu Controller | Kandidat User yang Berhak Menerima *(Tetap Difilter Opt-In `is_enabled = true`)* | Placeholder Tersedia |
| :--- | :--- | :--- | :--- |
| **`rkbmd.submitted`** *(Permohonan Masuk)* | `RkbmdController::store()` | 1. Operator PIC Tujuan (`target_operator_id`)<br>2. Rekan Operator satu Sub-Unit Tujuan (`target_sub_unit_id`, atau `target_unit_id` jika non-sub-unit), `!= actor`<br>3. Supervisor Unit Tujuan (`target_unit_id`) & Administrator *(jika mereka opt-in)* | `{nomor_permohonan}`, `{judul}`, `{tahun}`, `{pemohon}`, `{sub_unit_asal}`, `{sub_unit_tujuan}`, `{penerima_tujuan}`, `{jumlah_item}`, `{catatan}`, `{status}`, `{url}` |
| **`rkbmd.forwarded`** *(Permohonan Dialihkan)* | `RkbmdController::forward()` | 1. PIC Tujuan Baru (`to_operator_id`) & rekan Sub-Unit Tujuan Baru (`!= actor`)<br>2. Pemohon Asli (`user_id`) & rekan Sub-Unit Pemohon (`!= actor`)<br>3. Supervisor Unit Asal/Tujuan Baru & Administrator *(jika opt-in)* | Sama seperti di atas + `{pengalih}`, `{alasan_pengalihan}` |
| **`rkbmd.replied`** *(Permohonan Dibalas)* | `RkbmdController::reply()` | 1. Pemohon Asli (`user_id`) & rekan Sub-Unit Pemohon (`!= actor`)<br>2. Operator Pengalih sebelumnya (berdasarkan `rkbmd_histories` dengan `action = 'Pengalihan'`, `!= actor`)<br>3. Supervisor Unit Pemohon/Penanggap & Administrator *(jika opt-in)* | Sama seperti di atas + `{penanggap}`, `{catatan_balasan}` |
| **`rkbmd.reply_updated`** *(Revisi Balasan RKBMD)* | `RkbmdController::updateReply()` | Sama dengan `rkbmd.replied` | Sama dengan `rkbmd.replied` |

> [!IMPORTANT]
> **Jaminan Anti-Spam & Scoping Data**:
> Seorang user hanya akan dikirimi pesan **jika dan hanya jika** memenuhi **seluruh** 5 syarat ini secara bersamaan:
> 1. Global notification gateway & event master berstatus **Aktif**.
> 2. User masuk dalam *candidate scope* event tersebut (tidak pernah menerima notif milik sub-unit/unit di luar hak aksesnya) dan bukan pelaku aksinya sendiri (`$candidate->id !== $actor->id`).
> 3. Akun user berstatus aktif (`$user->is_active === true`) dan master sakelar user aktif (`$user->notifications_enabled === true`).
> 4. User memiliki preferensi aktif (`is_enabled === true`) untuk event tersebut pada tabel `user_notification_preferences`.
> 5. User memiliki minimal 1 tujuan penerima aktif pada `user_notification_recipients` (jika user punya 3 nomor WA aktif, ketiganya menerima notifikasi secara terpisah dan masing-masing tercatat di `notification_logs`).

### Contoh Template Pesan Default RKBMD (`Permohonan Masuk`):
```text
📥 *PERMOHONAN RKBMD BARU*

No. Tiket: *{nomor_permohonan}*
Judul: {judul}
Pemohon: {pemohon} ({sub_unit_asal})
Tujuan: {sub_unit_tujuan} - {penerima_tujuan}
Jumlah Item: {jumlah_item} jenis barang
Catatan: {catatan}

Silakan tinjau berkas melalui tautan berikut:
{url}
```

---

## 5. Rencana Antarmuka (UI/UX) Manajemen Notifikasi

### A. Panel Manajemen Notifikasi Administrator (`admin.notifications.*`)
Diakses oleh Administrator melalui menu navbar **`🔔 Notifikasi`** (atau tautan dari *Pengaturan Sistem*):
1. **Pengaturan Gateway & Kebijakan Global**:
   - Sakelar Global Notifikasi (Default: **NONAKTIF**).
   - Mode Pengiriman (`after_response` / `queue` / `sync`) & Toggle **Mode Simulasi / Dry-Run**.
   - Konfigurasi WhatsApp Gateway TemanErat: Endpoint URL (`http://172.16.61.112/api/v1/send`), `X-API-Key` (tersimpan terenkripsi / tampil termasking), Request Timeout.
   - Kebijakan Self-Service User: Apakah user non-admin diizinkan menambah nomor tujuan & mengatur preferensi event di halaman `/profile` miliknya.
   - **Widget Test Kirim Pesan Manual**: Input nomor tujuan + pesan uji coba untuk menguji koneksi langsung saat aplikasi sudah berjalan di jaringan RS.
2. **Manajemen Event & Template Pesan**:
   - Daftar event dikelompokkan per modul (saat ini: *Modul RKBMD*).
   - Toggle aktif/nonaktif per event secara global.
   - Modal/Form Edit Template Pesan + daftar *clickable badge* variabel `{placeholder}` yang tersedia agar Admin mudah merangkai format pesan WhatsApp.
3. **Konfigurasi User, Multi-Tujuan & Preferensi Event**:
   - Tabel daftar seluruh pengguna (searchable & filter unit/role) menampilkan status master user (`Aktif`/`Nonaktif`, default Nonaktif), jumlah nomor tujuan aktif, serta jumlah event yang diaktifkan.
   - Halaman/Modal **Kelola Notifikasi User** (juga dapat diakses langsung dari halaman `admin/users/{user}/edit`):
     - Toggle Master `Aktifkan Notifikasi untuk User Ini` (`notifications_enabled`).
     - **Manajemen Multi-Tujuan Penerima (`user_notification_recipients`)**: Tambah/edit/hapus/toggle beberapa nomor WhatsApp atau tujuan lain (dengan label penanda, misal *"HP Utama"*, *"HP Ruangan"*, *"WA Cadangan"*).
     - **Checklist Langganan Event (`user_notification_preferences`)**: Centang event apa saja yang akan memicu notifikasi ke user tersebut (seluruhnya default tidak dicentang).
4. **Log Pengiriman Notifikasi (`notification_logs`)**:
   - Filter berdasarkan status (`sent`, `failed`, `skipped`, `pending`), event, user penerima, tanggal.
   - Modal detail menampilkan pesan terkirim, payload request (tanpa API key), kode HTTP & isi respons dari gateway, serta pesan error jika gagal.
   - Tombol **Kirim Ulang (*Retry*)** pada entri yang berstatus `failed`.

### B. Integrasi di Halaman User Edit Admin & Profil User (`/profile`)
- **`resources/views/admin/users/edit.blade.php`**: Ditambahkan kartu ringkas status notifikasi user dengan tautan cepat menuju konfigurasi tujuan & preferensi notifikasi user tersebut (atau langsung bagian kelola di tempat).
- **`resources/views/profile/edit.blade.php`**: Ditambahkan section **"Pengaturan Notifikasi Pribadi"** (hanya mengizinkan perubahan apabila kebijakan global Admin mengizinkan; jika dikunci oleh Admin, user tetap bisa melihat status tujuan/event miliknya secara Read-Only). Tetap memegang prinsip **default nonaktif**.

---

## 6. Rencana Berkas yang Akan Dibuat / Dimodifikasi

| Kelompok | Berkas |
| :--- | :--- |
| **Config & Env** | `config/notifications.php`, `.env.example` |
| **Migrations** | `database/migrations/..._add_notifications_enabled_to_users_table.php`, `database/migrations/..._create_notification_architecture_tables.php` (membuat `notification_events`, `user_notification_recipients`, `user_notification_preferences`, `notification_logs` beserta *seed* awal 4 event RKBMD) |
| **Models** | `app/Models/NotificationEvent.php`, `app/Models/UserNotificationRecipient.php`, `app/Models/UserNotificationPreference.php`, `app/Models/NotificationLog.php`, pembaruan relasi pada `app/Models/User.php` |
| **Services, Drivers, Jobs** | `app/Services/Notifications/Contracts/NotificationChannelInterface.php`, `NotificationEventHandlerInterface.php`, `GatewayResponse.php`, `Drivers/TemanEratWhatsAppDriver.php`, `Events/AbstractRkbmdEventHandler.php`, `Events/RkbmdSubmittedHandler.php`, `Events/RkbmdForwardedHandler.php`, `Events/RkbmdRepliedHandler.php`, `Events/RkbmdReplyUpdatedHandler.php`, `NotificationEventRegistry.php`, `NotificationDispatcher.php`, `app/Jobs/SendExternalNotificationJob.php` |
| **Controllers & Views** | `app/Http/Controllers/Admin/NotificationManagementController.php`, pembaruan `app/Http/Controllers/Operator/RkbmdController.php` & `ProfileController.php`, routes di `routes/web.php`, views di `resources/views/admin/notifications/*`, `resources/views/layouts/navigation.blade.php`, `resources/views/profile/*`, `resources/views/admin/users/edit.blade.php` |
| **Tests** | `tests/Feature/Notifications/RkbmdNotificationIntegrationTest.php`, `tests/Feature/Notifications/AdminNotificationManagementTest.php`, `tests/Unit/Services/Notifications/TemanEratWhatsAppDriverTest.php` |
| **Docs** | `documentation/..._walkthrough_*.md` & artifact `walkthrough.md` |

---

## 7. Rencana Pengujian & Verifikasi (Tanpa Butuh Akses ke `172.16.61.112`)

Karena host pengembangan saat ini belum terhubung ke jaringan gateway `172.16.61.112`, seluruh verifikasi dilakukan secara komprehensif melalui simulasi terisolasi:

1. **Unit Test Driver TemanErat (`Http::fake()`)**:
   - Memverifikasi normalisasi nomor (`08123...` $\rightarrow$ `628123...`, `+62812-34...` $\rightarrow$ `6281234...`).
   - Memverifikasi request `Http::assertSent()` mengirim tepat ke `http://172.16.61.112/api/v1/send`, dengan header `X-API-Key` dan body JSON `{"channel": "whatsapp", "recipient": "6281234567890", "type": "text", "text": "..."}`.
   - Memverifikasi penanganan graceful saat HTTP timeout / 4xx / 5xx gateway (tidak memicu unhandled crash, status tercatat `'failed'` beserta `error_message`).
2. **Feature Test Alur Lengkap RKBMD + Preferensi User + Multi-Tujuan**:
   - Memastikan user baru secara **default tidak menerima notifikasi** (`notifications_enabled = false`, belum ada preferensi aktif).
   - Menguji user dengan **2–3 nomor tujuan WA aktif** menerima pengiriman untuk setiap nomor tujuannya pada event `rkbmd.submitted`, `rkbmd.forwarded`, dan `rkbmd.replied`.
   - Memastikan pengisoliran sub-unit/unit tetap terjaga: user dari sub-unit lain yang tidak terkait tidak dikirimi notifikasi meskipun preferensinya aktif.
   - Memastikan jika gateway down (`Http::fake` mengembalikan `500` atau melempar ConnectionException), aksi `store`/`forward`/`reply` RKBMD **tetap sukses 100%** dan kegagalan pengiriman tercatat rapi di `notification_logs` serta dapat di-*retry* oleh Admin.
3. **Feature Test Manajemen Admin & Self-Service Profile**:
   - Pengujian CRUD multi-recipient per user, toggle per-user, toggle event preference, edit template event, dan filter/retry `notification_logs`, serta proteksi otorisasi role Non-Admin (403 Forbidden).

---

## 8. Keputusan Desain Terkonfirmasi (Review User 26 Nov 2026)

Berdasarkan konfirmasi review pengguna:
1. **Mode Pengiriman Antrean (`NOTIFICATION_DISPATCH_MODE`)**: Default menggunakan **`after_response`** (terkirim otomatis setelah HTTP response ke user selesai tanpa wajib menyalakan daemon `php artisan queue:work`), dan tetap dapat dialihkan ke **`queue`** atau **`sync`** melalui pengaturan Admin / `.env`.
2. **Hak Pengaturan Self-Service User (`/profile`)**: **Diizinkan** secara default (`notification_allow_user_self_service = true`) sehingga masing-masing user (Operator, Supervisor, Administrator) dapat mengelola sendiri toggle notifikasi akunnya, menambahkan lebih dari 1 tujuan penerima, dan memilih langganan event yang relevan (dengan tetap memegang prinsip **default nonaktif**), serta dapat dikontrol oleh Administrator.
3. **Kandidat Penerima `rkbmd.submitted` di Sub-Unit Tujuan**: **Staf non-PIC** dalam sub-unit kerja tujuan ikut dijadikan kandidat penerima potensial apabila akun dan event `rkbmd.submitted` milik staf tersebut secara sadar diaktifkan (opt-in).
