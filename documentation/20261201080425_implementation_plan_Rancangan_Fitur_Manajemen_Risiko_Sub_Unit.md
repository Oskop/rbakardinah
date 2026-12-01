# Rencana Implementasi (Revisi): Fitur Manajemen Risiko (Kertas Kerja Sub Unit)

Dokumen ini merupakan revisi rencana implementasi berdasarkan rancangan pada [Kertas Kerja Manajemen Risiko.outline.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Kertas%20Kerja%20Manajemen%20Risiko.outline.md) serta konfirmasi struktur relasi: **satu Pekerjaan memiliki banyak Tahap**, dan **satu Tahap memiliki banyak Risiko beserta masing-masing indikator dapat dikendalikan (`Controllable`) atau tidak (`Uncontrollable`)**.

---

## 1. Analisis Pemetaan Entitas dari Outline MindMup

Berdasarkan aturan notasi bahwa **`&` memisahkan entitas/atribut data**, **akhiran `1, 2, 3` menandakan kardinalitas majemuk (`1..N`)**, serta konfirmasi bahwa **`Tahap` dan `Risiko` berelasi `1..N`**, struktur hierarki lengkapnya adalah:

| Level | Notasi / Struktur | Interpretasi Relasi & Entitas | Kardinalitas |
|---|---|---|---|
| 0 | `# Sub Unit` | Konteks pemilik kertas kerja (`sub_units` + `units` + Tahun/Periode) melalui header Kertas Kerja Risiko (`risk_worksheets`) | `1` per Sub Unit per Tahun |
| 1 | `## Pekerjaan1..N` | Daftar pekerjaan / proses bisnis / layanan utama pada Sub Unit | **`1..N` per Kertas Kerja Sub Unit** |
| 2 | `* Tahap1..N` | Tahapan proses kerja di dalam suatu Pekerjaan (`risk_stages`) | **`1..N` per Pekerjaan** |
| 3 | `risiko & Controllable?` | Daftar risiko yang dapat muncul pada satu Tahap beserta masing-masing status dapat dikendalikan/tidaknya (`risk_items`) | **`1..N` per Tahap** *(dikonfirmasi)* |
| 4a | `  * Sebab1&Sumber` .. `N` | Akar penyebab risiko beserta kategorisasi sumber penyebab (`Sumber`) | `1..N` per Risiko |
| 4b | `  * Dampak1&SkalaDampak&SkalaKemungkinan&SKORING` .. `N` | Uraian dampak beserta nilai `SkalaDampak`, `SkalaKemungkinan`, dan kalkulasi `SKORING` | `1..N` per Risiko |
| 5b | `    * Pihak terdampak1` .. `N` | Daftar pihak yang terkena dampak dari masing-masing Dampak | `1..N` per Dampak |
| 4c | `  * PengendalianYangSudahAda1` .. `N` | Pengendalian internal yang saat ini sudah berjalan | `1..N` per Risiko |
| 4d | `  * CelahPengendalian1` .. `N` | Kelemahan/celah dari pengendalian yang ada | `1..N` per Risiko |
| 4e | `  * RencanaTindakPengendalian1&WaktuPelaksanaan` .. `N` | Rencana mitigasi/pengendalian tambahan beserta target waktu pelaksanaan | `1..N` per Risiko |
| 5e | `    * Media/BentukSaranaKomunikasi1&WaktuPelaksanaan(tanggal/periodewaktu)` .. `N` | Sarana komunikasi atas RTP beserta waktu pelaksanaan (tanggal atau rentang/periode) | `1..N` per RTP |
| 6e | `      * PenyediaInformasi1..N` & `PenerimaInformasi1..N` | Daftar penyedia informasi dan penerima informasi pada sarana komunikasi tersebut | `1..N` Penyedia & `1..N` Penerima per Media |
| 4f | `  * MetodePemantauan&PenanggungJawab&WaktuPelaksanaan` | Mekanisme pemantauan, penanggung jawab (PJ), dan waktu pemantauan | `1` atau `1..N` per Risiko |
| 4g | `  * WaktuKejadian1` .. `N` | Realisasi / log insiden aktual saat risiko benar-benar terjadi di lapangan | `0..N` per Risiko |
| 5g | `    * Sebab1..N`, `Dampak1..N`, `LinkDataDukung`, `UraianTindakLanjut` | Detail sebab aktual, dampak aktual, tautan bukti dukung, dan tindak lanjut atas kejadian spesifik | `1..N` Sebab & Dampak aktual; `LinkDataDukung` & `UraianTindakLanjut` per Kejadian |

