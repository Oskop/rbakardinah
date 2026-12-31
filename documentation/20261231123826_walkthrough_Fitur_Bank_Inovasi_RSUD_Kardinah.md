# Walkthrough Implementasi: Fitur Bank Inovasi RSUD Kardinah

Fitur **Bank Inovasi** RSUD Kardinah telah selesai diimplementasikan sesuai seluruh keputusan pada rencana revisi final, meliputi nama fitur terpusat, optimasi **1 kolom tunggal `launch_date` ISO-8601 parsial**, media gambar website publik, pustaka PDF kerjasama/integrasi **banyak-ke-banyak (M:N)** di disk privat, katalog publik `/inovasi`, REST API `/api/v1/innovations` + OpenAPI 3.0, delegasi hak akses `innovations_manage`, serta seeder awal 22 data Excel.

---

## 1. Ringkasan Perubahan Kode

### A. Konfigurasi Terpusat & Delegasi Hak Akses
- [config/innovations.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/innovations.php) & [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example):
  - Single source of truth nama fitur melalui `INNOVATIONS_FEATURE_NAME` (default: `Bank Inovasi`), `INNOVATIONS_PUBLIC_TITLE`, `INNOVATIONS_MENU_ICON`, serta toggle keamanan REST API `INNOVATIONS_API_REQUIRE_KEY` (default: `true`).
  - Mengubah nama di 1 file konfigurasi / `.env` otomatis memperbarui judul menu navigasi, halaman manajemen internal, katalog publik, label delegasi user, filter hak akses user, meta REST API, hingga tag OpenAPI 3.0.
- [app/Models/User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php), [create.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/create.blade.php), [edit.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/edit.blade.php), [user-permission-filter.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-filter.blade.php):
  - Mendaftarkan izin delegasi `innovations_manage` pada `User::DELEGATABLE_MENUS` dan menambahkan helper `User::delegatableMenus()` agar label & ikon selalu mengikuti `config/innovations.php`.

### B. Skema Database 3NF (`launch_date` Tunggal) & Model Eloquent
- [2026_12_31_120000_create_innovations_tables.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/migrations/2026_12_31_120000_create_innovations_tables.php):
  - Membuat 5 tabel: `innovations`, `innovation_media`, `innovation_collaborations`, `innovation_documents`, dan pivot M:N `innovation_collaboration_document`.
  - Kolom peluncuran dipangkas menjadi **1 kolom tunggal `launch_date VARCHAR(10) NULL` (terindeks B-Tree)** berformat **ISO-8601 parsial** (`YYYY`, `YYYY-MM`, atau `YYYY-MM-DD`) tanpa redundansi dan tanpa tanggal fiktif `01-01`.
- [Innovation.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/Innovation.php), [InnovationMedia.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/InnovationMedia.php), [InnovationCollaboration.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/InnovationCollaboration.php), [InnovationDocument.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/InnovationDocument.php):
  - Validasi kalender ketat (`Innovation::isValidPartialLaunchDate()`), scope `published()`, `featured()`, `byLaunchYear()` (memakai prefix `LIKE 'YYYY%'`), serta accessor *on-the-fly* `launch_year`, `launch_precision`, dan `launch_date_display` (Bahasa Indonesia).
  - Relasi M:N `belongsToMany` antara `InnovationCollaboration` dan `InnovationDocument`, serta audit log otomatis melalui `LogsActivity` ([LogsActivity.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Traits/LogsActivity.php)).

### C. Service Atomik, Seeder 22 Data Excel & Middleware API
- [InnovationService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Innovations/InnovationService.php):
  - Menangani `create`, `update`, dan `delete` dalam transaksi `DB::transaction` dengan *rollback cleanup* berkas jika terjadi kegagalan.
  - Menyimpan Logo, Banner, dan Galeri pada disk `public`, sedangkan seluruh berkas **PDF Kerjasama/Integrasi** disimpan pada **disk privat `local`** (`storage/app/private/innovations/{id}/documents`) sehingga tidak dapat diakses langsung via `/storage/...`.
  - Mendukung pemetaan M:N dalam 1 kali submit untuk PDF eksisting (`document_ids`) maupun PDF baru (`new_document_indices` via `temp_key`), disertai proteksi anti-IDOR agar hanya dokumen milik inovasi bersangkutan yang bisa ditautkan.
- [InnovationInitialSeeder.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/seeders/InnovationInitialSeeder.php):
  - Seeder idempoten berisi 22 inovasi dari `raw/Daftar Inovasi RSUD Kardinah.xlsx` dengan status awal **Draft (`is_published = false`)**, normalisasi typo `"Apliasi"` → `"Aplikasi"`, pemecahan item kerjasama bernomor (*SIGITA SEHATI* 7 item, *POTRET* 2 item, *MBA NONAI ANTENG* 2 item, *TOMBO TEKO* 1 item, *BACA RANA* 1 item), dan catatan kolom `J` pada *LEKONTANGI* (`operational_status = 'manual'`).
