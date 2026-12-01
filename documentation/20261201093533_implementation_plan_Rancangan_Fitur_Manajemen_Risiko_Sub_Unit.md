# Rencana Implementasi (Final Revisi): Fitur Manajemen Risiko (Kertas Kerja Sub Unit)

Dokumen ini merupakan revisi final rencana implementasi fitur **Manajemen Risiko** berdasarkan [Kertas Kerja Manajemen Risiko.outline.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Kertas%20Kerja%20Manajemen%20Risiko.outline.md), matriks skoring pada [Matriks_Analisa_Risiko.png](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Matriks_Analisa_Risiko.png), serta seluruh konfirmasi aturan bisnis dari Anda.

---

## 1. Keputusan Bisnis Terkonfirmasi

Seluruh poin rancangan utama telah disepakati sebagai dasar arsitektur:
1. **Lingkup & Periode**: Kertas Kerja Manajemen Risiko disusun **per Sub Unit per Tahun Anggaran** (`(sub_unit_id, year)` unik pada `risk_worksheets`).
2. **Hierarki Relasi Inti**:
   - `1` Kertas Kerja Sub Unit (`# Sub Unit`) → memiliki banyak **Pekerjaan** (`1..N`).
   - `1` Pekerjaan (`## Pekerjaan1..N`) → memiliki banyak **Tahap** (`1..N`).
   - `1` Tahap → memiliki banyak **Risiko beserta masing-masing indikator `Controllable / Uncontrollable`** (`1..N`).
3. **Sebab & Sumber (`Sebab&Sumber`)**: `Sebab` diisi dengan **teks bebas**, sedangkan `Sumber` berupa opsi pilihan **`Internal`** atau **`Eksternal`** (`1..N` per Risiko).
4. **Matriks Skoring Risiko (`Dampak&SkalaDampak&SkalaKemungkinan&SKORING`)**: Menggunakan **Matriks Analisis Risiko 5 × 5 non-linear (Tabel 9)** dengan nilai `SKORING` `1–25` hasil lookup `(Tingkat Kemungkinan, Tingkat Dampak)`, bukan perkalian biasa.
5. **Pemantauan (`MetodePemantauan&PenanggungJawab&WaktuPelaksanaan`)**: Menggunakan relasi **`1..N`** (`hasMany`) agar mendukung pemantauan berkala maupun berlapis.
6. **Bukti pada Kejadian Aktual (`WaktuKejadian` → `LinkDataDukung`)**: Pada antarmuka saat ini cukup menggunakan input **tautan URL (`Link`)**, namun di lapis basis data dan layanan backend **dirancang memakai tabel evidence terpisah (`risk_incident_evidences`)** agar di masa depan fitur **unggah banyak berkas (multi-file upload)** dapat langsung diaktifkan tanpa merombak skema tabel inti atau memigrasikan ulang data link lama.
7. **Hak Input Khusus**: Penyusunan dan penginputan Kertas Kerja Sub Unit hanya boleh dilakukan oleh **Operator yang memiliki izin khusus** di Sub Unit terkait.

---

## 2. Spesifikasi Matriks Analisis Risiko 5 × 5 (`Tabel 9`)

Berdasarkan [Matriks_Analisa_Risiko.png](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Matriks_Analisa_Risiko.png), perhitungan `SKORING` (`risk_score`) ditentukan secara otomatis oleh `RiskScoringHelper` di server dan dipratinjau secara *real-time* di form input menggunakan matriks berikut:

### A. Tabel Lookup Skor `(Tingkat Kemungkinan × Tingkat Dampak)`

| Tingkat Kemungkinan ↓ \ Tingkat Dampak → | **1**<br>Tidak Signifikan | **2**<br>Minor | **3**<br>Moderat | **4**<br>Signifikan | **5**<br>Sangat Signifikan |
|---|---|---|---|---|---|
| **5 — Hampir pasti terjadi** | `11` (Sedang) | `15` (Sedang) | `18` (Tinggi) | `23` (Sangat Tinggi) | `25` (Sangat Tinggi) |
| **4 — Sering terjadi** | `6` (Rendah) | `12` (Sedang) | `16` (Tinggi) | `19` (Tinggi) | `24` (Sangat Tinggi) |
| **3 — Kadang terjadi** | `4` (Sangat Rendah) | `8` (Rendah) | `14` (Sedang) | `17` (Tinggi) | `22` (Sangat Tinggi) |
| **2 — Jarang terjadi** | `2` (Sangat Rendah) | `7` (Rendah) | `10` (Rendah) | `13` (Sedang) | `21` (Sangat Tinggi) |
| **1 — Hampir tidak terjadi** | `1` (Sangat Rendah) | `3` (Sangat Rendah) | `5` (Sangat Rendah) | `9` (Rendah) | `20` (Sangat Tinggi) |