> [!TIP]
> **Observasi Penting terhadap Rancangan Anda:**
> 1. **Hierarki 1 Pekerjaan → Banyak Tahap → Banyak Risiko (+ Controllable?)** menjadikan pemetaan risiko sangat rapi: satu tahapan prosedur (mis. *"Verifikasi Kelengkapan Berkas"* atau *"Pelayanan Obat Rawat Jalan"*) bisa langsung memiliki beberapa risiko berbeda (mis. satu risiko bersifat `Controllable` seperti salah input petugas, dan risiko lain bersifat `Uncontrollable` seperti gangguan jaringan listrik/vendor pusat).
> 2. **Skoring berada pada level Dampak**, bukan tunggal pada level Risiko, sehingga setiap dampak membawa `SkalaDampak`, `SkalaKemungkinan`, dan `SKORING` sendiri, sementara di level Risiko / Tahap / Pekerjaan sistem menghitung ringkasan **Skor Tertinggi (`MAX(risk_score)`)**.
> 3. **Pemisahan Sisi Perencanaan vs Realisasi Kejadian (`WaktuKejadian`)** membentuk *Risk Register + RTP + Komunikasi + Pemantauan* sekaligus *Log Kejadian Aktual*.

---

## 2. Desain Skema Basis Data Relasional (ERD)

Seluruh entitas disimpan ke dalam tabel ternormalisasi dengan konvensi `LogsActivity`, `TracksUserAudit` (`created_by`, `updated_by`), serta `SoftDeletes` pada entitas utama agar selaras dengan modul RBA/RKBMD yang sudah ada di aplikasi.

```mermaid
erDiagram
    sub_units ||--o{ risk_worksheets : "memiliki"
    units ||--o{ risk_worksheets : "menaungi"
    risk_worksheets ||--o{ risk_jobs : "1 worksheet - N Pekerjaan"
    risk_jobs ||--o{ risk_stages : "1 Pekerjaan - N Tahap"
    risk_stages ||--o{ risk_items : "1 Tahap - N Risiko & Controllable"

    risk_items ||--o{ risk_causes : "memiliki Sebab & Sumber"
    risk_items ||--o{ risk_impacts : "memiliki Dampak & Skoring"
    risk_impacts ||--o{ risk_impact_parties : "berdampak pada"

    risk_items ||--o{ risk_existing_controls : "memiliki Pengendalian Ada"
    risk_items ||--o{ risk_control_gaps : "memiliki Celah"
    risk_items ||--o{ risk_treatment_plans : "memiliki RTP"
    risk_treatment_plans ||--o{ risk_treatment_communications : "dikomunikasikan via"
    risk_treatment_communications ||--o{ risk_communication_participants : "melibatkan Penyedia & Penerima"

    risk_items ||--o{ risk_monitorings : "dipantau dengan"
    risk_items ||--o{ risk_incidents : "terjadi pada WaktuKejadian"
    risk_incidents ||--o{ risk_incident_causes : "dipicu Sebab Aktual"
    risk_incidents ||--o{ risk_incident_impacts : "menimbulkan Dampak Aktual"
```

### Rincian Struktur Tabel Baru

#### 1. `risk_worksheets` (Konteks `# Sub Unit` per Periode/Tahun)
- `id`, `unit_id` (FK `units`), `sub_unit_id` (FK `sub_units`, nullable bila unit tanpa sub-unit), `year` (`unsignedSmallInteger`), `rba_period_id` (nullable FK `rba_periods`)
- `title` (`string`), `status` (`string` default `'draft'`), `notes` (`text` nullable), `reviewed_by` (nullable FK `users`), `reviewed_at` (`timestamp` nullable)
- `created_by`, `updated_by` (FK `users`), `timestamps()`, `softDeletes()`
- Unique index: `(sub_unit_id, year)`

#### 2. `risk_jobs` (`## Pekerjaan1..N` — Banyak Pekerjaan per Sub Unit)
- `id`, `risk_worksheet_id` (FK `risk_worksheets` `onDelete('cascade')`)
- `order` (`unsignedInteger` default 1), `code` (`string` nullable), `name` (`string`), `description` (`text` nullable)
- `created_by`, `updated_by`, `timestamps()`, `softDeletes()`

