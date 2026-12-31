# Rencana Implementasi: Fitur Bank Inovasi / Daftar Inovasi RSUD Kardinah

Dokumen ini menyajikan hasil analisa menyeluruh atas [Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx) serta rancangan arsitektur fitur pengelolaan inovasi RSUD Kardinah yang siap ditampilkan ke **website publik**, dilengkapi manajemen **logo/banner/galeri gambar**, serta **relasi Many-to-Many (M:N) antara daftar Kerjasama/Integrasi dengan banyak berkas PDF** tanpa duplikasi unggahan.

---

## 1. Usulan Penamaan Fitur

Mengingat isi datanya mencakup **inovasi berbasis Aplikasi** maupun **inovasi Tata Kelola/Pelayanan** dan akan ditampilkan pada website publik RSUD Kardinah, berikut rekomendasi penamaan yang profesional dan mudah dikenali:

1. **Bank Inovasi** *(Rekomendasi Utama — label menu: `💡 Bank Inovasi`, judul publik: **Bank Inovasi RSUD Kardinah**)*: terdengar resmi, modern, lazim dipakai pada pelaporan Indeks Inovasi Daerah (IGA Kemendagri) & akreditasi RS, serta memayungi inovasi aplikasi maupun tata kelola.
2. **Etalase Inovasi** *(atau **Galeri Inovasi RSUD**)*: menekankan sisi katalog visual untuk website publik.
3. **Inovasi RSUD**: singkat untuk navigasi aplikasi.
4. **Daftar Inovasi**: selaras persis dengan judul dokumen Excel awal dari atasan Anda.

---

## 2. Hasil Analisa File Excel ([Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx))

Sheet `INOVASI` memuat **22 entri inovasi** (No. 1–22; baris 23–30 kosong) dengan **8 kolom utama** ditambah 1 catatan tambahan di kolom `J` baris 9 (*LEKONTANGI*):