### B. Kategori Tingkat Risiko & Zona Warna
- **Skor `1 – 5` (Hijau Tua)**: **Sangat Rendah**
- **Skor `6 – 10` (Hijau Muda)**: **Rendah**
- **Skor `11 – 15` (Kuning)**: **Sedang**
- **Skor `16 – 19` (Oranye)**: **Tinggi**
- **Skor `20 – 25` (Merah)**: **Sangat Tinggi**

> [!NOTE]
> Karena `SKORING` dicatat pada masing-masing `Dampak`, setiap Dampak (`1..N`) menyimpan `impact_scale` (`1–5`), `likelihood_scale` (`1–5`), `risk_score` (`1–25`), dan `risk_level`. Sementara pada entitas induk `risk_items`, sistem otomatis menyinkronkan `highest_risk_score` dan `highest_risk_level` dari skor dampak tertinggi agar memudahkan pemeringkatan dan pemfilteran pada peta matriks 5×5 di Dashboard.

---

## 3. Pemetaan Entitas & Desain Skema Basis Data Relasional (ERD)

Seluruh entitas menggunakan tabel ternormalisasi dengan konvensi `LogsActivity`, `TracksUserAudit` (`created_by`, `updated_by`), serta `SoftDeletes` pada entitas struktural utama.

```mermaid
erDiagram
    sub_units ||--o{ risk_worksheets : "memiliki per tahun"
    units ||--o{ risk_worksheets : "menaungi"
    risk_worksheets ||--o{ risk_jobs : "1 SubUnit/Tahun - N Pekerjaan"
    risk_jobs ||--o{ risk_stages : "1 Pekerjaan - N Tahap"
    risk_stages ||--o{ risk_items : "1 Tahap - N Risiko & Controllable"

    risk_items ||--o{ risk_causes : "1..N Sebab & Sumber(Int/Eks)"
    risk_items ||--o{ risk_impacts : "1..N Dampak & Skoring(1-25)"
    risk_impacts ||--o{ risk_impact_parties : "1..N Pihak Terdampak"

    risk_items ||--o{ risk_existing_controls : "1..N Pengendalian Ada"
    risk_items ||--o{ risk_control_gaps : "1..N Celah Pengendalian"
    risk_items ||--o{ risk_treatment_plans : "1..N RTP & Waktu"
    risk_treatment_plans ||--o{ risk_treatment_communications : "1..N Media Komunikasi & Waktu"
    risk_treatment_communications ||--o{ risk_communication_participants : "1..N Penyedia & Penerima"

    risk_items ||--o{ risk_monitorings : "1..N Pemantauan Berkala/Berlapis"
    risk_items ||--o{ risk_incidents : "0..N WaktuKejadian"
    risk_incidents ||--o{ risk_incident_causes : "1..N Sebab Aktual"
    risk_incidents ||--o{ risk_incident_impacts : "1..N Dampak Aktual"
    risk_incidents ||--o{ risk_incident_evidences : "1..N LinkDataDukung (siap multi-file)"
```

### Rincian Struktur Tabel & Kolom Baru

#### 0. Tambahan Izin Khusus pada Tabel `users`
- Kolom boolean **`can_manage_risk`** (`default(false)`): Menandai Operator yang berizin khusus untuk membuat, mengedit, dan mengisi Kertas Kerja Manajemen Risiko di Sub Unit miliknya.
  - *Mengapa dipisah dari `can_propose` (izin RBA)?* Agar Administrator dapat memberi izin penyusun Manajemen Risiko secara independen (misalnya penanggung jawab mutu ruangan yang belum tentu pengusul anggaran RBA), tanpa mengganggu hak RBA maupun RKBMD yang sudah berjalan.
  - Pada model [User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php) ditambahkan helper `canManageRisk(): bool` serta kontrol UI pada form Tambah/Edit User di Admin Panel (`can_manage_risk` checkbox khusus role Operator).