#### 3. `risk_stages` (`* Tahap1..N` — Banyak Tahap per Pekerjaan)
- `id`, `risk_job_id` (FK `risk_jobs` `onDelete('cascade')`)
- `order` (`unsignedInteger` default 1), `name` (`string`), `description` (`text` nullable)
- `created_by`, `updated_by`, `timestamps()`, `softDeletes()`

#### 4. `risk_items` (`risiko & Controllable?` — Banyak Risiko per Tahap)
- `id`, `risk_stage_id` (FK `risk_stages` `onDelete('cascade')`)
- `order` (`unsignedInteger` default 1)
- `risk_statement` (`text` — uraian pernyataan risiko)
- `is_controllable` (`boolean` default `true` — indikator `Controllable` vs `Uncontrollable`)
- `highest_risk_score` (`unsignedSmallInteger` default `0` — cache kalkulasi skor tertinggi dampak)
- `highest_risk_level` (`string` nullable — `Rendah`/`Sedang`/`Tinggi`/`Ekstrem`)
- `created_by`, `updated_by`, `timestamps()`, `softDeletes()`
- *Catatan Alur Input*: Pada halaman Pekerjaan & Tahap, di bawah tiap kartu `Tahap` tersedia tombol langsung **`+ Tambah Risiko`** untuk menambah banyak risiko di dalam Tahap tersebut (termasuk saat membuat Tahap baru, bisa langsung mengisikan Tahap beserta satu atau lebih Risiko awalnya).

#### 5. `risk_causes` (`* Sebab1&Sumber` .. `N` per Risiko)
- `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`
- `cause_description` (`text`), `source` (`string`), `timestamps()`

#### 6. `risk_impacts` & `risk_impact_parties` (`* Dampak1&SkalaDampak&SkalaKemungkinan&SKORING` + `Pihak terdampak1..N`)
- **`risk_impacts`**: `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `impact_description` (`text`), `impact_scale` (`unsignedTinyInteger`), `likelihood_scale` (`unsignedTinyInteger`), `risk_score` (`unsignedSmallInteger`), `risk_level` (`string`), `timestamps()`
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

#### 9. `risk_monitorings` (`* MetodePemantauan&PenanggungJawab&WaktuPelaksanaan`)
- `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `monitoring_method` (`text`), `responsible_name` (`string`), `responsible_user_id` (nullable FK `users`), `execution_time_label` (`string`), `execution_start_date` (`date` nullable), `execution_end_date` (`date` nullable), `timestamps()`

