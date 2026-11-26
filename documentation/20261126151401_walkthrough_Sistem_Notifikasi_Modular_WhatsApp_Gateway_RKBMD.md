# Walkthrough: Arsitektur Notifikasi Modular & Integrasi WhatsApp Gateway RKBMD

Dokumen ini merangkum implementasi fitur notifikasi eksternal modular beserta integrasi awal **TemanErat WhatsApp Gateway** (`POST /api/v1/send`) untuk siklus transaksi **RKBMD**, lengkap dengan manajemen terpusat di Admin Panel maupun pengelolaan mandiri (*self-service*) oleh pengguna.

---

## 1. Ringkasan Keputusan Arsitektur

Sesuai konfirmasi kebutuhan:
1. **Default Nonaktif (*Strict Opt-In*)**:
   - Sakelar global (`external_notifications_enabled`), sakelar master per akun (`users.notifications_enabled`), dan langganan event per user (`user_notification_preferences.is_enabled`) seluruhnya bernilai `false` secara bawaan.
   - Tidak ada pesan maupun request HTTP yang keluar sampai Administrator mengaktifkan gateway dan pengguna (atau Admin) secara eksplisit mengaktifkan notifikasi akun beserta event pilihannya.
2. **Mode Dispatch Default `'after_response'`**:
   - Notifikasi dieksekusi lewat `SendExternalNotificationJob::dispatchAfterResponse(...)` setelah respons HTTP dikirim ke browser, sehingga tidak membutuhkan *queue worker* terpisah maupun memblokir waktu muat halaman — namun tetap mendukung mode `queue` dan `sync` melalui konfigurasi `.env` / Admin UI.
3. **Multi-Tujuan Penerima per User**:
   - Satu akun user dapat mendaftarkan lebih dari 1 nomor WhatsApp / JID grup (`user_notification_recipients`) dengan dukungan label, penanda utama (`is_primary`), toggle aktif/nonaktif, dan deduplikasi otomatis per pengiriman.
4. **Dukungan Self-Service & Kebijakan Admin**:
   - Secara bawaan (`notification_allow_user_self_service = true`), setiap pengguna dapat mengelola sendiri sakelar notifikasi, nomor tujuan, dan langganan event di halaman Profil (`/profile#notifications`). Administrator tetap dapat membatasi kebijakan ini ke mode baca-saja kapan saja.
5. **Kandidat Staf Non-PIC Sub-Unit Tujuan**:
   - Pada event RKBMD masuk (`rkbmd.submitted`), kandidat penerima mencakup PIC tujuan sekaligus seluruh Operator/staf non-PIC aktif pada sub-unit kerja tujuan dan Administrator/Supervisor relevan — dengan syarat mutlak tetap **hanya dikirim kepada user yang melakukan opt-in**. Aktor pemicu transaksi dikecualikan agar tidak menerima notifikasi atas aksinya sendiri.

---

## 2. Perubahan Basis Data & Konfigurasi

| Berkas | Tujuan & Detail |
|---|---|
| [config/notifications.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/notifications.php) | Konfigurasi runtime global (`enabled`, `dry_run`, `dispatch_mode`, `allow_user_self_service`) dan driver channel `whatsapp`. |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Variabel lingkungan baru (`EXTERNAL_NOTIFICATIONS_*`, `NOTIFICATION_DISPATCH_MODE`, `NOTIFICATION_ALLOW_USER_SELF_SERVICE`, `WA_GATEWAY_*`). |
| [2026_11_26_141500_add_notifications_enabled_to_users_table.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/migrations/2026_11_26_141500_add_notifications_enabled_to_users_table.php) | Menambahkan kolom `notifications_enabled` (`boolean`, default `false`) pada tabel `users`. |
| [2026_11_26_141600_create_notification_architecture_tables.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/migrations/2026_11_26_141600_create_notification_architecture_tables.php) | Membuat tabel `notification_events`, `user_notification_recipients`, `user_notification_preferences`, dan `notification_logs`; melakukan seeding 4 event awal modul `rkbmd` (`rkbmd.submitted`, `rkbmd.forwarded`, `rkbmd.replied`, `rkbmd.reply_updated`) serta kunci `system_settings` grup `notifications`. |