- [VerifyOptionalInnovationApiKey.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Middleware/VerifyOptionalInnovationApiKey.php) & [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php):
  - Middleware `api.key.optional_innovations` untuk mengatur apakah `/api/v1/innovations*` mewajibkan API Key sesuai `INNOVATIONS_API_REQUIRE_KEY`.

### D. Controller, Rute, OpenAPI & Tampilan UI
- **Internal (`auth` + `menu_permission:innovations_manage`)**:
  - [Admin/InnovationController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/InnovationController.php)
  - Tampilan: [index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/innovations/index.blade.php), [_form.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/innovations/_form.blade.php), [create.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/innovations/create.blade.php), [edit.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/innovations/edit.blade.php), [show.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/innovations/show.blade.php).
  - Dilengkapi toggle cepat **Draft / Terpublikasi**, toggle **Unggulan**, pemilih presisi 4 mode untuk 1 kolom `launch_date`, uploader Logo/Banner/Multi-Galeri, builder Alpine.js Pustaka PDF & Kerjasama M:N, pratinjau/unduh PDF privat, serta ekspor CSV UTF-8 BOM.
- **Katalog Publik (Tanpa Login — Ketat `is_published = true`)**:
  - [General/PublicInnovationController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/General/PublicInnovationController.php)
  - Tampilan: [public/innovations/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/public/innovations/index.blade.php) & [public/innovations/show.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/public/innovations/show.blade.php) (dengan lightbox galeri, filter bentuk & tahun, serta unduh PDF publik terkontrol).
- **REST API & OpenAPI 3.0**:
  - [Api/V1/InnovationApiController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/V1/InnovationApiController.php), [routes/api.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/api.php), [routes/web.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/web.php), [ApiDocumentationController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/ApiDocumentationController.php).
- **Navigasi**:
  - [navigation.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/navigation.blade.php) (Master Data dropdown untuk Admin, menu delegasi dinamis untuk non-Admin, dan tautan publik untuk tamu) serta [welcome.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/welcome.blade.php).

---

## 2. Verifikasi & Pengujian

Seluruh pengujian dan build telah dijalankan dan lulus 100%:

| Pemeriksaan | Perintah | Hasil |
|---|---|---|
| Build Aset Frontend (Bun) | `bun run build` | **Sukses** (`public/build/assets/app-Q2KJ0f3t.css` & `app-CBbTb_k3.js`, 3.34s) |
| Verifikasi Registrasi Rute | `php artisan route:list --path=inovasi` & `--path=innovations` | **16 rute terdaftar** (3 publik, 11 internal, 2 REST API v1) |
| Pengujian Fitur Bank Inovasi | [InnovationManagementAndPublicApiTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Innovations/InnovationManagementAndPublicApiTest.php) | **7 skenario lulus** (kontrol akses & delegasi, config dinamis, `launch_date` 3 presisi + penolakan tanggal invalid + filter tahun, M:N berbagi 1 PDF ke banyak kerjasama & 1 kerjasama ke banyak PDF, update + hapus + anti-IDOR, gerbang ketat Draft `404` & privasi `issues`/PDF privat, toggle API Key, seeder 22 data idempoten, ekspor CSV) |
| Pengujian Regresi Penuh | `php -d memory_limit=512M vendor/bin/phpunit` | **OK (376 tests, 2439 assertions)** dalam 01:02.930 |

---

## 3. Langkah Aktivasi di Lingkungan Produksi / Lokal (Saat MySQL Aktif)

> [!NOTE]
> Saat pengujian dijalankan, service MySQL lokal (`127.0.0.1:3306`) sedang tidak aktif sehingga migrasi dan seeder belum dijalankan langsung ke `db_rba_hospital` (seluruh pengujian berjalan pada database SQLite in-memory).

Saat layanan MySQL/server aktif, jalankan dua perintah berikut:

```bash
php artisan migrate
php artisan db:seed --class=InnovationInitialSeeder
```

Setelah dijalankan:
1. Seluruh **22 data awal inovasi** dari Excel akan masuk ke menu **Master Data → 💡 Bank Inovasi** (`/admin/innovations`) dengan status awal **Draft** (aman, belum tampil di publik).
2. Admin atau staf dengan delegasi **`innovations_manage`** dapat melengkapi logo/banner/galeri, mengunggah PDF kerjasama/integrasi, lalu klik tombol **Publikasikan** pada inovasi yang ingin ditayangkan di `/inovasi` dan `/api/v1/innovations`.
3. Untuk mengganti nama tampilan fitur di kemudian hari, cukup ubah nilai `INNOVATIONS_FEATURE_NAME` dan `INNOVATIONS_PUBLIC_TITLE` di berkas `.env` (atau langsung di [config/innovations.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/innovations.php)).
