# Rencana Implementasi (Final): Fitur Bank Inovasi RSUD Kardinah

Dokumen ini merupakan rencana implementasi **final** sesuai seluruh review Anda untuk membangun fitur **Bank Inovasi RSUD Kardinah** berdasarkan analisa [Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx), dilengkapi **konfigurasi nama fitur terpusat**, manajemen **logo/banner/galeri gambar untuk website publik**, **relasi Many-to-Many (M:N) antara item Kerjasama/Integrasi dan banyak berkas PDF**, **REST API + Katalog Publik terfilter status publikasi**, **delegasi hak akses**, serta **seeder 22 data awal Excel**.

---

## 1. Keputusan Final Terkonfirmasi

1. **Nama Fitur: `Bank Inovasi` (Konfigurasi Terpusat agar Mudah Diubah Sewaktu-Waktu)**:
   - Seluruh label tampilan nama fitur pada navbar, `User::DELEGATABLE_MENUS`, halaman manajemen internal, halaman katalog publik, pesan notifikasi, serta deskripsi OpenAPI/Swagger diambil dari satu sumber tunggal **`config/innovations.php`** (dapat dioverride di `.env`):
     - `INNOVATIONS_FEATURE_NAME="Bank Inovasi"`
     - `INNOVATIONS_PUBLIC_TITLE="Bank Inovasi RSUD Kardinah"`
     - `INNOVATIONS_MENU_ICON="💡"`
   - Jika suatu saat atasan meminta ganti nama (mis. ke *"Etalase Inovasi"* atau *"Daftar Inovasi"*), Anda cukup mengubah **1 baris di `config/innovations.php` / `.env`** tanpa mengubah view satu per satu.
2. **Penyajian ke Website Publik — Opsi A (Keduanya: REST API JSON + Halaman Katalog Publik) & Ketat Hanya Data Terpublikasi**:
   - Menyediakan **REST API JSON** (`GET /api/v1/innovations` & `GET /api/v1/innovations/{slug}`, terdokumentasi di Swagger UI / Redoc `/api/documentation`) **dan** **Halaman Katalog Publik** di SiPakar (`GET /inovasi` & `GET /inovasi/{slug}` tanpa login).
   - **Kontrol Publikasi Ketat (`is_published = true`)**:
     - Inovasi baru maupun 22 data hasil seeder awal berstatus **`is_published = false` (Draft)** secara bawaan.
     - Baik REST API maupun Katalog Publik `/inovasi` **hanya menampilkan inovasi yang secara sadar dipilih untuk dipublikasikan (`is_published = true`)** oleh Administrator atau pengguna delegasi penginput. Akses langsung ke slug inovasi berstatus Draft di endpoint publik/API mengembalikan `404 Not Found`.
   - **Keamanan REST API Fleksibel**: Default mengikuti standar keamanan SiPakar (`INNOVATIONS_API_REQUIRE_KEY=true` dengan `api.key` & `api.log` + `throttle:60,1` seperti `/api/v1/pagu`), sekaligus dapat diubah menjadi read-only publik tanpa API key lewat `.env` (`INNOVATIONS_API_REQUIRE_KEY=false`) bila website publik ingin menarik langsung dari browser.
3. **Visibilitas Data Sensitif ke Publik — Opsi 1 (Privat/Internal secara Default)**:
   - `show_issues_publicly` default **`false`**: kolom `Permasalahan` tidak pernah keluar ke halaman publik maupun JSON API kecuali diaktifkan per inovasi.
   - `innovation_documents.is_public` default **`false`**: seluruh berkas **PDF Kerjasama/Integrasi** disimpan pada **disk privat (`local`, `storage/app/private/innovations/{id}/documents`)** sehingga tidak pernah bisa diakses lewat tebakan URL `/storage/...`.
     - Pengelola internal (Admin / delegasi) mengakses semua PDF lewat route terotorisasi `/admin/innovations/{innovation}/documents/{document}`.
     - Publik & REST API hanya melihat dan dapat mengunduh PDF yang dicentang **`is_public = true`** (pada inovasi yang `is_published = true`) melalui route terkontrol `/inovasi/{slug}/documents/{document}`.
