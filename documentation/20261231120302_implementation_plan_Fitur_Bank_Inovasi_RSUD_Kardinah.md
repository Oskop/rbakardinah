# Rencana Implementasi (Revisi Final — Optimasi Skema Tanggal Launching): Fitur Bank Inovasi RSUD Kardinah

Dokumen ini merupakan revisi rencana implementasi fitur **Bank Inovasi RSUD Kardinah** berdasarkan masukan kritis Anda terkait efisiensi kolom tanggal peluncuran, dengan **analisa mendalam desain database** dan pemangkasan dari 3 kolom redundan menjadi **1 kolom tunggal yang efisien (100% ternormalisasi / 3NF)**.

---

## 1. Analisa Mendalam Desain Kolom `TGL LAUNCHING`

Kritik Anda **100% tepat**: menyimpan 3 kolom terpisah (`launch_date` + `launch_year` + `launch_date_label`) untuk satu konsep data adalah **redundansi**, melanggar bentuk normal ketiga (**3NF**), boros penyimpanan, dan rentan *update anomaly* (misal tanggal diubah tetapi label/tahunnya tertinggal tidak sinkron).

### Mengapa Masalah Ini Muncul?
Pada data nyata [Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx), nilai `TGL LAUNCHING` memiliki **presisi parsial (*partial date*)**:
- **Tanggal lengkap** (10 inovasi): mis. `30 April 2026`, `28 Pebruari 2025`, `30 Maret 2018`.
- **Hanya tahun** (5 inovasi): `2022` (*TOMBO TEKO LORO LUNGO*), `2020` (*SI ELOK RUPAWAN*), `2026` (*MBA NONAI ANTENG*), `2025` (*SIREKON*), `2023` (*BACA RANA*).
- **Kosong / belum diketahui** (7 inovasi): *POMPA HIV/AIDS*, *SEMAR MESEM*, *LEKONTANGI*, *SEHATI SCAN*, *SIMANTAP*, *SIMJAPEL*, *SIMONA*.

### Perbandingan Teknis 4 Pendekatan Database

| Pendekatan | Jumlah Kolom & Ukuran/Baris | Normalisasi & Integritas Data | Performa Query & Sorting SQL | Kelemahan |
|---|---|---|---|---|
| **Alternatif 1 *(Rekomendasi Utama)*: 1 Kolom `launch_date VARCHAR(10) NULL` format ISO-8601 Parsial** (`'2026-04-30'`, `'2026-04'`, `'2022'`, atau `NULL`) | **1 kolom**, 4–10 byte (+1 byte panjang) | **100% 3NF (nol redundansi)**, **tidak ada tanggal fiktif** `01-01`, divalidasi regex + `checkdate()` di backend | **Sorting kronologis akurat 100%** (urutan string ISO-8601 identik urutan kronologis!). Filter tahun pakai `WHERE launch_date LIKE '2026%'` → **memanfaatkan B-Tree Index range scan** (bahkan lebih cepat dari `YEAR(col)` yang memaksa *full table scan*!) | Tidak bisa langsung memakai fungsi aritmatika SQL seperti `DATEDIFF()` (tidak dibutuhkan pada katalog Bank Inovasi; jika suatu saat butuh, tetap bisa di-parse di PHP/Carbon) |
| **Alternatif 2: 2 Kolom `launch_date DATE NULL` + `launch_date_precision ENUM('day','month','year')`** | 2 kolom, ~4 byte (`DATE` 3B + `ENUM` 1B) | Cukup hemat ruang, tetapi **menyimpan tanggal fiktif** (mis. tahun `2020` disimpan sebagai `'2020-01-01'`) | Native `DATE` SQL | **Berisiko salah tafsir data**: query SQL mentah/laporan BI/developer lain yang membaca kolom `launch_date` tanpa mengecek kolom `precision` akan mengira inovasi rilis tepat **1 Januari** |
| **Alternatif 3: 1 Kolom `launch_date DATE NULL` saja** | 1 kolom, 3 byte | Tidak ada redundansi | Native `DATE` SQL | **Tidak cocok dengan data nyata Excel**: 5 inovasi yang hanya diketahui tahunnya terpaksa dikosongkan (hilang data tahun) atau dipaksa mengarang tanggal fiktif `01-01` |
| **Alternatif 4 *(Dibatalkan)*: 3 Kolom (`launch_date` + `launch_year` + `launch_date_label`)** | 3 kolom (~20–40 byte + overhead) | **Melanggar 3NF**, data tahun & label tersimpan ganda, rawan inkonsistensi | Boros ruang & indeks tambahan | Tidak efisien — **dibuang** |