#### 1. `risk_worksheets` (Konteks `# Sub Unit` per Tahun Anggaran)
- `id`, `unit_id` (FK `units`), `sub_unit_id` (FK `sub_units`, nullable bila unit non-sub-unit), `year` (`unsignedSmallInteger`)
- `title` (`string`), `notes` (`text` nullable), `is_active` (`boolean` default `true`)
- `created_by`, `updated_by` (FK `users`), `timestamps()`, `softDeletes()`
- Unique index: `(sub_unit_id, year)`

#### 2. `risk_jobs` (`## Pekerjaan1..N`)
- `id`, `risk_worksheet_id` (FK `risk_worksheets` `onDelete('cascade')`)
- `order` (`unsignedInteger` default `1`), `name` (`string`), `description` (`text` nullable)
- `created_by`, `updated_by`, `timestamps()`, `softDeletes()`

#### 3. `risk_stages` (`* Tahap1..N`)
- `id`, `risk_job_id` (FK `risk_jobs` `onDelete('cascade')`)
- `order` (`unsignedInteger` default `1`), `name` (`string`), `description` (`text` nullable)
- `created_by`, `updated_by`, `timestamps()`, `softDeletes()`

#### 4. `risk_items` (`risiko & Controllable?` — Banyak Risiko per Tahap)
- `id`, `risk_stage_id` (FK `risk_stages` `onDelete('cascade')`)
- `order` (`unsignedInteger` default `1`)
- `risk_statement` (`text`)
- `is_controllable` (`boolean` default `true`)
- `highest_risk_score` (`unsignedSmallInteger` default `0` — skor `1–25` tertinggi dari `risk_impacts`)
- `highest_risk_level` (`string` nullable — `Sangat Rendah` / `Rendah` / `Sedang` / `Tinggi` / `Sangat Tinggi`)
- `created_by`, `updated_by`, `timestamps()`, `softDeletes()`

#### 5. `risk_causes` (`* Sebab1&Sumber` .. `N`)
- `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`
- `cause_description` (`text` — teks bebas), `source` (`enum/string`: `'Internal'` | `'Eksternal'`), `timestamps()`

#### 6. `risk_impacts` & `risk_impact_parties` (`* Dampak1&SkalaDampak&SkalaKemungkinan&SKORING` + `Pihak terdampak1..N`)
- **`risk_impacts`**: `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `impact_description` (`text`), `impact_scale` (`unsignedTinyInteger` 1–5), `likelihood_scale` (`unsignedTinyInteger` 1–5), `risk_score` (`unsignedSmallInteger` 1–25 via lookup Tabel 9), `risk_level` (`string`), `timestamps()`
- **`risk_impact_parties`**: `id`, `risk_impact_id` (FK `risk_impacts` `onDelete('cascade')`), `order`, `party_name` (`string`), `timestamps()`

#### 7. `risk_existing_controls` & `risk_control_gaps`
- **`risk_existing_controls`** (`* PengendalianYangSudahAda1..N`): `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `description` (`text`), `timestamps()`
- **`risk_control_gaps`** (`* CelahPengendalian1..N`): `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `description` (`text`), `timestamps()`

#### 8. `risk_treatment_plans`, `risk_treatment_communications`, & `risk_communication_participants`
- **`risk_treatment_plans`** (`* RencanaTindakPengendalian1&WaktuPelaksanaan` .. `N`):
  - `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `action_plan` (`text`), `execution_time_label` (`string`), `execution_start_date` (`date` nullable), `execution_end_date` (`date` nullable), `progress_status` (`string` default `'planned'`), `timestamps()`
- **`risk_treatment_communications`** (`* Media/BentukSaranaKomunikasi1&WaktuPelaksanaan(tanggal/periodewaktu)` .. `N`):
  - `id`, `risk_treatment_plan_id` (FK `risk_treatment_plans` `onDelete('cascade')`), `order`, `communication_media` (`string`), `execution_type` (`string` default `'period'`), `execution_time_label` (`string`), `execution_date` (`date` nullable), `execution_end_date` (`date` nullable), `timestamps()`