4. **Hak Akses Delegasi & Seeder Awal 22 Data Excel**:
   - Dikelola oleh **Administrator** serta staf non-admin yang didelegasikan melalui `menu_permissions` (**`innovations_manage`** di `User::DELEGATABLE_MENUS`, sama seperti pola `master_barangs`).
   - Disediakan seeder idempoten `InnovationInitialSeeder` untuk 22 data dari [Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx) berstatus awal **Draft (`is_published = false`)**, mencakup normalisasi typo `"Apliasi"` → `"Aplikasi"`, pemecahan item kerjasama bernomor ke tabel `innovation_collaborations`, parsing fleksibel tanggal/tahun launching, dan catatan kolom `J` *LEKONTANGI* (`operational_status = 'manual'`).

---

## 2. Arsitektur Data (ERD Relasional — Multi-Gambar & Multi-PDF M:N)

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
        date launch_date
        smallint launch_year
        string launch_date_label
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

### Keunggulan Relasi Many-to-Many (`innovation_collaboration_document`)
- **1 berkas PDF → banyak item kerjasama/integrasi**: Cukup unggah 1 kali (mis. `PKS_BPJS_2026.pdf` atau `PKS_Bank_Jateng.pdf`), lalu centang pada beberapa baris integrasi sekaligus (*VClaim*, *Applicare*, *Mobile JKN*, *Antrian Online*, atau *Host to Host* & *QRIS*) tanpa duplikasi file di disk.
- **1 item kerjasama/integrasi → banyak berkas PDF**: Satu baris kerjasama (mis. *KSO CV. Technomedik*) dapat menautkan beberapa PDF sekaligus (mis. PKS Induk + Addendum).
- **Satu Form Sekali Simpan (Alpine.js)**: Pada halaman Tambah/Edit Inovasi, PDF yang baru dipilih pada sub-bagian **Pustaka Dokumen PDF** langsung muncul secara dinamis sebagai pilihan checkbox/pill pada setiap baris **Daftar Kerjasama / Integrasi**, sehingga pemetaan M:N dapat dilakukan sekaligus dalam 1 klik **Simpan**.

---

## 3. Rincian Perubahan Berkas