### Mengapa Alternatif 1 (`launch_date VARCHAR(10) NULL` — ISO-8601 Parsial) Paling Optimal?
1. **Efisiensi Maksimal (Cuma 1 Kolom)**: Memangkas 3 kolom menjadi **1 kolom tunggal `launch_date` (`VARCHAR(10)`, `nullable`, `index`)**.
2. **Standar Internasional ISO-8601**: Format yang diakui luas pada sistem informasi & arsip (termasuk JSON API publik):
   - `'2026-04-30'` → tanggal lengkap
   - `'2026-04'` → bulan & tahun *(mendukung jika suatu saat hanya diketahui bulan & tahun)*
   - `'2022'` → tahun saja
   - `NULL` → belum diketahui
3. **Sorting & Filter Tahun Cepat dengan Index**:
   - Urutan `ORDER BY launch_date DESC` otomatis akurat secara kronologis: `'2026-08-29'` > `'2026-04-30'` > `'2026'` > `'2025-02-28'` > `'2025'` > `'2024-10-03'` > `'2023'` > `'2022-05-13'` > `'2022'` > `'2020'` > `'2018-03-30'`.
   - Filter per tahun (`?year=2026`) cukup memakai `where('launch_date', 'like', "{$year}%")` yang memanfaatkan B-Tree index tanpa membungkus kolom dalam fungsi SQL.
   - Daftar tahun unik untuk filter dropdown cukup memakai `SUBSTR(launch_date, 1, 4)` (kompatibel penuh di MySQL/MariaDB maupun SQLite testing).
4. **Nol Redundansi Tampilan (Accessor On-The-Fly di Model `Innovation`)**:
   - `$innovation->launch_year`: otomatis mengembalikan `(int) substr($this->launch_date, 0, 4)` (atau `null`) tanpa butuh kolom fisik `launch_year`!
   - `$innovation->launch_date_display`: otomatis memformat ke Bahasa Indonesia tanpa butuh kolom fisik `launch_date_label`:
     - `'2026-04-30'` → **`30 April 2026`**
     - `'2026-04'` → **`April 2026`**
     - `'2022'` → **`2022`**
     - `null` → **`-`**
5. **Validasi Ketat + UI Ramah Pengguna**:
   - Di backend: validasi regex `^(\d{4})(?:-(0[1-9]|1[0-2])(?:-(0[1-9]|[12]\d|3[01]))?)?$` + `checkdate()` khusus format `YYYY-MM-DD` (menolak tanggal tidak valid seperti `'2025-02-30'`).
   - Di UI form input: admin cukup memilih mode input kecil (*Tanggal Lengkap* `type="date"`, *Bulan & Tahun* `type="month"`, atau *Tahun Saja* angka 4 digit) — semuanya secara transparan tersimpan bersih ke **1 kolom `launch_date`** yang sama!

---

## 2. Keputusan Final Terkonfirmasi Lainnya (Tetap Sama)