| Kolom Excel | Pola Data Aktual di Excel | Implikasi Desain Skema & Validasi |
|---|---|---|
| `NO` | Urutan `1..22` | Disimpan sebagai `display_order` (integer) agar urutan tampil di website publik mudah diatur |
| `JUDUL INOVASI` | Memuat nama singkat/akronim + kepanjangan dalam kurung (mis. `SIGITA SEHATI (...)`, `KARDICARE atau Kardinah Peduli`, `SIMBAH KARDINAH`) | `title` (wajib) + `short_name` (opsional, untuk tampilan badge/card ringkas) + `slug` unik (untuk URL publik `/inovasi/sigita-sehati` & endpoint API) |
| `PENJELASAN INOVASI` | Paragraf deskripsi bisa panjang (mis. *GEOL TEGALAN*, *LEKONTANGI*) atau masih kosong (*POMPA HIV/AIDS*, *SEMAR MESEM*, *SEHATI SCAN*, *BACA RANA*, *SIMONA*) | `description` (`text`, nullable) + `summary` (`string`, nullable — ringkasan singkat untuk kartu katalog website) |
| `TGL LAUNCHING` | **Format bervariasi**:<br>• Tanggal lengkap: `30 April 2026`, `28 Pebruari 2025`, `30 Maret 2018`<br>• Hanya tahun: `2022`, `2020`, `2026`, `2025`, `2023`<br>• Kosong: 5 inovasi | Jangan paksa kolom `DATE` saja! Gunakan kombinasi `launch_date` (`date`, nullable) + `launch_year` (`smallInteger`, nullable) + `launch_date_label` (`string`, nullable) agar pengguna bisa mengisi tanggal lengkap **atau** cukup tahun saja, tetap bisa disaring/diurutkan per tahun |
| `PERMASALAHAN` | Berisi kendala internal sensitif (mis. kekurangan 6 tenaga coder, aplikasi Android nonaktif di Play Store, fitur belum optimal) + catatan di kolom `J` (*LEKONTANGI*) | `issues` (`text`, nullable) + `notes` (`text`, nullable) + toggle `show_issues_publicly` (`boolean`, default `false`) agar kendala internal aman tidak langsung bocor ke website publik kecuali sengaja diizinkan |
| `DOKUMEN KERJASAMA / INTEGRASI` | • Kosong / *"Tidak ada kerjasama / integrasi"* (14 baris)<br>• 1 item: *MOU dengan JNE*, *KSO dengan PACS - Invinitte*<br>• Multi-item (`1..N`): *SIGITA SEHATI* (7 item termasuk 4 integrasi BPJS), *POTRET* (2 item), *MBA NONAI ANTENG* (2 item integrasi Bank Jateng: *Host to Host* & *QRIS*) | **Contoh nyata kebutuhan M:N**: 4 item integrasi BPJS pada *SIGITA SEHATI* atau 2 item Bank Jateng pada *MBA NONAI ANTENG* sangat mungkin merujuk pada **1 dokumen PKS/MoU PDF yang sama**, sementara 1 item kerjasama juga bisa memiliki **lebih dari 1 PDF** (mis. PKS Induk + Addendum). Dirancang dengan **relasi Many-to-Many (M:N)** antara `innovation_collaborations` ↔ `innovation_documents`! |
| `PIC` | Nama instalasi/bagian/tim ad-hoc: `PDE`, `Renval`, `Tim MTPTRO`, `Duty Manager`, `Keuangan`, `Kepegawaian`, `Baperan`, `Penunjang`, `Keperawatan`, atau kosong | `pic_name` (`string`, nullable — bebas menampung nama tim lintas unit) + opsional `unit_id` & `sub_unit_id` (nullable FK ke master Unit/Sub-Unit SiPakar) |
| `BENTUK INOVASI` | 2 kategori: `Aplikasi` *(terdapat typo `"Apliasi"` pada baris 5 SIPAKAR yang akan dinormalisasi)* dan `Tata Kelola` (2 baris kosong: *SIREKON*, *SIMONA*) | `innovation_type` (`string`, nullable, pilihan standar `Aplikasi` & `Tata Kelola`, fleksibel bila ke depan ditambah) |

---

## 3. Arsitektur Data (ERD Relasional — Mendukung Multi-Gambar & Multi-PDF M:N)

