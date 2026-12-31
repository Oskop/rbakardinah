# Walkthrough: Fitur Toggle Kebijakan Penetapan Pagu Tanpa Validasi Supervisor

Fitur toggle kebijakan sementara agar **Administrator** dapat menetapkan **Pagu per Nomor Rekening** meskipun masih terdapat usulan Operator yang belum divalidasi Supervisor telah selesai diimplementasikan dan diverifikasi 100% sesuai rencana final pada [20261231093702_implementation_plan_Toggle_Penetapan_Pagu_Tanpa_Validasi_Supervisor.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/documentation/20261231093702_implementation_plan_Toggle_Penetapan_Pagu_Tanpa_Validasi_Supervisor.md).

---

## 1. Ringkasan Perubahan yang Diimplementasikan

### A. Migrasi Setting & Helper Model
- **[2026_12_31_090000_add_pagu_bypass_setting_to_system_settings.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/migrations/2026_12_31_090000_add_pagu_bypass_setting_to_system_settings.php)**:
  - Menyisipkan entri default `allow_pagu_without_supervisor_validation = '0'` (`type: boolean`, `group: rba`) secara idempoten ke tabel `system_settings` sehingga sistem bawaan tetap berjalan pada **Mode Ketat**.
- **[SystemSetting.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/SystemSetting.php)**:
  - Menambahkan helper `SystemSetting::isPaguWithoutSupervisorValidationAllowed(): bool` dengan fallback aman (`false`).
  - Melengkapi `SystemSetting::set()` agar otomatis mengisi `type`, `group`, dan `label` default apabila key baru dibuat sebelum migrasi dijalankan.

### B. Kontroler Pengaturan Sistem & Penetapan Pagu (+ Audit Trail)
- **[SystemSettingController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/SystemSettingController.php)**:
  - Mengirim `$allowPaguWithoutValidation` ke halaman pengaturan dan memperluas riwayat Audit Trail (`take(10)`).
  - Memperbarui `update()` agar mendukung pembaruan independen `allow_rba_deletion` maupun `allow_pagu_without_supervisor_validation` (tetap *backward-compatible*), mencatat setiap perpindahan mode ke `ActivityLog`, serta mendukung parameter `redirect_to` lokal secara aman (terlindungi dari *open redirect*) untuk tombol *quick toggle* dari halaman Penetapan Pagu.
- **[RbaAccountPaguController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/RbaAccountPaguController.php)**:
  - Mengirim `$allowPaguWithoutValidation` ke view Penetapan Pagu.
  - Pada `store()`:
    - Saat **Mode Ketat (`false`)**: tetap menolak (`422` JSON / flash error) apabila masih terdapat usulan Operator yang belum divalidasi Supervisor.
    - Saat **Mode Fleksibel (`true`)**: mengizinkan penyimpanan `RbaAccountPagu`, mencatat entri audit khusus `ActivityLog` (`action: 'pagu_bypass_validation'`) lengkap dengan daftar & jumlah rincian yang belum divalidasi pada saat penetapan, serta menyertakan `bypassed_unvalidated_count` dan keterangan Mode Fleksibel pada pesan sukses.

### C. Antarmuka Pengguna (Pengaturan Sistem & Halaman Penetapan Pagu)
- **[resources/views/admin/settings/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/settings/index.blade.php)**:
  - Menambahkan kartu **Kebijakan Validasi Supervisor Saat Penetapan Pagu** lengkap dengan badge status (`MODE KETAT (WAJIB VALIDASI SUPERVISOR)` vs `MODE FLEKSIBEL (BYPASS VALIDASI AKTIF)`), tombol toggle berkonfirmasi, dan banner peringatan saat mode sementara sedang aktif.
- **[resources/views/admin/headers/pagu.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/headers/pagu.blade.php)**:
  - Menambahkan **Banner Status Mode + *Quick Toggle*** di bagian atas halaman agar Admin dapat langsung beralih mode tanpa keluar dari halaman Penetapan Pagu (dilengkapi tautan ke Pengaturan Sistem).
  - Kolom **Status Validasi Supervisor** tetap menampilkan rincian item yang belum divalidasi demi transparansi penuh, dengan teks keterangan dinamis di bawah tombol Simpan.
  - Menerapkan **Opsi A**: dialog konfirmasi singkat (`confirm(...)`) pada `savePagu()` khusus untuk rekening yang masih memiliki usulan belum divalidasi Supervisor ketika Mode Fleksibel aktif (rekening yang sudah tervalidasi penuh langsung tersimpan tanpa popup).

---

## 2. Hasil Pengujian & Verifikasi

| Jenis Verifikasi | Perintah | Hasil |
|---|---|---|
| Kompilasi aset frontend (Bun + Vite) | `bun run build` | **PASS** (`vite v7.3.1`, `app-DAFHYMoa.css` `111.24 kB`, `app-CBbTb_k3.js` `83.04 kB`, selesai `5.56s`) |
| Pengujian terfokus Pagu & Pengaturan Sistem | `php artisan test --filter="PaguTest\|SystemSettingTest"` | **PASS** — `21 passed (96 assertions)` dalam `27.38s` ([PaguTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/PaguTest.php), [SystemSettingTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/SystemSettingTest.php)) |
| Pengujian regresi penuh aplikasi | `php -d memory_limit=512M vendor/bin/phpunit` | **PASS** — `OK (369 tests, 2305 assertions)` dalam `01:37.216` (`Memory: 150.00 MB`) |

---

## 3. Catatan Deploy

1. Jalankan `php artisan migrate` saat deploy untuk menyisipkan entri awal `allow_pagu_without_supervisor_validation = '0'` ke tabel `system_settings` *(secara defensif aplikasi juga sudah aman default `false` bahkan sebelum migrasi dijalankan)*.
2. Administrator dapat langsung mengaktifkan atau menonaktifkan mode melalui **Pengaturan Sistem** (`/admin/settings`) maupun banner *quick toggle* di halaman **Penetapan Pagu** (`/admin/headers/{header}/pagu`), dan seluruh riwayat perpindahan mode serta penetapan pagu dalam mode bypass dapat ditinjau di **Log Aktivitas** (`/admin/logs`).