1. **Nama Fitur Terpusat (`config/innovations.php`)**: Default **`Bank Inovasi`** (`INNOVATIONS_FEATURE_NAME`, `INNOVATIONS_PUBLIC_TITLE`, `INNOVATIONS_MENU_ICON`), sehingga perubahan nama tampilan di seluruh aplikasi cukup diubah dari 1 tempat.
2. **Penyajian Website Publik — Opsi A (REST API JSON + Katalog Publik `/inovasi`) & Ketat Hanya Data Terpublikasi**:
   - Hanya inovasi dengan **`is_published = true`** yang muncul di `/inovasi`, `/inovasi/{slug}`, `/api/v1/innovations`, dan `/api/v1/innovations/{slug}`. Inovasi `Draft` mengembalikan `404 Not Found`.
   - REST API mendukung toggle `INNOVATIONS_API_REQUIRE_KEY` (default `true` konsisten dengan `/api/v1/pagu`, dapat diset `false` via `.env` bila website publik menarik langsung tanpa API key).
3. **Visibilitas Data Sensitif — Opsi 1 (Privat/Internal Default)**:
   - `show_issues_publicly` default `false`.
   - Seluruh berkas PDF Kerjasama/Integrasi disimpan pada **disk privat `local`** (`storage/app/private/innovations/{id}/documents`) dengan `is_public = false` default, diakses melalui controller terotorisasi (internal) dan endpoint publik terkontrol (khusus PDF `is_public = true` pada inovasi `is_published = true`).
4. **Hak Akses Delegasi & Seeder 22 Data Excel**:
   - Delegasi menu `innovations_manage` di `User::DELEGATABLE_MENUS` + seeder idempoten `InnovationInitialSeeder` untuk 22 data Excel dalam status awal **Draft (`is_published = false`)** (normalisasi `"Apliasi"` → `"Aplikasi"`, pemecahan item kerjasama bernomor, catatan kolom `J` *LEKONTANGI*).
5. **Kompilasi Aset Frontend**: Menggunakan **`bun run build`**.

---

## 3. Arsitektur Data Terbaru (ERD — Kolom `launch_date` Tunggal)

```mermaid
erDiagram
    innovations ||--o{ innovation_media : "galeri gambar (0..N)"
    innovations ||--o{ innovation_collaborations : "item kerjasama/integrasi (0..N)"
    innovations ||--o{ innovation_documents : "pustaka PDF (0..N)"
    innovation_collaborations }o--o{ innovation_documents : "pivot M:N tanpa duplikasi PDF"
    units ||--o{ innovations : "opsional unit PIC"
    sub_units ||--o{ innovations : "opsional sub-unit PIC"
    users ||--o{ innovations : "created_by / updated_by"

    innovations {
        bigint id PK
        string slug UK
        string title
        string short_name
        string innovation_type
        text summary
        text description
        varchar_10 launch_date "ISO-8601 parsial: YYYY / YYYY-MM / YYYY-MM-DD (indexed)"
        text issues
        text notes
        string pic_name
        bigint unit_id FK
        bigint sub_unit_id FK
        string operational_status
        string external_url
        string logo_path
        string banner_path
        boolean is_published
        boolean is_featured
        boolean show_issues_publicly
        int display_order
        bigint created_by FK
        bigint updated_by FK
    }

    innovation_media {
        bigint id PK
        bigint innovation_id FK
        string media_role
        string file_path
        string original_filename
        bigint file_size
        string mime_type
        string caption
        string alt_text
        int sort_order
        boolean is_public
    }

    innovation_collaborations {
        bigint id PK
        bigint innovation_id FK
        string collaboration_type
        string title
        string partner_name
        text description
        int sort_order
    }

    innovation_documents {
        bigint id PK
        bigint innovation_id FK
        string title
        string document_number
        date document_date
        string file_path
        string original_filename
        bigint file_size
        string mime_type
        boolean is_public
        bigint uploaded_by FK
    }
```

---

## 4. Rincian Perubahan Berkas