```mermaid
erDiagram
    innovations ||--o{ innovation_media : "memiliki galeri gambar (0..N)"
    innovations ||--o{ innovation_collaborations : "memiliki daftar kerjasama/integrasi (0..N)"
    innovations ||--o{ innovation_documents : "memiliki pustaka PDF (0..N)"
    innovation_collaborations }o--o{ innovation_documents : "ditautkan M:N via pivot"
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

### Cara Kerja Relasi Many-to-Many (M:N) Dokumen Kerjasama/Integrasi & PDF
Tabel pivot **`innovation_collaboration_document`** (`innovation_collaboration_id`, `innovation_document_id`, unique pair, `cascadeOnDelete`) memecahkan kebutuhan Anda secara tuntas:
1. **1 Berkas PDF → Banyak Item Kerjasama/Integrasi**: Misal pada inovasi *SIGITA SEHATI*, admin mengunggah **1 kali** berkas `PKS_BPJS_Kesehatan_2026.pdf`, lalu mencentangnya pada 4 baris sekaligus (*VClaim BPJS*, *Applicare BPJS*, *Mobile JKN BPJS*, dan *Antrian Online BPJS*) — **tanpa duplikasi berkas di disk**.
2. **1 Item Kerjasama/Integrasi → Banyak Berkas PDF**: Misal pada item *KSO dengan CV. Technomedik*, admin dapat menautkan `KSO_Induk_Technomedik.pdf` **sekaligus** `Addendum_KSO_2026.pdf`.
3. **Upload Sekali Jalan di Satu Form (Alpine.js)**:
   - Pada form Tambah/Edit Inovasi terdapat 2 sub-bagian berdampingan/berurutan:
     - **Pustaka Berkas PDF Inovasi**: daftar PDF yang sudah tersimpan + tombol **+ Tambah File PDF** (bisa unggah banyak file sekaligus, tiap file diberi Judul Dokumen, opsional Nomor/Tanggal, dan toggle *Publik*).
     - **Daftar Item Kerjasama / Integrasi**: tombol **+ Tambah Item Kerjasama/Integrasi** (`Jenis`: *Kerjasama (MoU/PKS/KSO)* atau *Integrasi Sistem*, `Uraian`, `Mitra`). Di setiap baris item muncul daftar **checkbox/pill multi-pilih** yang otomatis mencakup **seluruh PDF tersimpan MAUPUN PDF baru yang baru saja dipilih** di form yang sama — sehingga user dapat langsung mencentang pemetaan M:N dan menekan **Simpan** dalam 1 langkah!

### Manajemen Gambar untuk Website Publik
1. **Logo / Ikon Inovasi** (`innovations.logo_path`): 1 gambar rasio 1:1 (PNG/WebP/JPG/SVG aman, maks 2 MB) untuk avatar/ikon kartu & detail.
2. **Banner / Cover Thumbnail** (`innovations.banner_path`): 1 gambar lanskap (PNG/WebP/JPG, maks 5 MB) untuk hero/sampul di website.
3. **Galeri Gambar Tambahan** (`innovation_media` — `0..N` gambar per inovasi): mendukung multi-upload tangkapan layar aplikasi, foto fasilitas/ambulans, infografis, atau QR Code, lengkap dengan `media_role` (`gallery` / `screenshot` / `infographic` / `activity_photo`), `caption`, `alt_text`, urutan (`sort_order`), dan toggle `is_public`.
4. **Penyimpanan & Akses Berkas**: Disimpan terstruktur pada disk `public` (`storage/app/public/innovations/{id}/logos`, `banners`, `gallery`, `documents`), dilayani melalui route `/storage/{path}` eksisting dengan perlindungan khusus: berkas PDF yang berstatus **`is_public = false`** sebaiknya disimpan di disk privat (`local`, `storage/app/private/innovations/{id}/documents`) dan diakses melalui controller terotorisasi agar **tidak bisa diakses publik melalui tebakan URL langsung**! *(Sementara logo, banner, galeri, dan PDF berstatus `is_public = true` dilayani aman untuk website publik!)*

---

## 4. Rancangan Antarmuka, Akses & Integrasi Website Publik

### A. Modul Manajemen Internal (`/admin/innovations`)
- **Hak Akses**: `Administrator` + pengguna non-admin yang didelegasikan menu baru **`innovations_manage`** melalui `User::DELEGATABLE_MENUS` ([User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php)) — mengikuti pola persis seperti `master_barangs`!
- **Halaman Daftar (`index`)**:
  - Kartu ringkasan: Total Inovasi, Dipublikasikan, Draft, Aplikasi vs Tata Kelola, Total Dokumen Kerjasama/PDF.
  - Filter cepat: Pencarian teks, Bentuk Inovasi (`Aplikasi` / `Tata Kelola`), Status Publikasi (`Publik` / `Draft`), Status Operasional (`Aktif` / `Manual` / `Pengembangan` / `Nonaktif`), dan Tahun Launching.
  - Tombol cepat **Publish/Unpublish**, **Featured (Sorotan)**, **Pratinjau Publik**, **Edit**, **Hapus** (soft delete / arsip aman), serta **Ekspor CSV**.
- **Halaman Tambah/Edit (`create` / `edit`)**:
  - Terbagi menjadi bagian yang rapi:
    1. **Identitas & Penjelasan Inovasi** (Judul, Nama Singkat, Slug otomatis, Bentuk Inovasi, Status Operasional, Tanggal/Tahun Launching fleksibel, PIC & Unit/Sub-Unit opsional, Ringkasan, Penjelasan Lengkap, URL Eksternal, Permasalahan & Catatan + toggle visibilitas publik).
    2. **Media Gambar Website Publik** (Upload & preview Logo, Banner/Cover, serta Galeri Multi-Gambar dengan caption, alt text, peran media, dan tombol hapus).
    3. **Kerjasama / Integrasi & Pustaka Dokumen PDF (M:N)** (Multi-upload PDF + daftar item Kerjasama/Integrasi dinamis dengan pemilih multi-PDF).
- **Halaman Detail Internal (`show`)**: menampilkan seluruh info lengkap (termasuk Permasalahan, seluruh PDF internal/publik dengan tombol pratinjau/unduh, dan tombol *Lihat Tampilan Publik*).

### B. Integrasi Website Publik (Dua Opsi Saling Melengkapi)
1. **REST API JSON untuk Website Utama RSUD** (mengikuti pola [PaguApiController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/V1/PaguApiController.php) & Swagger/OpenAPI [ApiDocumentationController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/ApiDocumentationController.php)):
   - `GET /api/v1/innovations` — daftar inovasi yang berstatus `is_published = true` (filter `?type=`, `?year=`, `?featured=1`, `?status=`, `?search=`, paginasi / `?all=true`).
   - `GET /api/v1/innovations/{slug}` — detail lengkap 1 inovasi beserta URL absolut `logo_url`, `banner_url`, `gallery[]`, `collaborations[]` (hanya menyertakan PDF dengan `is_public = true`!), dan `issues` hanya bila `show_issues_publicly = true`.
   - Terdokumentasi langsung pada portal **Swagger UI / Redoc** SiPakar (`/api/documentation`).
2. **Halaman Katalog Publik Bawaan SiPakar (`/inovasi` & `/inovasi/{slug}`)** *(tanpa perlu login, seperti `/documentation`)*:
   - Menampilkan kartu visual inovasi dengan logo/banner, filter bentuk inovasi & pencarian, halaman detail lengkap dengan galeri gambar (*lightbox*), daftar kerjasama/integrasi, serta tombol unduh PDF khusus dokumen yang ditandai publik.

---

## 5. Rincian Berkas yang Akan Dibuat / Dimodifikasi

| Berkas | Aksi | Ringkasan |
|---|---|---|
| `database/migrations/2026_12_31_120000_create_innovations_tables.php` | Baru | Membuat 4 tabel: `innovations`, `innovation_media`, `innovation_collaborations`, `innovation_documents`, dan pivot `innovation_collaboration_document` |
| `app/Models/Innovation.php`, `InnovationMedia.php`, `InnovationCollaboration.php`, `InnovationDocument.php` | Baru | Model Eloquent + relasi M:N `belongsToMany`, helper URL media/dokumen, `LogsActivity` audit trail, serta scope `published()` |
| `app/Services/Innovations/InnovationService.php` | Baru | Transaksi sinkronisasi inovasi, upload & pembersihan berkas gambar/PDF (disk `public` vs `local` privat untuk PDF non-publik), pemetaan M:N dokumen lama & baru dalam satu submit, serta pemrosesan slug unik |
| `database/seeders/InnovationInitialSeeder.php` | Baru *(jika disetujui)* | Seeder idempoten 22 data awal dari [Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx) (normalisasi `"Apliasi"` → `"Aplikasi"`, pecah item kerjasama bernomor jadi `innovation_collaborations`, sertakan catatan kolom `J` *LEKONTANGI*) |
| `app/Http/Controllers/Admin/InnovationController.php` | Baru | CRUD internal, toggle publish/featured, stream/unduh PDF terotorisasi (termasuk PDF privat), ekspor CSV |
| `app/Http/Controllers/General/PublicInnovationController.php` | Baru *(jika Opsi A/C)* | Katalog publik `/inovasi`, detail `/inovasi/{slug}`, dan unduh PDF publik |
| `app/Http/Controllers/Api/V1/InnovationApiController.php` | Baru *(jika Opsi A/B)* | Endpoint REST API `/api/v1/innovations` & `/api/v1/innovations/{slug}` untuk website publik RSUD |
| [app/Models/User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php) | Ubah | Tambah delegasi menu `innovations_manage` pada `User::DELEGATABLE_MENUS` |
| [routes/web.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/web.php), [routes/api.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/api.php), [ApiDocumentationController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/ApiDocumentationController.php) | Ubah | Daftarkan rute internal (delegasi `menu_permission:innovations_manage`), rute publik `/inovasi`, rute API `/api/v1/innovations`, dan dokumentasi OpenAPI |
| `resources/views/admin/innovations/*` & `resources/views/public/innovations/*` | Baru | View manajemen CRUD + komponen upload multi-gambar & pemetaan M:N multi-PDF + halaman katalog publik |
| [resources/views/layouts/navigation.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/navigation.blade.php) | Ubah | Tambah tautan menu di navigasi Admin (Master Data / menu utama) dan dukungan menu delegasi |
| `tests/Feature/Innovations/InnovationManagementAndPublicApiTest.php` | Baru | Pengujian lengkap: CRUD, upload logo/banner/galeri, relasi M:N (1 PDF untuk banyak item kerjasama & 1 item kerjasama punya banyak PDF), keamanan PDF privat vs publik, toggle publish, hak akses delegasi, REST API, katalog publik, dan seeder 22 data Excel |

---

## 6. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter=Innovation`.
2. Jalankan kompilasi aset frontend menggunakan **`bun run build`**.
3. Jalankan pengujian regresi penuh aplikasi: `php -d memory_limit=512M vendor/bin/phpunit`.

---

## 7. Poin Konfirmasi Sebelum Eksekusi

> [!IMPORTANT]
> Mohon konfirmasi **4 keputusan berikut** agar saya dapat memfinalkan rencana dan mulai mengeksekusi kode:
>
> 1. **Nama Fitur Pilihan Anda**:
>    - **Bank Inovasi** *(Rekomendasi)*, **Etalase Inovasi**, **Inovasi RSUD**, atau tetap **Daftar Inovasi**?
>
> 2. **Cara Penyajian ke Website Publik**:
>    - **Opsi A *(Rekomendasi — Keduanya)***: Sediakan **REST API JSON** (`/api/v1/innovations` & `/api/v1/innovations/{slug}`) untuk ditarik website utama RSUD **DAN** **Halaman Katalog Publik** langsung di SiPakar (`/inovasi` & `/inovasi/{slug}` tanpa login).
>    - **Opsi B**: Hanya **REST API JSON** + halaman manajemen internal.
>    - **Opsi C**: Hanya **Halaman Katalog Publik** di SiPakar + halaman manajemen internal.
>    - *(Jika memakai REST API: apakah endpoint `/api/v1/innovations` dilindungi **API Key** sama seperti `/api/v1/pagu`, atau **publik read-only tanpa API Key**?)*
>
> 3. **Visibilitas Data Internal ke Publik (`Permasalahan` & `PDF Kerjasama/Integrasi`)**:
>    - **Opsi 1 *(Rekomendasi — Aman secara Default)***: `Permasalahan` disembunyikan dari publik secara default (bisa diaktifkan per inovasi), dan setiap file **PDF Kerjasama/Integrasi** disimpan privat secara default sampai admin mencentang *"Tampilkan di Publik"* untuk PDF tersebut.
>    - **Opsi 2**: Tampilkan `Permasalahan` dan seluruh PDF ke publik secara default.
>
> 4. **Hak Akses Delegasi & Import Awal 22 Data Excel**:
>    - Setuju hak akses dikelola oleh **Administrator + staf yang didelegasikan melalui `menu_permissions`** (`innovations_manage`), serta dibuatkan **seeder/import awal** untuk 22 data inovasi dari [Daftar Inovasi RSUD Kardinah.xlsx](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Daftar%20Inovasi%20RSUD%20Kardinah.xlsx) (beserta normalisasi typo `"Apliasi"` → `"Aplikasi"` dan pemecahan item kerjasama bernomor)?