#### 10. `risk_incidents`, `risk_incident_causes`, & `risk_incident_impacts` (`* WaktuKejadian1..N`)
- **`risk_incidents`**: `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `occurred_at` (`datetime` nullable), `occurred_time_label` (`string` nullable), `supporting_data_link` (`text` nullable), `attachment_path` (`string` nullable), `follow_up_description` (`text` nullable), `created_by`, `updated_by` (FK `users`), `timestamps()`
- **`risk_incident_causes`**: `id`, `risk_incident_id` (FK `risk_incidents` `onDelete('cascade')`), `risk_cause_id` (nullable FK `risk_causes` `nullOnDelete()`), `description` (`text`), `order`, `timestamps()`
- **`risk_incident_impacts`**: `id`, `risk_incident_id` (FK `risk_incidents` `onDelete('cascade')`), `risk_impact_id` (nullable FK `risk_impacts` `nullOnDelete()`), `description` (`text`), `order`, `timestamps()`

---

## 3. Hak Akses & Integrasi dengan Sistem Saat Ini (`rbakardinah`)

1. **Integrasi Peran (`users.role`)**:
   - **Operator (`sub_unit_id`)**: Membuat, mengisi, dan memperbarui Kertas Kerja Manajemen Risiko serta mencatat Kejadian Aktual untuk **Sub-Unit miliknya** (`sub_unit_id`).
   - **Supervisor (`unit_id`)**: Memantau seluruh Kertas Kerja dan Kejadian Risiko dari seluruh Sub-Unit di bawah **Unit kerjanya** (`unit_id`).
   - **Administrator**: Melihat dan mengelola seluruh kertas kerja lintas Unit/Sub-Unit serta rekap tingkat RS.
   - **Delegasi Menu (`User::DELEGATABLE_MENUS`)**: Opsi delegasi (mis. untuk Tim Mutu / Komite Manajemen Risiko) apabila akun non-Admin diberi kewenangan memantau Kertas Kerja lintas Sub-Unit.
2. **Audit Trail**:
   - Memanfaatkan trait [LogsActivity.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Traits/LogsActivity.php) dan `TracksUserAudit` pada entitas utama sehingga setiap perubahan pekerjaan, tahap, risiko, skoring, RTP, dan kejadian tercatat otomatis di `activity_logs`.
3. **Navigasi**:
   - Menu baru **`🛡️ Manajemen Risiko`** pada navbar utama (`resources/views/layouts/navigation.blade.php` — desktop & mobile) untuk **Operator**, **Supervisor**, dan **Administrator**.
4. **Cetak & Ekspor**:
   - Memanfaatkan pustaka `mpdf/mpdf` yang sudah terpasang di `composer.json` untuk mencetak **Kertas Kerja Manajemen Risiko PDF (Landscape)** per Sub Unit / per Pekerjaan beserta tabel *Risk Register* dan *Log Kejadian*, serta ekspor CSV/Excel-compatible.
5. **Kesiapan Integrasi Notifikasi Eksternal (Tahap Lanjutan)**:
   - Terintegrasi dengan `NotificationEventRegistry` bila di tahap berikutnya dibutuhkan notifikasi WhatsApp otomatis (mis. saat kejadian aktual dicatat).

---

## 4. Rancangan Antarmuka (UI/UX) Bertingkat (Anti-Bloat)

Mengingat hierarki lengkapnya adalah **Sub Unit → Pekerjaan (`1..N`) → Tahap (`1..N`) → Risiko (`1..N`) → Detail Aspek (`1..N`) → Sub-Detail Komunikasi / Kejadian (`1..N`)**, antarmuka dirancang dengan pola **Progressive Disclosure (Master-Detail)**:

1. **Dashboard / Register Kertas Kerja (`risk-management.index`)**:
   - Filter Tahun/Periode, Unit, Sub-Unit, dan Level Risiko (`Rendah`, `Sedang`, `Tinggi`, `Ekstrem`).
   - Kartu ringkasan + Matriks Risiko interaktif (klik sel matriks langsung memfilter daftar risiko).
   - Tabel daftar Kertas Kerja Sub Unit lengkap dengan progres jumlah Pekerjaan, Tahap, Risiko, RTP, dan Kejadian Aktual.
2. **Workspace Pekerjaan & Tahap (`risk-management.worksheets.show`)**:
   - Panel/Accordion per **Pekerjaan** (`## Pekerjaan1..N`) dengan tombol `+ Tambah Pekerjaan` dan opsi salin struktur dari tahun sebelumnya.
   - Di dalam tiap **Pekerjaan**, tampil daftar **Tahap** (`Tahap 1..N`) sebagai sub-blok terpisah dengan tombol `+ Tambah Tahap`.
   - Di dalam tiap **Tahap**, tampil daftar **Risiko** (`Risiko 1..N` pada Tahap tersebut) dengan tombol `+ Tambah Risiko pada Tahap Ini`. Setiap baris Risiko menampilkan:
     - Pernyataan Risiko
     - Badge status pengendalian (**`Controllable`** / **`Uncontrollable`**)
     - Skor Tertinggi & Level Risiko (`SKORING` tertinggi dari seluruh dampaknya)
     - Indikator kelengkapan (`Sebab`, `Dampak`, `Pengendalian`, `Celah`, `RTP`, `Pemantauan`, `Kejadian`)
     - Tombol **"Kelola Detail Risiko →"**
3. **Ruang Detail 1 Risiko (`risk-management.risks.show`)** — menampilkan *breadcrumb* **`Sub Unit / Tahun › Pekerjaan › Tahap › Risiko`** dan terbagi ke dalam **5 Tab Fokus**:
   - **Tab 1 — Sebab & Dampak (Skoring)**: Repeater `Sebab & Sumber` + Repeater `Dampak`, input `Skala Dampak` & `Skala Kemungkinan` (kalkulasi real-time `SKORING` & badge warna level via Alpine.js), serta input multi-baris `Pihak Terdampak` per Dampak.
   - **Tab 2 — Pengendalian & Celah**: Repeater `Pengendalian Yang Sudah Ada` + Repeater `Celah Pengendalian`.
   - **Tab 3 — RTP & Sarana Komunikasi**: Daftar `Rencana Tindak Pengendalian & Waktu Pelaksanaan`. Pada setiap RTP terdapat pengelola daftar `Media/Bentuk Sarana Komunikasi & Waktu Pelaksanaan (tanggal / periode waktu)` beserta multi-input `Penyedia Informasi` dan `Penerima Informasi`.
   - **Tab 4 — Pemantauan**: Pengisian `Metode Pemantauan`, `Penanggung Jawab`, dan `Waktu Pelaksanaan`.
   - **Tab 5 — Kejadian Aktual (`Waktu Kejadian`)**: Tabel/Timeline kejadian `1..N` yang mencatat `Waktu Kejadian`, `Sebab1..N` dan `Dampak1..N` (disertai opsi ambil cepat dari daftar Sebab/Dampak yang sudah teridentifikasi), `Link Data Dukung`, dan `Uraian Tindak Lanjut`.