| Berkas | Aksi | Ringkasan |
|---|---|---|
| `config/innovations.php` | Baru | Single source of truth nama fitur (`feature_name`, `public_title`, `menu_icon`), opsi API key (`api_require_key`), daftar bentuk inovasi & status operasional standar |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Ubah | Dokumentasikan `INNOVATIONS_FEATURE_NAME`, `INNOVATIONS_PUBLIC_TITLE`, `INNOVATIONS_MENU_ICON`, `INNOVATIONS_API_REQUIRE_KEY` |
| `database/migrations/2026_12_31_120000_create_innovations_tables.php` | Baru | Membuat tabel `innovations`, `innovation_media`, `innovation_collaborations`, `innovation_documents`, dan pivot `innovation_collaboration_document` |
| `app/Models/Innovation.php`, `InnovationMedia.php`, `InnovationCollaboration.php`, `InnovationDocument.php` | Baru | Model Eloquent + relasi M:N `belongsToMany`, scope `published()`, helper `launch_date_display` / `logo_url` / `banner_url`, dan `LogsActivity` |
| `app/Services/Innovations/InnovationService.php` | Baru | Transaksi simpan/perbarui inovasi, upload & hapus aman Logo/Banner/Galeri (disk `public`) dan PDF (disk `local` privat), pemetaan M:N dokumen tersimpan + dokumen baru dalam satu submit, generator slug unik |
| `database/seeders/InnovationInitialSeeder.php` | Baru | Seeder idempoten 22 inovasi dari [Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx) berstatus awal Draft (`is_published = false`), normalisasi typo `"Apliasi"` → `"Aplikasi"`, pemecahan item kerjasama bernomor, dan catatan kolom `J` |
| `app/Http/Middleware/VerifyOptionalInnovationApiKey.php` | Baru | Middleware tipis yang menerapkan `api.key` bila `config('innovations.api_require_key') === true` dan mengizinkan akses read-only terbuka bila `false` |
| `app/Http/Controllers/Admin/InnovationController.php` | Baru | CRUD internal lengkap, toggle cepat Publish/Unpublish & Featured, pratinjau/unduh PDF privat & publik terotorisasi, ekspor CSV |
| `app/Http/Controllers/General/PublicInnovationController.php` | Baru | Katalog publik `/inovasi`, detail `/inovasi/{slug}` (ketat `is_published = true`), dan unduh PDF publik (`is_public = true`) |
| `app/Http/Controllers/Api/V1/InnovationApiController.php` | Baru | Endpoint REST API `GET /api/v1/innovations` dan `GET /api/v1/innovations/{slug}` (ketat `is_published = true`, filter lengkap, URL absolut media, dokumen khusus `is_public = true`, `issues` hanya jika `show_issues_publicly = true`) |
| [app/Models/User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php) | Ubah | Daftarkan delegasi menu `innovations_manage` dengan label dinamis dari `config('innovations.feature_name')` |
| [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php), [routes/web.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/web.php), [routes/api.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/api.php), [ApiDocumentationController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/ApiDocumentationController.php) | Ubah | Daftarkan rute internal (`menu_permission:innovations_manage`), rute publik `/inovasi`, rute API `/api/v1/innovations`, serta spesifikasi OpenAPI 3.0 |
| `resources/views/admin/innovations/*` (`index`, `create`, `edit`, `show`, `_form`) & `resources/views/public/innovations/*` (`index`, `show`) | Baru | Antarmuka manajemen lengkap (upload & preview Logo/Banner/Galeri + builder M:N Kerjasama/Integrasi & Multi-PDF dengan Alpine.js) serta halaman katalog publik responsif dengan lightbox galeri |
| [resources/views/layouts/navigation.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/navigation.blade.php) & [resources/views/welcome.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/welcome.blade.php) | Ubah | Tautan dinamis menggunakan `config('innovations.feature_name')` di menu Admin, delegasi, serta tautan katalog publik di beranda |
| `tests/Feature/Innovations/InnovationManagementAndPublicApiTest.php` | Baru | Pengujian otomatis menyeluruh: CRUD, upload logo/banner/galeri, relasi M:N (1 PDF untuk banyak kerjasama & 1 kerjasama punya banyak PDF dalam 1 submit), isolasi ketat inovasi Draft tidak tampil di `/inovasi` & `/api/v1/innovations` (`404`), isolasi PDF privat (`404` di publik, `200` di internal), visibilitas `show_issues_publicly`, toggle nama fitur via config, hak akses delegasi (`innovations_manage`), API key toggle, ekspor CSV, serta verifikasi `InnovationInitialSeeder` 22 baris Excel |

---

## 4. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter=Innovation`.
2. Jalankan kompilasi aset frontend menggunakan **`bun run build`**.
3. Jalankan pengujian regresi penuh aplikasi: `php -d memory_limit=512M vendor/bin/phpunit`.

---

> [!IMPORTANT]
> Seluruh keputusan review Anda (**Bank Inovasi** dengan nama fitur terpusat di `config/innovations.php`, **Opsi A** REST API + Katalog Publik ketat hanya untuk inovasi yang dipublikasikan, **Opsi 1** privasi default `Permasalahan` & PDF di disk privat, hak akses delegasi `innovations_manage`, serta seeder 22 data Excel berstatus awal Draft) telah ditetapkan pada rencana final ini. Silakan klik **Proceed** atau balas **"lanjutkan"** agar saya mulai mengeksekusinya.
