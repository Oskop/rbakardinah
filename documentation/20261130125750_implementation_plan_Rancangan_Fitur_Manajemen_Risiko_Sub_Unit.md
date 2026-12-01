# Rencana Implementasi: Fitur Manajemen Risiko (Kertas Kerja Sub Unit)

Dokumen ini menganalisis dan memetakan rancangan kasar dari [Kertas Kerja Manajemen Risiko.outline.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/raw/Kertas%20Kerja%20Manajemen%20Risiko.outline.md) ke dalam arsitektur aplikasi **RBA & RKBMD RSUD (`rbakardinah`)** berbasis Laravel 12, Tailwind CSS, dan Alpine.js.

---

## 1. Analisis Pemetaan Entitas dari Outline MindMup

Berdasarkan aturan notasi dari Anda bahwa tanda **`&` memisahkan entitas/atribut data** dan **akhiran `1, 2, 3` menandakan kardinalitas majemuk (`1..N` / bisa lebih dari satu)**, struktur hierarki pada outline dapat dipetakan secara utuh sebagai berikut:

| Level | Notasi di Outline | Interpretasi Relasi & Entitas | Kardinalitas |
|---|---|---|---|
| 0 | `# Sub Unit` | Konteks pemilik kertas kerja (`sub_units` + `units` + Tahun/Periode) melalui header Kertas Kerja Risiko (`risk_worksheets`) | `1` per Sub Unit per Tahun |
| 1 | `## Pekerjaan1, Pekerjaan2, Pekerjaan3` | Daftar pekerjaan / proses bisnis / layanan utama pada Sub Unit | `1..N` per Kertas Kerja Sub Unit |
| 2 | `* Tahap1&risiko&Controllable?` | Tahapan proses kerja beserta pernyataan risiko dan indikator apakah risiko dapat dikendalikan (`Controllable?`) | `1..N` per Pekerjaan *(lihat Catatan Klarifikasi #2)* |
| 3a | `* Sebab1&Sumber` .. `3` | Akar penyebab risiko beserta kategorisasi sumber penyebab (`Sumber`) | `1..N` per Risiko |
| 3b | `* Dampak1&SkalaDampak&SkalaKemungkinan&SKORING` .. `3` | Uraian dampak beserta nilai `SkalaDampak`, `SkalaKemungkinan`, dan kalkulasi `SKORING` | `1..N` per Risiko |
| 4b | `  * Pihak terdampak1` .. `3` | Daftar pihak yang terkena dampak dari masing-masing Dampak | `1..N` per Dampak |
| 3c | `* PengendalianYangSudahAda1` .. `3` | Pengendalian internal yang saat ini sudah berjalan | `1..N` per Risiko |
| 3d | `* CelahPengendalian1` .. `2` | Kelemahan/celah dari pengendalian yang ada | `1..N` per Risiko |
| 3e | `* RencanaTindakPengendalian1&WaktuPelaksanaan` .. `2` | Rencana mitigasi/pengendalian tambahan beserta target waktu pelaksanaan | `1..N` per Risiko |
| 4e | `  * Media/BentukSaranaKomunikasi1&WaktuPelaksanaan(tanggal/periodewaktu)` .. `2` | Sarana komunikasi atas RTP beserta waktu pelaksanaan (tanggal atau rentang/periode) | `1..N` per RTP |
| 5e | `    * PenyediaInformasi1..2` & `PenerimaInformasi1..2` | Daftar penyedia informasi dan penerima informasi pada sarana komunikasi tersebut | `1..N` Penyedia & `1..N` Penerima per Media |
| 3f | `* MetodePemantauan&PenanggungJawab&WaktuPelaksanaan` | Mekanisme pemantauan, penanggung jawab (PJ), dan waktu pemantauan | `1..N` per Risiko *(fleksibel 1 atau lebih)* |
| 3g | `* WaktuKejadian1` .. `3` | Realisasi / log insiden aktual saat risiko benar-benar terjadi di lapangan | `0..N` per Risiko |
| 4g | `  * Sebab1..2`, `Dampak1..2`, `LinkDataDukung`, `UraianTindakLanjut` | Detail sebab aktual, dampak aktual, tautan bukti dukung, dan tindak lanjut atas kejadian spesifik | `1..N` Sebab & Dampak aktual; `LinkDataDukung` & `UraianTindakLanjut` per Kejadian |

> [!TIP]
> **Observasi Penting terhadap Rancangan Anda:**
> 1. **Skoring berada pada level Dampak**, bukan tunggal pada level Risiko. Hal ini sangat presisi untuk praktik manajemen risiko karena satu kejadian risiko sering memicu beberapa dampak (misalnya dampak pelayanan klinis dan dampak finansial) dengan kemungkinan serta tingkat keparahan yang berbeda. Di tingkat Risiko dan Pekerjaan, sistem dapat otomatis menghitung **Skor Maksimum (`MAX(risk_score)`)** agar mudah diurutkan pada Risk Register.
> 2. **Pemisahan Sisi Perencanaan vs Realisasi Kejadian (`WaktuKejadian`)** sudah sangat matang: node 3a–3f membentuk *Risk Register & Rencana Pengendalian (RTP)*, sedangkan node 3g–4g membentuk *Risk Incident / Loss Event Log* yang mencatat realisasi aktual di Sub Unit.

---

## 2. Desain Skema Basis Data Relasional (ERD)

Seluruh entitas disarankan disimpan ke dalam tabel ternormalisasi dengan konvensi `LogsActivity`, `TracksUserAudit` (`created_by`, `updated_by`), serta `SoftDeletes` pada entitas utama agar selaras dengan modul RBA/RKBMD yang sudah ada di aplikasi.

```mermaid
erDiagram
    sub_units ||--o{ risk_worksheets : "memiliki"
    units ||--o{ risk_worksheets : "menaungi"
    risk_worksheets ||--o{ risk_jobs : "berisi Pekerjaan"
    risk_jobs ||--o{ risk_stages : "memiliki Tahap"
    risk_stages ||--o{ risk_items : "mengidentifikasi Risiko"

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
- `id`, `unit_id` (FK `units`, cascade/null safe), `sub_unit_id` (FK `sub_units`, nullable bila unit tanpa sub-unit), `year` (`unsignedSmallInteger`), `rba_period_id` (nullable FK `rba_periods`)
- `title` (`string`), `status` (`enum/string`: `draft`, `submitted`, `reviewed`, `approved` — opsi ringan default `draft`/`active`)
- `notes` (`text` nullable), `reviewed_by` (nullable FK `users`), `reviewed_at` (`timestamp` nullable)
- `created_by`, `updated_by` (FK `users`), `timestamps()`, `softDeletes()`
- Unique index: `(sub_unit_id, year)` *(jika berbasis 1 kertas kerja aktif per Sub Unit per tahun)*

#### 2. `risk_jobs` (`## Pekerjaan1..N`)
- `id`, `risk_worksheet_id` (FK `risk_worksheets` `onDelete('cascade')`)
- `order` (`unsignedInteger` default 1), `code` (`string` nullable), `name` (`string`), `description` (`text` nullable)
- `created_by`, `updated_by`, `timestamps()`, `softDeletes()`

#### 3. `risk_stages` & `risk_items` (`* Tahap1&risiko&Controllable?`)
- **`risk_stages`**: `id`, `risk_job_id` (FK `risk_jobs` `onDelete('cascade')`), `order` (`unsignedInteger`), `name` (`string`), `description` (`text` nullable), `created_by`, `updated_by`, `timestamps()`, `softDeletes()`
- **`risk_items`**: `id`, `risk_stage_id` (FK `risk_stages` `onDelete('cascade')`), `order` (`unsignedInteger`), `risk_statement` (`text`), `is_controllable` (`boolean` default `true`), `highest_risk_score` (`unsignedSmallInteger` cache kalkulasi skor tertinggi dampak), `highest_risk_level` (`string` nullable: `Rendah`/`Sedang`/`Tinggi`/`Ekstrem`), `created_by`, `updated_by`, `timestamps()`, `softDeletes()`
  - *Catatan UX*: Meskipun dipisah secara relasional (`risk_stages` 1:N `risk_items`) agar aman jika satu Tahap punya > 1 Risiko, form input cepat memungkinkan user mengisi `Tahap + Risiko + Controllable?` sekaligus dalam satu langkah!

#### 4. `risk_causes` (`* Sebab1&Sumber` .. `N`)
- `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`
- `cause_description` (`text`), `source` (`string` — mis. `Internal - SDM`, `Internal - SOP/Metode`, `Internal - Sarana/Alat`, `Internal - Anggaran`, `Eksternal`, atau input pilihan terstandar)
- `timestamps()`

#### 5. `risk_impacts` & `risk_impact_parties` (`* Dampak1&SkalaDampak&SkalaKemungkinan&SKORING` + `Pihak terdampak1..N`)
- **`risk_impacts`**:
  - `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`
  - `impact_description` (`text`)
  - `impact_scale` (`unsignedTinyInteger` 1–5)
  - `likelihood_scale` (`unsignedTinyInteger` 1–5)
  - `risk_score` (`unsignedSmallInteger` — otomatis dihitung server-side `impact_scale * likelihood_scale` atau formula matriks sesuai konfirmasi)
  - `risk_level` (`string` — Rendah / Sedang / Tinggi / Ekstrem)
  - `timestamps()`
- **`risk_impact_parties`**:
  - `id`, `risk_impact_id` (FK `risk_impacts` `onDelete('cascade')`), `order`
  - `party_name` (`string` — contoh: Pasien, Dokter/Perawat, Petugas Sub-Unit, Manajemen RS, Rekanan, Publik)
  - `timestamps()`

#### 6. `risk_existing_controls` & `risk_control_gaps`
- **`risk_existing_controls`** (`* PengendalianYangSudahAda1..N`):
  - `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `description` (`text`), `timestamps()`
- **`risk_control_gaps`** (`* CelahPengendalian1..N`):
  - `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`, `description` (`text`), `timestamps()`

#### 7. `risk_treatment_plans`, `risk_treatment_communications`, & `risk_communication_participants`
- **`risk_treatment_plans`** (`* RencanaTindakPengendalian1&WaktuPelaksanaan` .. `N`):
  - `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`
  - `action_plan` (`text`)
  - `execution_time_label` (`string` — teks periode/jadwal mis. `"Triwulan II 2026"` atau `"15/06/2026"`)
  - `execution_start_date` (`date` nullable), `execution_end_date` (`date` nullable)
  - `progress_status` (`string` default `'planned'` — `planned`, `in_progress`, `completed`)
  - `timestamps()`
- **`risk_treatment_communications`** (`* Media/BentukSaranaKomunikasi1&WaktuPelaksanaan(tanggal/periodewaktu)` .. `N`):
  - `id`, `risk_treatment_plan_id` (FK `risk_treatment_plans` `onDelete('cascade')`), `order`
  - `communication_media` (`string`)
  - `execution_type` (`string` default `'period'` — `date`, `date_range`, `period`)
  - `execution_time_label` (`string`)
  - `execution_date` (`date` nullable), `execution_end_date` (`date` nullable)
  - `timestamps()`
- **`risk_communication_participants`** (`PenyediaInformasi1..N` & `PenerimaInformasi1..N`):
  - `id`, `risk_treatment_communication_id` (FK `risk_treatment_communications` `onDelete('cascade')`), `order`
  - `role_type` (`string`: `'provider'` = Penyedia Informasi, `'receiver'` = Penerima Informasi)
  - `participant_name` (`string` — nama jabatan/pihak/unit/individu)
  - `user_id` (nullable FK `users` — opsional jika memilih pegawai yang punya akun di aplikasi)
  - `sub_unit_id` (nullable FK `sub_units` — opsional jika merujuk sub-unit internal)
  - `timestamps()`

#### 8. `risk_monitorings` (`* MetodePemantauan&PenanggungJawab&WaktuPelaksanaan`)
- `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`
- `monitoring_method` (`text`)
- `responsible_name` (`string`), `responsible_user_id` (nullable FK `users`)
- `execution_time_label` (`string`), `execution_start_date` (`date` nullable), `execution_end_date` (`date` nullable)
- `timestamps()`

#### 9. `risk_incidents`, `risk_incident_causes`, & `risk_incident_impacts` (`* WaktuKejadian1..N`)
- **`risk_incidents`**:
  - `id`, `risk_item_id` (FK `risk_items` `onDelete('cascade')`), `order`
  - `occurred_at` (`datetime` nullable), `occurred_time_label` (`string` nullable — antisipasi input tanggal/jam atau keterangan periode kejadian)
  - `supporting_data_link` (`text` nullable — `LinkDataDukung`), `attachment_path` (`string` nullable — opsional bila butuh unggah berkas selain URL)
  - `follow_up_description` (`text` nullable — `UraianTindakLanjut`)
  - `created_by`, `updated_by` (FK `users`), `timestamps()`
- **`risk_incident_causes`** (`Sebab1..N` di dalam `WaktuKejadian`):
  - `id`, `risk_incident_id` (FK `risk_incidents` `onDelete('cascade')`), `risk_cause_id` (nullable FK `risk_causes` `nullOnDelete()`), `description` (`text`), `order`, `timestamps()`
- **`risk_incident_impacts`** (`Dampak1..N` di dalam `WaktuKejadian`):
  - `id`, `risk_incident_id` (FK `risk_incidents` `onDelete('cascade')`), `risk_impact_id` (nullable FK `risk_impacts` `nullOnDelete()`), `description` (`text`), `order`, `timestamps()`

---

## 3. Hak Akses & Integrasi dengan Sistem Saat Ini (`rbakardinah`)

1. **Integrasi Peran (`users.role`)**:
   - **Operator (`sub_unit_id`)**: Dapat membuat, mengisi, dan memperbarui Kertas Kerja Manajemen Risiko serta mencatat Kejadian Aktual khusus untuk **Sub-Unit miliknya** (`sub_unit_id`).
   - **Supervisor (`unit_id`)**: Dapat memantau (read-only / review + catatan reviu) seluruh Kertas Kerja dan Kejadian Risiko dari seluruh Sub-Unit di bawah **Unit kerjanya** (`unit_id`).
   - **Administrator**: Dapat melihat dan mengelola kertas kerja lintas seluruh Unit/Sub-Unit, mengatur master skala/matriks penilaian risiko, serta melihat rekap RS.
   - **Delegasi Menu (`User::DELEGATABLE_MENUS`)**: Bisa ditambahkan kunci delegasi baru misalnya `risk_management_coordinator` apabila ada Tim Mutu / Komite Manajemen Risiko (akun non-Admin) yang diberi wewenang memantau Kertas Kerja Manajemen Risiko seluruh Sub-Unit RS.
2. **Audit Trail**:
   - Memanfaatkan trait [LogsActivity.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Traits/LogsActivity.php) dan `TracksUserAudit` pada entitas utama sehingga setiap perubahan pekerjaan, risiko, skoring, RTP, dan kejadian tercatat otomatis di `activity_logs`.
3. **Navigasi**:
   - Menu baru **`🛡️ Manajemen Risiko`** pada navbar utama (`resources/views/layouts/navigation.blade.php` — desktop & mobile) untuk **Operator**, **Supervisor**, dan **Administrator**.
4. **Cetak & Ekspor**:
   - Memanfaatkan pustaka `mpdf/mpdf` yang sudah terpasang di `composer.json` untuk menghasilkan **Kertas Kerja Manajemen Risiko PDF (Landscape)** per Sub Unit / per Pekerjaan beserta tabel *Risk Register* dan *Log Kejadian*, serta tombol **Export CSV/Excel-compatible**.
5. **Kesiapan Integrasi Notifikasi Eksternal (Tahap Lanjutan)**:
   - Karena infrastruktur `NotificationEventRegistry` sudah modular, event seperti `risk.incident_reported` atau `risk.reviewed` dapat ditambahkan dengan mudah pada fase berikutnya jika dibutuhkan pengingat WhatsApp otomatis.

---

## 4. Rancangan Antarmuka (UI/UX) Bertingkat (Anti-Bloat)

Mengingat kedalaman struktur mencapai 5 tingkat (*Sub Unit → Pekerjaan → Tahap & Risiko → Aspek RTP → Sarana Komunikasi → Penyedia/Penerima*), pendekatan formulir satu halaman raksasa akan menyulitkan pengguna dan berisiko melebihi batas input browser. Karena itu UI dirancang dengan pola **Progressive Disclosure (Master-Detail)**:

1. **Dashboard / Register Kertas Kerja (`risk-management.index`)**:
   - Filter Tahun/Periode, Unit, Sub-Unit, dan Level Risiko (`Rendah`, `Sedang`, `Tinggi`, `Ekstrem`).
   - Kartu statistik ringkas + Matriks Risiko 5×5 interaktif (klik sel matriks langsung memfilter daftar risiko pada skor tersebut).
   - Tabel daftar Kertas Kerja Sub Unit lengkap dengan progres jumlah Pekerjaan, Risiko, RTP, dan Kejadian Aktual.
2. **Workspace Kertas Kerja Sub Unit (`risk-management.worksheets.show`)**:
   - Panel/Accordion per **Pekerjaan** (`## Pekerjaan1..N`) dengan tombol `+ Tambah Pekerjaan` dan pengurutan/duplikasi dari tahun lalu.
   - Di dalam tiap Pekerjaan tampil tabel **Tahap & Risiko** (`Tahap`, `Pernyataan Risiko`, badge `Controllable / Uncontrollable`, indikator kelengkapan Sebab/Dampak/RTP/Pemantauan, `Skor Tertinggi`, dan badge jumlah `Kejadian`).
3. **Ruang Detail 1 Tahap & Risiko (`risk-management.risks.show`)** — terbagi menjadi **5 Tab Fokus**:
   - **Tab 1 — Sebab & Dampak (Skoring)**: Repeater `Sebab & Sumber` + Repeater `Dampak`, input `Skala Dampak` & `Skala Kemungkinan` (kalkulasi real-time `SKORING` & badge warna level via Alpine.js), serta input tag/multi-baris `Pihak Terdampak` per Dampak.
   - **Tab 2 — Pengendalian & Celah**: Repeater `Pengendalian Yang Sudah Ada` + Repeater `Celah Pengendalian`.
   - **Tab 3 — RTP & Sarana Komunikasi**: Daftar `Rencana Tindak Pengendalian & Waktu Pelaksanaan`. Di setiap RTP tersedia sub-bagian / modal untuk mengelola daftar `Media/Bentuk Sarana Komunikasi & Waktu Pelaksanaan (tanggal / periode waktu)`, beserta multi-input `Penyedia Informasi` dan `Penerima Informasi` (mendukung pilih user/sub-unit aplikasi maupun ketik bebas).
   - **Tab 4 — Pemantauan**: Form `Metode Pemantauan`, `Penanggung Jawab`, dan `Waktu Pelaksanaan`.
   - **Tab 5 — Kejadian Aktual (`Waktu Kejadian`)**: Tabel/Timeline kejadian `1..N`. Saat mencatat kejadian baru, operator dapat mengisi `Waktu Kejadian`, memilih/menambahkan `Sebab1..N` dan `Dampak1..N` (dengan tombol *"Salin dari Sebab/Dampak Teridentifikasi"* agar tidak mengetik ulang), `Link Data Dukung` (validasi URL/opsional file), dan `Uraian Tindak Lanjut`.

---

## 5. Rencana Tahapan Pengerjaan & Pengujian

Apabila rancangan sudah sesuai, eksekusi akan dibagi menjadi:
1. **Fase 1 — Database & Model Inti**: Pembuatan seluruh migrasi tabel Manajemen Risiko, model Eloquent beserta relasi bertingkat, trait audit, helper kalkulasi skoring (`RiskScoringHelper`), dan `Unit Test` skoring/relasi.
2. **Fase 2 — Controller, Policy & Validasi Sub-Unit/Unit**: Pembuatan `RiskWorksheetController`, `RiskJobController`, `RiskItemController` (Sebab, Dampak, Pihak Terdampak, Pengendalian, Celah, RTP, Komunikasi, Pemantauan), dan `RiskIncidentController` lengkap dengan pembatasan akses per role.
3. **Fase 3 — UI Blade + Alpine.js + Cetak PDF (`mPDF`)**: Pembuatan tampilan index (dengan matriks risiko), workspace pekerjaan, workspace detail 5 tab, dan halaman cetak Kertas Kerja PDF Landscape.
4. **Fase 4 — Feature Tests & Verifikasi Penuh**: Pengujian otomatis (`PHPUnit`) mencakup isolasi akses antar Sub-Unit/Unit, operasi CRUD seluruh level `1..N`, kalkulasi skoring otomatis, ekspor cetak, dan pembaruan aset Vite (`npm run build`).

---

## 6. Pertanyaan Konfirmasi Desain untuk Anda

Sebelum saya mulai menulis migrasi dan kode, mohon konfirmasi beberapa poin berikut agar implementasi benar-benar presisi dengan SOP RSUD:

1. **Matriks Skoring Risiko (`SkalaDampak × SkalaKemungkinan`)**:
   - Apakah standar yang dipakai adalah **skala 1–5** (`SKORING = SkalaDampak × SkalaKemungkinan`, rentang `1–25`) dengan pembagian tingkat risiko tertentu (misalnya `1–4 Rendah`, `5–9 Sedang`, `10–16 Tinggi`, `17–25 Ekstrem`), atau ada tabel rentang skor / skala khusus (misal skala `1–4` atau pembobotan khusus SPIP/KARS RSUD)?
2. **Relasi `Tahap` dan `Risiko` (`Tahap1&risiko&Controllable?`)**:
   - Pada praktik inputnya nanti, apakah 1 **Tahap** selalu memiliki tepat 1 **Risiko**, ataukah dalam 1 Tahap pekerjaan bisa muncul lebih dari 1 Risiko? *(Jika dipisah `1 Tahap : N Risiko` di database dengan form quick-add sekaligus, struktur tetap aman untuk keduanya).*
3. **Skala/Sumber Sebab (`Sebab&Sumber`)**:
   - Kolom `Sumber` pada `Sebab` apakah diisi teks bebas, atau lebih baik disediakan daftar pilihan standar (misal: *Internal - SDM, Internal - SOP/Kebijakan, Internal - Sarana/Prasarana, Internal - Anggaran, Eksternal*) sekaligus opsi kustom?
4. **Lingkup Tahun / Periode & Hak Edit di Sub Unit**:
   - Apakah Kertas Kerja disusun **per Sub Unit per Tahun Anggaran** (misal 2026)?
   - Di dalam Sub Unit yang sama, apakah **semua staf Operator** pada Sub Unit tersebut boleh mengisi/mengedit kertas kerja, atau hanya Operator berizin khusus (mis. PIC/Admin Sub Unit) sementara staf lain read-only seperti pada RKBMD? Serta apakah perlu **alur persetujuan/reviu Supervisor** (`Draft → Diajukan → Disetujui Supervisor`) atau cukup input aktif dengan pantauan Supervisor/Admin?
5. **`WaktuKejadian` & `LinkDataDukung`**:
   - Apakah `LinkDataDukung` cukup berupa input **tautan URL** (misal link Google Drive / dokumen cloud) atau perlu juga opsi **unggah berkas langsung (PDF/Gambar)** ke server aplikasi (dan apakah 1 kejadian bisa punya lebih dari 1 link)?
6. **`MetodePemantauan&PenanggungJawab&WaktuPelaksanaan`**:
   - Di outline bagian ini tidak memakai akhiran `1,2,3`. Apakah memang cukup **1 entri Pemantauan per Risiko**, atau sebaiknya tetap mendukung **1 atau lebih (`1..N`)** bila ada pemantauan berlapis (misal pemantauan bulanan oleh Kepala Ruangan dan triwulanan oleh Mutu)?