---

## 5. Rencana Tahapan Pengerjaan & Pengujian

Setelah detail konfirmasi akhir disepakati, implementasi dibagi ke dalam 4 fase terstruktur:
1. **Fase 1 — Database & Model Inti**: Migrasi tabel bertingkat (`risk_worksheets -> risk_jobs -> risk_stages -> risk_items -> detail & incidents`), model Eloquent beserta relasi & audit trait, `RiskScoringHelper`, dan `Unit Test`.
2. **Fase 2 — Controller, Policy & Validasi Sub-Unit/Unit**: CRUD terproteksi per role untuk seluruh tingkat (`Worksheet`, `Job`, `Stage`, `RiskItem`, detail analisis/RTP/komunikasi/pemantauan, serta `Incident`).
3. **Fase 3 — UI Blade + Alpine.js + Cetak PDF (`mPDF`)**: Halaman Index + Matriks Risiko, Workspace `Pekerjaan → Tahap → Banyak Risiko`, Workspace Detail Risiko 5 Tab, dan cetak PDF Landscape.
4. **Fase 4 — Feature Tests & Verifikasi Penuh**: Pengujian otomatis (`PHPUnit`) untuk isolasi Sub-Unit/Unit, relasi `1 Pekerjaan : N Tahap : N Risiko`, kalkulasi skoring, CRUD multi-level, ekspor cetak, dan `npm run build`.

---

## 6. Keputusan Terkonfirmasi & Pertanyaan Sisa

### Sudah Terkonfirmasi
- ✅ **Hierarki Kerja Risiko**: 1 Sub Unit punya banyak Pekerjaan → **1 Pekerjaan punya banyak Tahap** → **1 Tahap punya banyak Risiko + masing-masing indikator `Controllable / Uncontrollable`**.

### Poin Detail yang Memerlukan Konfirmasi (atau Gunakan Default Rekomendasi)
1. **Matriks Skoring Risiko (`SkalaDampak × SkalaKemungkinan`)**: Apakah menggunakan skala `1–5` (`SKORING = SkalaDampak × SkalaKemungkinan`, rentang `1–25` dengan batas `1–4 Rendah`, `5–9 Sedang`, `10–16 Tinggi`, `17–25 Ekstrem`), atau skala/pembagian khusus SOP RSUD?
2. **Isian `Sumber` pada `Sebab&Sumber`**: Cukup teks bebas atau disediakan daftar pilihan standar (*Internal - SDM, Internal - SOP, Internal - Sarana/Alat, Internal - Anggaran, Eksternal*) plus opsi kustom?
3. **Periode, Hak Edit Sub Unit & Persetujuan Supervisor**:
   - Disusun per **Sub Unit per Tahun Anggaran**?
   - Di dalam satu Sub Unit, apakah seluruh **Operator** pada Sub Unit tersebut boleh mengedit, atau hanya Operator berizin khusus (`can_propose`)? Serta apakah perlu tombol pengajuan/persetujuan **Supervisor** (*Draft → Diajukan → Disetujui*) dan delegasi menu Tim Mutu/Komite Risiko?
4. **Bukti pada `WaktuKejadian` (`LinkDataDukung`)**: Cukup input tautan URL (mis. Google Drive), atau perlu juga opsi unggah berkas langsung (PDF/foto)?
5. **Kardinalitas `MetodePemantauan&PenanggungJawab&WaktuPelaksanaan`**: Dibatasi tepat 1 entri per risiko (mengingat di outline tanpa akhiran `1,2,3`), atau tetap mendukung `1..N` agar siap jika ada pemantauan berkala/berlapis?