---

## 3. Lapisan Model, Layanan Inti & Integrasi RKBMD

- **Model**:
  - [NotificationEvent.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/NotificationEvent.php): pemeriksaan otorisasi role (`allowsRole()`) serta rendering placeholder pesan dinamis (`renderMessage()`).
  - [UserNotificationRecipient.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/UserNotificationRecipient.php): normalisasi otomatis format `08...`/`8...` menjadi `628...` dan mempertahankan JID grup berakhiran `@...` melalui `normalizeRecipient()` pada hook `saving`.
  - [UserNotificationPreference.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/UserNotificationPreference.php) & [NotificationLog.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/NotificationLog.php): penyimpanan langganan per event serta pencatatan riwayat pengiriman (`payload`, `http_status`, `response_body`, `error_message`, `attempts`).
  - [User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php) & [SystemSetting.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/SystemSetting.php): relasi tujuan/preferensi, helper konfigurasi aman (`getSafe()`), serta enkripsi `X-API-Key` WhatsApp Gateway (`setWhatsappApiKey()`, `getDecryptedWhatsappApiKey()`, `getMaskedWhatsappApiKey()`).
- **Arsitektur Driver, Registry, Dispatcher & Job**:
  - Kontrak [NotificationChannelInterface.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Contracts/NotificationChannelInterface.php), [NotificationEventHandlerInterface.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Contracts/NotificationEventHandlerInterface.php), dan DTO [GatewayResponse.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/GatewayResponse.php).
  - Driver WhatsApp [TemanEratWhatsAppDriver.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Drivers/TemanEratWhatsAppDriver.php): mengirim HTTP `POST` dengan header `X-API-Key` dan payload `{"channel":"whatsapp","recipient":"...","type":"text","text":"..."}`, mendukung mode `dry_run` tanpa panggilan jaringan, serta menangani timeout/HTTP error tanpa melempar exception keluar.
  - Event handlers RKBMD: [AbstractRkbmdEventHandler.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Events/AbstractRkbmdEventHandler.php), [RkbmdSubmittedHandler.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Events/RkbmdSubmittedHandler.php), [RkbmdForwardedHandler.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Events/RkbmdForwardedHandler.php), [RkbmdRepliedHandler.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Events/RkbmdRepliedHandler.php), dan [RkbmdReplyUpdatedHandler.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/Events/RkbmdReplyUpdatedHandler.php).
  - Orchestration & Shared Settings: [NotificationEventRegistry.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/NotificationEventRegistry.php), [NotificationDispatcher.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/NotificationDispatcher.php), [UserNotificationSettingsService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Notifications/UserNotificationSettingsService.php), [SendExternalNotificationJob.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Jobs/SendExternalNotificationJob.php), dan registrasi singleton di [AppServiceProvider.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Providers/AppServiceProvider.php).
- **Hook Controller RKBMD**:
  - [RkbmdController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Operator/RkbmdController.php) memicu `NotificationDispatcher::dispatch()` tepat setelah `DB::transaction(...)` selesai pada aksi `store()`, `reply()`, `updateReply()`, dan `forward()`.

---

## 4. Antarmuka Pengguna (Admin Panel & Profil Mandiri)

- **Controller & Routing**:
  - [routes/web.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/web.php): rute `admin.notifications.*` (hanya Administrator) dan `profile.notifications.*` (semua user login).
  - [NotificationManagementController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/NotificationManagementController.php): pengaturan gateway, uji kirim manual, toggle/edit template event, matriks preferensi & multi-tujuan user, inspeksi JSON detail log, serta retry pengiriman gagal.
  - [NotificationPreferenceController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/NotificationPreferenceController.php) & [ProfileController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/ProfileController.php): pengelolaan mandiri di Profil dengan validasi kepemilikan (*abort 404* lintas akun) serta proteksi kebijakan `notification_allow_user_self_service` (*abort 403*).
  - [UserController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/UserController.php): memuat ringkasan jumlah tujuan & event aktif saat edit user.