- **`risk_communication_participants`** (`PenyediaInformasi1..N` & `PenerimaInformasi1..N`):
  - `id`, `risk_treatment_communication_id` (FK `risk_treatment_communications` `onDelete('cascade')`), `order`, `role_type` (`'provider'` | `'receiver'`), `participant_name` (`string`), `user_id` (nullable FK `users`), `sub_unit_id` (nullable FK `sub_units`), `timestamps()`

#### 9. `risk_monitorings` (`* MetodePemantauan&PenanggungJawab&WaktuPelaksanaan` — `1..N`)
- `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `monitoring_method` (`text`), `responsible_name` (`string`), `responsible_user_id` (nullable FK `users`), `execution_time_label` (`string`), `execution_start_date` (`date` nullable), `execution_end_date` (`date` nullable), `timestamps()`

#### 10. `risk_incidents`, `risk_incident_causes`, `risk_incident_impacts`, & `risk_incident_evidences` (`* WaktuKejadian1..N`)
- **`risk_incidents`**:
  - `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `occurred_at` (`datetime` nullable), `occurred_time_label` (`string` nullable), `follow_up_description` (`text` nullable — `UraianTindakLanjut`), `created_by`, `updated_by` (FK `users`), `timestamps()`
- **`risk_incident_causes`** (`Sebab1..N`):
  - `id`, `risk_incident_id` (FK `risk_incidents` `onDelete('cascade')`), `risk_cause_id` (nullable FK `risk_causes` `nullOnDelete()`), `description` (`text`), `order`, `timestamps()`
- **`risk_incident_impacts`** (`Dampak1..N`):
  - `id`, `risk_incident_id` (FK `risk_incidents` `onDelete('cascade')`), `risk_impact_id` (nullable FK `risk_impacts` `nullOnDelete()`), `description` (`text`), `order`, `timestamps()`
- **`risk_incident_evidences`** (`LinkDataDukung` sekarang + arsitektur siap **unggah banyak berkas** di masa depan):
  - `id`, `risk_incident_id` (FK `risk_incidents` `onDelete('cascade')`), `order` (`unsignedInteger` default `1`)
  - `evidence_type` (`string` default `'link'` — nilai `'link'` atau `'file'`)
  - `title` (`string` nullable — label opsional bukti dukung)
  - `url` (`text` nullable — terisi saat `evidence_type = 'link'`)
  - `file_path` (`string` nullable — disiapkan untuk path penyimpanan saat `evidence_type = 'file'` di masa depan)
  - `original_filename` (`string` nullable)
  - `mime_type` (`string` nullable)
  - `file_size` (`unsignedBigInteger` nullable)
  - `created_by` (nullable FK `users`), `timestamps()`
  - *Desain Ekstensibilitas*: Tahap ini form mencatat input **Link Data Dukung (`url`)** ke tabel `risk_incident_evidences` (`evidence_type = 'link'`), dan service `RiskEvidenceService` sudah memisahkan handler tipe `'link'` vs `'file'` sehingga penambahan fitur multi-file upload kelak cukup membuka input upload di form tanpa perubahan skema tabel ataupun migrasi data.

---

## 4. Matriks Hak Akses & Integrasi Sistem

| Peran / Kondisi | Lingkup Data yang Dilihat | Hak Input / Edit / Hapus Kertas Kerja & Kejadian |
|---|---|---|
| **Operator dengan `can_manage_risk = true`** | Sub-Unit miliknya (`sub_unit_id`) | **Penuh** pada Sub-Unit miliknya (membuat kertas kerja tahunan, menambah/edit Pekerjaan, Tahap, Risiko, Detail, & Kejadian) |
| **Operator dengan `can_manage_risk = false`** | Sub-Unit miliknya (`sub_unit_id`) | **Hanya Baca (*Read-Only*)** — tidak dapat membuat/mengubah/menghapus data (`403` pada seluruh aksi mutasi) |
| **Supervisor (`unit_id`)** | Seluruh Sub-Unit di bawah Unit kerjanya | **Hanya Baca (*Read-Only*)** lintas Sub-Unit dalam Unitnya untuk keperluan pemantauan & cetak rekap |
| **Administrator** | Seluruh Unit & Sub-Unit se-RSUD | **Penuh** (melihat seluruh RSUD, mencetak rekap RS, serta mengelola izin `can_manage_risk` di Manajemen User) |
| **Delegasi (`User::DELEGATABLE_MENUS` opsional)** | Lintas Unit/Sub-Unit | Disiapkan opsi key delegasi `risk_management_monitor` bila Admin ingin menugaskan akun staf Mutu/Komite Risiko untuk memantau seluruh Sub-Unit |

