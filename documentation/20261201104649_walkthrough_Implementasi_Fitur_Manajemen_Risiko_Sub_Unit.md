# Walkthrough: Implementasi Fitur Manajemen Risiko (Kertas Kerja Sub Unit)

Fitur **Manajemen Risiko Sub Unit** telah selesai dibangun dan terverifikasi sesuai rancangan final pada [20261201093533_implementation_plan_Rancangan_Fitur_Manajemen_Risiko_Sub_Unit.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/documentation/20261201093533_implementation_plan_Rancangan_Fitur_Manajemen_Risiko_Sub_Unit.md).

---

## 1. Struktur Basis Data & Migrasi

| Berkas Migrasi | Deskripsi |
|---|---|
| [2026_12_01_103000_add_can_manage_risk_to_users_table.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/migrations/2026_12_01_103000_add_can_manage_risk_to_users_table.php) | Menambahkan kolom boolean `can_manage_risk` (`default(false)`) pada tabel `users` untuk membatasi hak input Manajemen Risiko hanya kepada Operator berizin khusus. |
| [2026_12_01_103100_create_risk_management_tables.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/migrations/2026_12_01_103100_create_risk_management_tables.php) | Membuat 17 tabel ternormalisasi: `risk_worksheets` (`(sub_unit_id, year)` unik), `risk_jobs`, `risk_stages`, `risk_items`, `risk_causes`, `risk_impacts`, `risk_impact_parties`, `risk_existing_controls`, `risk_control_gaps`, `risk_treatment_plans`, `risk_treatment_communications`, `risk_communication_participants`, `risk_monitorings`, `risk_incidents`, `risk_incident_causes`, `risk_incident_impacts`, dan `risk_incident_evidences`. |

---

## 2. Logika Skoring Tabel 9, Model & Layanan Inti

- **Matriks Analisis Risiko 5 × 5 (`Tabel 9`)**:
  - [RiskMatrix.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Support/RiskMatrix.php): Mengimplementasikan lookup non-linear `1–25` `(Tingkat Kemungkinan × Tingkat Dampak)`, 5 tingkat risiko & warna (`1–5` Sangat Rendah, `6–10` Rendah, `11–15` Sedang, `16–19` Tinggi, `20–25` Sangat Tinggi), daftar sumber penyebab (`Internal`, `Eksternal`), serta konfigurasi frontend untuk pratinjau skor *real-time*.
- **Model Eloquent & Sinkronisasi Otomatis**:
  - Hierarki utama: [RiskWorksheet.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskWorksheet.php) → [RiskJob.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskJob.php) → [RiskStage.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskStage.php) → [RiskItem.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskItem.php) (menggunakan `LogsActivity`, `TracksUserAudit`, dan `SoftDeletes`).
  - Entitas detail & relasi `1..N`: [RiskCause.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskCause.php), [RiskImpact.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskImpact.php) (otomatis menghitung `risk_score`, `risk_level`, dan memperbarui `highest_risk_score` pada `RiskItem`), [RiskImpactParty.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskImpactParty.php), [RiskExistingControl.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskExistingControl.php), [RiskControlGap.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskControlGap.php), [RiskTreatmentPlan.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskTreatmentPlan.php), [RiskTreatmentCommunication.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskTreatmentCommunication.php), [RiskCommunicationParticipant.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskCommunicationParticipant.php), [RiskMonitoring.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskMonitoring.php), [RiskIncident.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskIncident.php), [RiskIncidentCause.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskIncidentCause.php), [RiskIncidentImpact.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskIncidentImpact.php), dan [RiskIncidentEvidence.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/RiskIncidentEvidence.php) (dengan `$table = 'risk_incident_evidences'`).
  - [User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php): Menambahkan atribut/helper `can_manage_risk` dan `canManageRisk()`, serta opsi menu delegasi `risk_management_monitor` di `DELEGATABLE_MENUS`.
- **Services**:
  - [RiskAccessService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/RiskManagement/RiskAccessService.php): Pembatasan lingkup Sub-Unit untuk Operator, lingkup Unit untuk Supervisor (`Read-Only`), akses pantau lintas unit untuk pemilik izin delegasi `risk_management_monitor`, dan akses penuh untuk Administrator.
  - [RiskEvidenceService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/RiskManagement/RiskEvidenceService.php): Menyinkronkan bukti tautan URL (`evidence_type = 'link'`) sekaligus menyiapkan method `attachUploadedFiles()` untuk multi-unggah berkas di masa depan tanpa menghapus tautan yang sudah tersimpan.
  - [RiskWorksheetService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/RiskManagement/RiskWorksheetService.php): Agregasi jumlah risiko per sel Matriks 5×5 serta fitur kloning struktur antar tahun (`cloneFromWorksheet()`) tanpa menyalin log kejadian aktual.