| Berkas | Aksi | Ringkasan |
|---|---|---|
| `config/innovations.php` | Baru | Single source of truth nama fitur (`feature_name`, `public_title`, `menu_icon`), `api_require_key`, bentuk inovasi & status operasional |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Ubah | Dokumentasikan `INNOVATIONS_FEATURE_NAME`, `INNOVATIONS_PUBLIC_TITLE`, `INNOVATIONS_MENU_ICON`, `INNOVATIONS_API_REQUIRE_KEY` |
| `database/migrations/2026_12_31_120000_create_innovations_tables.php` | Baru | Membuat `innovations` (dengan **1 kolom tunggal `launch_date` `VARCHAR(10)` nullable + index**), `innovation_media`, `innovation_collaborations`, `innovation_documents`, dan pivot `innovation_collaboration_document` |
| `app/Models/Innovation.php`, `InnovationMedia.php`, `InnovationCollaboration.php`, `InnovationDocument.php` | Baru | Model Eloquent + relasi M:N `belongsToMany`, scope `published()`, accessor `launch_year` & `launch_date_display` (on-the-fly dari `launch_date`), `logo_url` / `banner_url`, dan `LogsActivity` |
| `app/Services/Innovations/InnovationService.php` | Baru | Transaksi simpan/perbarui inovasi, validasi & normalisasi ISO-8601 parsial `launch_date`, upload/hapus aman Logo/Banner/Galeri (`public`) & PDF (`local` privat), pemetaan M:N dokumen lama & baru dalam 1 submit |
| `database/seeders/InnovationInitialSeeder.php` | Baru | Seeder idempoten 22 inovasi dari Excel (status Draft, `launch_date` ISO-8601 parsial bersih, normalisasi `"Apliasi"` → `"Aplikasi"`, pemecahan item kerjasama bernomor, catatan kolom `J`) |
| `app/Http/Middleware/VerifyOptionalInnovationApiKey.php` | Baru | Middleware kondisional untuk `INNOVATIONS_API_REQUIRE_KEY` |
| `app/Http/Controllers/Admin/InnovationController.php`, `General/PublicInnovationController.php`, `Api/V1/InnovationApiController.php` | Baru | CRUD internal + PDF privat, katalog publik `/inovasi`, dan REST API `/api/v1/innovations` |
| [app/Models/User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php), [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php), [routes/web.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/web.php), [routes/api.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/api.php), [ApiDocumentationController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/ApiDocumentationController.php) | Ubah | Delegasi `innovations_manage`, registrasi rute internal/publik/API, dan dokumentasi OpenAPI 3.0 |
| `resources/views/admin/innovations/*`, `resources/views/public/innovations/*`, [navigation.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/navigation.blade.php), [welcome.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/welcome.blade.php) | Baru / Ubah | Form CRUD (termasuk input mode fleksibel 1 kolom `launch_date`, multi-gambar, & builder M:N multi-PDF), halaman katalog publik `/inovasi`, dan tautan navigasi dinamis |
| `tests/Feature/Innovations/InnovationManagementAndPublicApiTest.php` | Baru | Pengujian otomatis menyeluruh (termasuk validasi `launch_date` 3 presisi `YYYY`/`YYYY-MM`/`YYYY-MM-DD`, penolakan tanggal invalid `2025-02-30`, filter tahun via `LIKE`, relasi M:N multi-PDF, privasi Draft/PDF, delegasi, API, dan seeder 22 data Excel) |

---

## 5. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter=Innovation`.
2. Jalankan kompilasi aset frontend: **`bun run build`**.
3. Jalankan pengujian regresi penuh: `php -d memory_limit=512M vendor/bin/phpunit`.

---

> [!IMPORTANT]
> Apakah desain **1 kolom tunggal `launch_date VARCHAR(10) NULL` berformat ISO-8601 parsial** (Alternatif 1) sudah sesuai dengan ekspektasi efisiensi Anda, atau Anda lebih memilih Alternatif 2 (`DATE` + `ENUM precision`)? Jika Alternatif 1 sudah cocok, silakan klik **Proceed** atau balas **"lanjutkan"** agar saya mulai mengeksekusi implementasinya.