### Integrasi Lain dengan Sistem Existing
- **Audit Trail**: Memakai [LogsActivity.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Traits/LogsActivity.php) & `TracksUserAudit` untuk mencatat seluruh aktivitas pada `activity_logs`.
- **Navigasi**: Tautan menu **`🛡️ Manajemen Risiko`** pada navbar utama (`resources/views/layouts/navigation.blade.php` desktop & mobile) untuk **Operator**, **Supervisor**, dan **Administrator**.
- **Cetak & Ekspor**: Cetak **Kertas Kerja Manajemen Risiko PDF Landscape** via `mpdf/mpdf` (menampilkan seluruh kolom dari Pekerjaan, Tahap, Risiko, Controllable?, Sebab & Sumber, Dampak & Skoring & Pihak Terdampak, Pengendalian, Celah, RTP & Komunikasi, Pemantauan `1..N`, hingga Kejadian Aktual + Link Data Dukung) serta tombol **Export CSV/Excel**.

---

## 5. Rancangan Antarmuka (UI/UX) Bertingkat (Progressive Disclosure)

1. **Dashboard & Register Kertas Kerja (`risk-management.index`)**:
   - Filter **Tahun Anggaran**, **Unit**, **Sub-Unit**, **Status Controllable**, dan **Level Risiko** (`Sangat Rendah` s.d. `Sangat Tinggi`).
   - **Matriks Analisis Risiko 5 × 5 Interaktif** persis mengikuti warna dan angka `1–25` dari **Tabel 9** (klik sel mana pun otomatis memfilter daftar risiko pada kombinasi Kemungkinan × Dampak tersebut).
   - Daftar Kertas Kerja per Sub-Unit per Tahun lengkap dengan progres jumlah Pekerjaan, Tahap, Risiko, RTP, Pemantauan, dan Kejadian Aktual (tombol `+ Buat Kertas Kerja Tahun [YYYY]` hanya muncul bagi Operator berizin `can_manage_risk` atau Administrator).
2. **Workspace Kertas Kerja (`risk-management.worksheets.show`)**:
   - Struktur hierarkis jelas: **Pekerjaan (`1..N`) → Tahap (`1..N`) → Daftar Risiko (`1..N`)**.
   - Tombol `+ Tambah Pekerjaan` & fitur **"Salin Struktur dari Tahun Sebelumnya"** (`cloneFromPreviousYear` yang menyalin Pekerjaan, Tahap, Risiko, dan analisis dasarnya tanpa menyalin log Kejadian Aktual).
   - Tiap blok **Pekerjaan** menampilkan daftar **Tahap**, dan tiap **Tahap** menampilkan daftar **Risiko** beserta badge `Controllable` / `Uncontrollable`, badge warna skor tertinggi (`1–25` + level), ringkasan jumlah child, dan tombol **"Kelola Detail Risiko →"**.
