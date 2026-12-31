# Rencana Implementasi: Fitur Toggle Kebijakan Penetapan Pagu Tanpa Validasi Supervisor

Dokumen ini merancang fitur kebijakan yang dapat **diaktifkan maupun dinonaktifkan secara bebas oleh Administrator** untuk mengizinkan penetapan **Pagu per Nomor Rekening** meskipun masih terdapat usulan rincian belanja Operator yang belum divalidasi oleh Supervisor.

Rancangan ini mengikuti pola arsitektur kebijakan sistem yang sudah ada pada SiPakar (`SystemSetting` + `ActivityLog` Audit Trail, identik dengan fitur *Proteksi Tindakan Hapus RBA Header*) sehingga konsisten, aman secara audit, dan mudah dikembalikan ke **Mode Ketat** apabila kebijakan sementara tersebut sudah selesai.

---

## 1. Analisa Kondisi Saat Ini & Dampak Hilir

### A. Kondisi Saat Ini
1. Pada [RbaAccountPaguController::store()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/RbaAccountPaguController.php#L67-L118), setiap penetapan pagu per rekening selalu memeriksa `RbaDetail` dengan `is_validated = false` pada `rba_header_id` dan `account_code_id` terkait. Jika ada ≥ 1 item yang belum divalidasi Supervisor, server langsung menolak dengan HTTP `422` (AJAX) / flash `error` (Web).
2. Pada [admin/headers/pagu.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/headers/pagu.blade.php#L186-L275), baris yang memiliki usulan belum divalidasi menampilkan daftar rincian pending validasi + keterangan `⚠️ Butuh validasi supervisor sebelum simpan`, dan jika diklik Simpan akan memunculkan modal penolakan *Validasi Supervisor Belum Lengkap*.
3. SiPakar sudah memiliki infrastruktur [SystemSetting.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/SystemSetting.php), [SystemSettingController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/SystemSettingController.php), dan [admin/settings/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/settings/index.blade.php) lengkap dengan pencatatan **Audit Trail (`ActivityLog`)**.

### B. Analisa Dampak ke Alur Operator, Supervisor, Laporan & API
- **Operator ([RbaDetailPolicy.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Policies/RbaDetailPolicy.php))**: Begitu Pagu ditetapkan pada suatu rekening, `isPaguIssued()` bernilai `true` sehingga Operator otomatis terkunci dari menambah item baru (`create`), mengubah nominal (`update`), atau menghapus (`delete`) pada rekening tersebut. Namun Operator tetap dapat mengunggah PDF revisi (`uploadVersion`) bila usulan melebihi pagu dan menekan tombol **Ajukan (`submit`)** untuk item yang masih `Draft` — tidak menimbulkan *deadlock*.
- **Supervisor ([ReviewController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Supervisor/ReviewController.php#L360-L410))**: Supervisor **tetap dapat menyusul memvalidasi (`toggleDetailValidation`) atau menolak (`rejectDetail`)** rincian belanja yang sudah diajukan Operator meskipun Admin sudah lebih dulu menetapkan pagu pada rekening tersebut.
- **Laporan, Cetak RBA & REST API Pagu ([PaguApiController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/V1/PaguApiController.php))**: Seluruhnya membaca dari tabel `rba_account_pagus`, sehingga pagu yang ditetapkan dalam mode fleksibel langsung terintegrasi tanpa perubahan skema.

---

## 2. Rancangan Teknis Implementasi

### A. Pengaturan Database & Helper `SystemSetting`
1. **Migrasi Data (`database/migrations/2026_12_31_090000_add_pagu_bypass_setting_to_system_settings.php`)**:
   - Menyisipkan key baru secara idempoten ke tabel `system_settings`:
     - `key`: `'allow_pagu_without_supervisor_validation'`
     - `value`: `'0'` (**default nonaktif / Mode Ketat**, menjaga keamanan & kompatibilitas 100% dengan seluruh pengujian eksisting)
     - `type`: `'boolean'`
     - `group`: `'rba'`
     - `label`: `'Izinkan Penetapan Pagu Tanpa Validasi Supervisor'`
     - `description`: `'Menentukan apakah Administrator diizinkan menetapkan Pagu per nomor rekening meskipun masih terdapat rincian usulan Operator yang belum divalidasi Supervisor.'`
2. **[SystemSetting.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/SystemSetting.php)**:
   - Menambahkan helper `isPaguWithoutSupervisorValidationAllowed(): bool` menggunakan `self::getSafe('allow_pagu_without_supervisor_validation', false)` (dengan fallback env opsional `ENABLE_PAGU_WITHOUT_SUPERVISOR_VALIDATION`).
   - Memperbaiki `SystemSetting::set()` agar apabila key baru dibuat di luar migrasi (mis. pada test terisolasi), `type` & `label` otomatis terisi aman sehingga tidak melanggar constraint `NOT NULL` pada kolom `label`!

### B. Kontroler Pengaturan Sistem & Audit Trail ([SystemSettingController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/SystemSettingController.php))
- **`index()`**:
  - Mengirim `$allowRbaDeletion` dan `$allowPaguWithoutValidation` ke [admin/settings/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/settings/index.blade.php), serta menampilkan `recentLogs` (`take(10)`) agar riwayat perpindahan kedua kebijakan sama-sama terlihat.
- **`update(Request $request)`**:
  - Mendukung pembaruan salah satu atau kedua setting secara independen (`sometimes|boolean` untuk `allow_rba_deletion` dan `allow_pagu_without_supervisor_validation`, tetap 100% *backward-compatible* dengan `SystemSettingTest`).
  - Setiap pergantian mode `allow_pagu_without_supervisor_validation` wajib dicatat ke **`ActivityLog`** (merekam administrator, `old_values`, `new_values`, `ip_address`, `user_agent`, dan deskripsi jelas).
  - Mendukung parameter opsional `redirect_to` (dibatasi aman ke URL lokal/route internal seperti kembali ke halaman Pagu `admin.headers.pagu.index` apabila Admin menekan tombol *quick toggle* langsung dari halaman Pagu!).

### C. Logika Penetapan Pagu & Audit Trail Bypass ([RbaAccountPaguController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/RbaAccountPaguController.php))
- **`index(RbaHeader $header)`**:
  - Mengirim `$allowPaguWithoutValidation = SystemSetting::isPaguWithoutSupervisorValidationAllowed();` ke view [admin/headers/pagu.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/headers/pagu.blade.php).
- **`store(Request $request, RbaHeader $header)`**:
  - Cek `$allowBypass = SystemSetting::isPaguWithoutSupervisorValidationAllowed();`.
  - Apabila `$unvalidatedDetails->isNotEmpty()`:
    - **Jika `!$allowBypass` (Mode Ketat)**: tolak seperti semula (`422` JSON / redirect flash `error`) dengan daftar detail usulan, Operator, dan Supervisor terkait.
    - **Jika `$allowBypass` (Mode Fleksibel)**:
      - Izinkan `RbaAccountPagu::updateOrCreate(...)`.
      - **Audit Trail Khusus**: Catat log tambahan ke `ActivityLog` (`action: 'pagu_bypass_validation'`) yang mendokumentasikan bahwa Pagu rekening ini ditetapkan saat masih terdapat `$unvalidatedCount` usulan belum divalidasi Supervisor (beserta ID & uraian usulan terkait) untuk akuntabilitas audit.
      - Sertakan informasi jelas pada pesan sukses & respons JSON (`bypassed_unvalidated_count`).

### D. Antarmuka Pengguna (UI) & Kemudahan Beralih Mode
1. **[admin/settings/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/settings/index.blade.php)**:
   - Menambahkan kartu kebijakan baru **"Kebijakan Validasi Supervisor Saat Penetapan Pagu"** dengan gaya visual seragam:
     - Badge status: `MODE KETAT (WAJIB VALIDASI SUPERVISOR)` (hijau) vs `MODE FLEKSIBEL (BYPASS VALIDASI AKTIF)` (kuning `amber` berdenyut).
     - Penjelasan dampak kedua mode + tombol toggle satu klik dengan dialog konfirmasi + peringatan kuning saat mode fleksibel aktif agar Admin ingat mengembalikan ke Mode Ketat setelah kebijakan sementara selesai.
2. **[admin/headers/pagu.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/headers/pagu.blade.php)**:
   - Menambahkan **Banner Status Mode & *Quick Toggle*** di atas kartu ringkasan sehingga Administrator dapat langsung melihat mode aktif saat ini dan beralih antara **Mode Ketat** ↔ **Mode Fleksibel** langsung dari halaman Penetapan Pagu (plus tautan ke Pengaturan Sistem).
   - Kolom **Status Validasi Supervisor** tetap menampilkan daftar usulan yang belum divalidasi demi transparansi penuh.
   - Keterangan di bawah tombol Simpan menyesuaikan mode secara dinamis:
     - Mode Ketat: `⚠️ Butuh validasi supervisor sebelum simpan`
     - Mode Fleksibel: `ℹ️ Mode fleksibel aktif — dapat ditetapkan meski ada usulan belum divalidasi`
   - *(Sesuai konfirmasi #2)*: Dialog konfirmasi singkat pada JS `savePagu()` apabila rekening yang hendak disimpan masih memiliki item belum divalidasi di Mode Fleksibel.

---

## 3. Alur Perbandingan Mode

```mermaid
flowchart TD
    A["Admin Klik Simpan Pagu pada Rekening X"] --> B{"Ada RbaDetail is_validated = false?"}
    B -- Tidak --> S["Simpan / Update RbaAccountPagu (200 OK)"]
    B -- Ya --> C{"allow_pagu_without_supervisor_validation aktif?"}
    C -- "Tidak (Mode Ketat / Default)" --> R["Tolak 422 / Flash Error + Daftar Operator &amp; Supervisor"]
    C -- "Ya (Mode Fleksibel / Bypass)" --> K["Konfirmasi Admin (UI) -&gt; Simpan RbaAccountPagu"]
    K --> L["Catat ActivityLog Audit Khusus (jumlah &amp; rincian item belum divalidasi)"]
    L --> OK["200 OK + Notifikasi Sukses (dengan catatan Mode Fleksibel)"]
```

---

## 4. Rincian Perubahan Berkas

| Berkas | Aksi | Ringkasan Perubahan |
|---|---|---|
| `database/migrations/2026_12_31_090000_add_pagu_bypass_setting_to_system_settings.php` | Baru | Seed default setting `allow_pagu_without_supervisor_validation = '0'` secara idempoten |
| [app/Models/SystemSetting.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/SystemSetting.php) | Ubah | Tambah `isPaguWithoutSupervisorValidationAllowed()` & pastikan `set()` aman mengisi metadata default jika record baru |
| [app/Http/Controllers/Admin/SystemSettingController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/SystemSettingController.php) | Ubah | Dukung toggle independen `allow_pagu_without_supervisor_validation`, audit `ActivityLog`, dan redirect balik aman ke halaman Pagu |
| [app/Http/Controllers/Admin/RbaAccountPaguController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/RbaAccountPaguController.php) | Ubah | Kirim flag mode ke view, izinkan simpan saat mode fleksibel aktif, catat `ActivityLog` khusus bypass, dan kembalikan info tambahan di JSON/flash |
| [resources/views/admin/settings/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/settings/index.blade.php) | Ubah | Tambah kartu pengaturan *Kebijakan Validasi Supervisor Saat Penetapan Pagu* beserta badge status & tombol toggle |
| [resources/views/admin/headers/pagu.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/headers/pagu.blade.php) | Ubah | Tambah banner status mode & *quick toggle*, sesuaikan label keterangan baris, dan konfirmasi opsional saat simpan item pending |
| [tests/Feature/Admin/PaguTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/PaguTest.php) & [tests/Feature/Admin/SystemSettingTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/SystemSettingTest.php) | Ubah | Tambah pengujian lengkap: default tetap blokir (`422`), aktifkan bypass → admin berhasil simpan Web & AJAX meski ada usulan belum divalidasi + tercatat di `ActivityLog`, nonaktifkan kembali → kembali diblokir (`422`), uji toggle di `/admin/settings` dan quick-toggle dari halaman Pagu, non-admin ditolak `403` |

---

## 5. Rencana Verifikasi

1. Jalankan migrasi pada environment pengujian (`RefreshDatabase`) dan pengujian terfokus: `php artisan test --filter="PaguTest|SystemSettingTest"`.
2. Jalankan kompilasi aset frontend menggunakan **`bun run build`** agar seluruh kelas Tailwind baru terkompilasi bersih.
3. Jalankan pengujian regresi penuh: `php -d memory_limit=512M vendor/bin/phpunit`.

---

## 6. Poin Konfirmasi Sebelum Eksekusi

> [!IMPORTANT]
> Mohon konfirmasi **2 hal singkat berikut** sebelum saya mulai mengimplementasikan kode:
>
> 1. **Penempatan Tombol Beralih Mode**:
>    - Apakah Anda setuju tombol toggle tersedia di **keduanya**: halaman **Pengaturan Sistem** (`/admin/settings`, sejajar dengan *Proteksi Hapus RBA*) **DAN** banner *quick toggle* langsung di bagian atas halaman **Penetapan Pagu** (`/admin/headers/{header}/pagu`) agar Admin bisa beralih mode tanpa bolak-balik halaman?
>
> 2. **Konfirmasi Saat Klik "Simpan" pada Rekening yang Masih Punya Usulan Belum Divalidasi (di Mode Fleksibel)**:
>    - **Opsi A *(Rekomendasi)***: Tampilkan dialog konfirmasi singkat (`confirm(...)`) khusus pada rekening yang masih memiliki usulan belum divalidasi Supervisor agar Admin benar-benar sadar sebelum menetapkan pagu (rekening yang sudah tervalidasi penuh tetap langsung tersimpan tanpa popup).
>    - **Opsi B**: Langsung simpan seketika tanpa dialog konfirmasi tambahan.