---

## 3. Controller, Routing & Antarmuka Pengguna

- **Controller & Routing ([routes/web.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/web.php))**:
  - [RiskWorksheetController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/RiskManagement/RiskWorksheetController.php): Dashboard + Matriks 5×5 interaktif, buat/edit/hapus Kertas Kerja tahunan, kloning dari tahun sebelumnya, export PDF Landscape via `mpdf/mpdf`, pratinjau cetak HTML, dan export CSV (UTF-8 BOM `;`).
  - [RiskStructureController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/RiskManagement/RiskStructureController.php): CRUD `Pekerjaan` (`1..N`), `Tahap` (`1..N` termasuk input batch risiko awal), dan `Risiko & Controllable?` (`1..N` per Tahap).
  - [RiskDetailController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/RiskManagement/RiskDetailController.php): Sinkronisasi transaksional 5 Tab Analisis (Sebab & Dampak + Skoring + Pihak Terdampak, Pengendalian & Celah, RTP & Sarana Komunikasi + Penyedia/Penerima Informasi, Pemantauan `1..N`, serta Catatan Kejadian Aktual + Link Data Dukung).
  - [UserController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/UserController.php): Mendukung pengaturan `can_manage_risk` pada form Admin Tambah/Edit User.
- **Tampilan Blade**:
  - [index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/index.blade.php): Filter, metrik, Matriks Analisis Risiko 5×5 klik-interaktif, daftar Kertas Kerja Sub Unit, dan Register Risiko.
  - [worksheets/show.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/show.blade.php): Tampilan hierarki bertingkat `Pekerjaan → Tahap → Banyak Risiko` dengan modal CRUD & salin tahun sebelumnya.
  - [risks/show.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/risks/show.blade.php): Workspace 5 Tab Fokus dengan kalkulasi skor Tabel 9 secara *real-time* di browser (Alpine.js) dan tombol *"Salin dari Sebab/Dampak Teridentifikasi"* pada modal Kejadian Aktual.
  - [worksheets/print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php): Template cetak Landscape untuk HTML Print Preview dan mPDF.
  - Integrasi navigasi **`🛡️ Manajemen Risiko`** pada [navigation.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/navigation.blade.php) serta checkbox & badge izin di [admin/users/create.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/create.blade.php), [admin/users/edit.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/edit.blade.php), dan [admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php).

---

## 4. Verifikasi Pengujian & Build

1. **Build Frontend Vite (`npm run build`)**:
   - Berhasil (`✓ built in 6.25s`), menghasilkan [manifest.json](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/public/build/manifest.json) dan `public/build/assets/app-DXMbtJKj.css`.
2. **Pengujian Modul Manajemen Risiko & Regresi Penuh**:
   - [RiskMatrixTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Unit/Support/RiskMatrixTest.php): Validasi seluruh 25 sel `Tabel 9`, urutan grid 5×5, dan penolakan input skala di luar `1–5`.
   - [RiskAccessControlTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/RiskManagement/RiskAccessControlTest.php): Verifikasi izin `can_manage_risk` (independen dari `can_propose`), isolasi antar Sub-Unit (`403`), akses `Read-Only` Supervisor Unit terkait & Operator non-izin, akses delegasi `risk_management_monitor`, serta manajemen izin oleh Admin.
   - [RiskWorksheetHierarchyAndLifecycleTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/RiskManagement/RiskWorksheetHierarchyAndLifecycleTest.php): End-to-end CRUD `Sub Unit/Tahun → Banyak Pekerjaan → Banyak Tahap → Banyak Risiko (+ Controllable?)`, validasi Sebab (`Internal`/`Eksternal`), skoring Dampak & Pihak Terdampak, Pengendalian & Celah, RTP + Sarana Komunikasi (`Penyedia`/`Penerima`), Pemantauan `1..N`, Kejadian Aktual (`Link` + uji kesiapan `attachUploadedFiles` multi-file via `Storage::fake`), filter Matriks 5×5, export PDF (`mPDF`), HTML print, CSV, dan kloning ke tahun berikutnya.
   - **Hasil Akhir Eksekusi Penuh**: `php -d memory_limit=512M vendor/bin/phpunit` → **OK (340 tests, 1991 assertions)** dalam `01:20.092`.

---

## 5. Langkah Setelah Deploy / Jalankan Lokal

1. Jalankan migrasi basis data terbaru:
   ```bash
   php artisan migrate
   ```
2. Masuk sebagai **Administrator** → **Users** → **Edit** akun Operator yang ditunjuk di masing-masing Sub-Unit, lalu centang **`🛡️ Hak Input Kertas Kerja Manajemen Risiko Sub-Unit`** (`can_manage_risk`) agar Operator tersebut dapat menyusun Kertas Kerja di menu **`🛡️ Manajemen Risiko`**.