3. **Ruang Detail 1 Risiko (`risk-management.risks.show`)** — *Breadcrumb* `Sub Unit (Tahun) › Pekerjaan › Tahap › Risiko` dengan **5 Tab Fokus**:
   - **Tab 1 — Sebab & Dampak (Skoring Tabel 9)**:
     - Repeater `Sebab` (teks bebas) + pilihan **`Sumber`** (`Internal` / `Eksternal`).
     - Repeater `Dampak`: pilihan `Skala Dampak (1–5: Tidak Signifikan s.d. Sangat Signifikan)`, `Skala Kemungkinan (1–5: Hampir tidak terjadi s.d. Hampir pasti terjadi)`, **pratinjau real-time `SKORING` & badge warna 5 zona Tabel 9**, dan multi-input **`Pihak Terdampak` (`1..N`)**.
   - **Tab 2 — Pengendalian & Celah**:
     - Repeater `Pengendalian Yang Sudah Ada` (`1..N`) + Repeater `Celah Pengendalian` (`1..N`).
   - **Tab 3 — RTP & Sarana Komunikasi**:
     - Repeater `Rencana Tindak Pengendalian` + `Waktu Pelaksanaan` (`1..N`).
     - Sub-panel/modal di setiap RTP untuk mengelola daftar `Media/Bentuk Sarana Komunikasi & Waktu Pelaksanaan (tanggal tunggal / rentang tanggal / periode waktu)` (`1..N`), disertai multi-input `Penyedia Informasi` (`1..N`) dan `Penerima Informasi` (`1..N`).
   - **Tab 4 — Pemantauan Berkala/Berlapis (`1..N`)**:
     - Repeater/daftar `Metode Pemantauan`, `Penanggung Jawab`, dan `Waktu Pelaksanaan` yang mendukung lebih dari 1 entri pemantauan.
   - **Tab 5 — Kejadian Aktual (`Waktu Kejadian` `1..N`)**:
     - Timeline/tabel kejadian nyata: `Waktu Kejadian`, `Sebab1..N` & `Dampak1..N` (dengan tombol *"Ambil Cepat dari Sebab/Dampak Teridentifikasi"* maupun input bebas baru), daftar **`Link Data Dukung`** (`risk_incident_evidences` tipe `link`), dan `Uraian Tindak Lanjut`.

---

## 6. Rencana Tahapan Eksekusi & Verifikasi

1. **Fase 1 — Database, Konfigurasi & Model Inti**:
   - Migrasi kolom `users.can_manage_risk` + seluruh tabel modul Manajemen Risiko + `risk_incident_evidences`.
   - Helper `App\Support\RiskMatrix` (`Tabel 9` 5×5 lookup & color helper + unit test seluruh 25 kombinasi).
   - Seluruh Model Eloquent beserta relasi bertingkat, `LogsActivity`, `TracksUserAudit`, dan sinkronisasi otomatis `highest_risk_score` / `highest_risk_level`.
2. **Fase 2 — Kebijakan Akses, Layanan & Controller**:
   - `RiskAccessPolicy` / otorisasi (`canManageRisk()` untuk mutasi Sub-Unit, read-only untuk Operator non-izin & Supervisor Unit terkait, kontrol penuh Admin).
   - `RiskEvidenceService` (abstraksi `link` saat ini, siap multi-`file` di masa depan) & `RiskWorksheetCloneService`.
   - Controller terstruktur untuk Worksheet, Pekerjaan, Tahap, Risiko + 5 aspek analisis, Kejadian Aktual, serta Update `Admin\UserController` agar izin `can_manage_risk` dapat dikonfigurasi.
3. **Fase 3 — UI Blade, Alpine.js, Cetak PDF (`mPDF`) & Export CSV**:
   - View Index + Matriks Tabel 9 interaktif 5×5, Workspace `Pekerjaan → Tahap → Risiko`, Ruang Detail 5 Tab, cetak PDF Landscape via `mpdf/mpdf`, Export CSV, dan integrasi menu `🛡️ Manajemen Risiko` pada `layouts/navigation.blade.php`.
4. **Fase 4 — Pengujian Lengkap & Build**:
   - Unit Test lengkap `RiskMatrixTest` (validasi 25 sel `Tabel 9`) dan Feature Tests isolasi akses (`can_manage_risk = true` vs `false`, lintas Sub-Unit `403`, Supervisor read-only, Admin penuh), CRUD seluruh level `1..N`, pencatatan `risk_incident_evidences`, salin tahun sebelumnya, dan PDF/CSV export.
   - Build aset Vite (`npm run build`) dan eksekusi seluruh test suite PHPUnit hingga 100% lulus.

---

> [!IMPORTANT]
> Seluruh poin konfirmasi desain sudah lengkap dan terakomodasi dalam dokumen ini. Jika sudah sesuai, silakan setujui / beri instruksi **"lanjutkan"** untuk memulai eksekusi implementasi Fase 1–4.