- **Tampilan Blade**:
  - Komponen bersama [user-notification-manager.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-notification-manager.blade.php) digunakan ulang oleh [notification-preferences-form.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/profile/partials/notification-preferences-form.blade.php) di [profile/edit.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/profile/edit.blade.php) serta oleh halaman Admin [user-edit.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/notifications/user-edit.blade.php).
  - Konsol Admin 4 tab di [admin/notifications/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/notifications/index.blade.php) dilengkapi modal edit template event dan modal inspeksi detail log pengiriman.
  - Tautan navigasi dan pintasan ditambahkan pada [navigation.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/navigation.blade.php), [admin/settings/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/settings/index.blade.php), dan [admin/users/edit.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/edit.blade.php).

---

## 5. Verifikasi Pengujian & Build

> [!NOTE]
> Sesuai informasi jaringan, endpoint live `http://172.16.61.112` tidak dapat dijangkau dari host pengembangan ini, sehingga seluruh pengujian HTTP Gateway dijalankan menggunakan `Http::fake()`. Pengujian end-to-end dengan jaringan gateway asli perlu diverifikasi ulang melalui tombol **Uji Kirim Manual** atau mode **Dry-Run** setelah deploy ke server tujuan.

1. **Build Frontend Vite (`npm run build`)**:
   - Lulus (`✓ built in 6.74s`), menghasilkan [manifest.json](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/public/build/manifest.json), `public/build/assets/app-CWpu3jvA.css`, dan `public/build/assets/app-CBbTb_k3.js`.
2. **Rangkaian Pengujian Baru**:
   - [TemanEratWhatsAppDriverTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Unit/Services/Notifications/TemanEratWhatsAppDriverTest.php): normalisasi nomor WA & JID, verifikasi header `X-API-Key` dan payload JSON, channel nonaktif (`skipped`), simulasi `dry_run`, serta penanganan API key kosong / HTTP 500 / `ConnectionException`.
   - [RkbmdNotificationIntegrationTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Notifications/RkbmdNotificationIntegrationTest.php): default opt-out (0 log, 0 HTTP call), multi-recipient per user, cakupan staf non-PIC sub-unit tujuan yang opt-in, pengecualian aktor pembuat aksi, alur berantai `rkbmd.submitted` -> `rkbmd.forwarded` -> `rkbmd.replied` -> `rkbmd.reply_updated`, serta isolasi transaksi RKBMD ketika gateway mengembalikan HTTP 500.
   - [AdminAndProfileNotificationManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Notifications/AdminAndProfileNotificationManagementTest.php): kontrol akses `403` non-Admin, pembaruan setting & enkripsi API key, uji kirim dry-run, CRUD template event, pengelolaan user multi-tujuan & retry log gagal, self-service profil (termasuk blokir lintas user `404`), dan pembatasan kebijakan `notification_allow_user_self_service = false` (`403`).
3. **Hasil Eksekusi PHPUnit**:
   - Filter terfokus `php artisan test --filter="TemanErat|Notification|Rkbmd"`: **66 tests passed (450 assertions)** dalam `8.87s`.
   - Seluruh suite aplikasi `php -d memory_limit=512M vendor/bin/phpunit`: **333 tests passed (1837 assertions)** dalam `59.679s` (menggunakan limit 512M karena eksekusi gabungan 333 tes melalui `php artisan test` default CLI 128M memicu batas memori saat merender halaman error `ProfileTest::test_user_cannot_delete_their_account`).

---

## 6. Catatan Langkah Deploy di Server Produksi/Target

Sebelum mengaktifkan notifikasi di lingkungan yang terhubung ke jaringan `172.16.61.112`:
1. Jalankan migrasi basis data:
   ```bash
   php artisan migrate
   ```
2. Atur `WA_GATEWAY_API_KEY` melalui halaman **Admin → Notifikasi → Gateway & Uji Kirim** (disimpan terenkripsi di `system_settings`) atau melalui berkas `.env`.
3. Lakukan uji coba awal menggunakan tombol **Uji Kirim Manual** dengan sakelar **Mode Dry-Run** aktif terlebih dahulu, lalu uji kirim langsung ke nomor internal setelah konektivitas ke `http://172.16.61.112/api/v1/send` dipastikan tersedia.
