# Walkthrough: Pengelompokan Kolom Pekerjaan & Tahap serta Header Multi-Halaman pada Preview Cetak & PDF Manajemen Risiko

Perbaikan tata letak Preview Cetak (`?format=html`) dan ekspor PDF (`mPDF` v8.3) untuk Kertas Kerja Manajemen Risiko telah selesai diimplementasikan dan diverifikasi sesuai rencana final pada [20261212120852_implementation_plan_Grouping_Kolom_Pekerjaan_Dan_Tahap_Preview_Cetak_Manajemen_Risiko.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/documentation/20261212120852_implementation_plan_Grouping_Kolom_Pekerjaan_Dan_Tahap_Preview_Cetak_Manajemen_Risiko.md).

---

## 1. Ringkasan Perubahan

### A. Pengelompokan *Borderless Continuation* & Header Multi-Halaman ([print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php))
- **Tanpa `rowspan` (Pilihan B — *Borderless Continuation*)** ([print.blade.php#L73-L251](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php#L73-L251)):
  - Menambahkan helper `$groupCellClass(int $index, int $total)` serta perhitungan baris aktual `$jobTotalRows` (termasuk baris fallback tahap kosong) dan `$stageTotalRows`.
  - Nama **Pekerjaan** hanya dicetak **1 kali** pada baris pertama (`$jobRowIndex === 0`), sedangkan baris lanjutan di dalam Pekerjaan yang sama dicetak kosong (`&nbsp;`) dengan kelas pasangan `.cell-group-start`, `.cell-group-mid`, dan `.cell-group-end`.
  - Nama **Tahap** hanya dicetak **1 kali** pada baris pertama (`$stageRowIndex === 0`) ketika 1 Tahap memiliki lebih dari 1 Risiko, menggunakan pola *borderless continuation* yang sama.
  - Setiap awal Pekerjaan ditandai kelas `.row-job-start` (`border-top: 2px solid #475569`) agar batas antar-Pekerjaan tampak tegas.
  - Kasus khusus **Tahap kosong tanpa risiko** di dalam Pekerjaan multi-tahap tetap dihitung dalam `$jobTotalRows` sehingga kolom Pekerjaan tidak mengulang nama Pekerjaan, dan **Pekerjaan kosong tanpa tahap** tampil rapi 1 baris dengan fallback `colspan="8"`.
- **Aturan Border *Border-Collapse Safe* & Pengulangan Header Kolom** ([print.blade.php#L13-L34](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php#L13-L34)):
  - Menggunakan `border-bottom: 0 none !important` / `border-top: 0 none !important` berpasangan antara sel atas dan bawah agar garis horizontal internal benar-benar hilang pada `border-collapse: collapse` baik di browser maupun `mPDF` v8.3.
  - Menambahkan `table.register thead { display: table-header-group; }`, `table.register tfoot { display: table-footer-group; }`, dan `table.register tbody tr { page-break-inside: avoid; break-inside: avoid; }`.
  - **Temuan & Perbaikan Penting `mPDF` v8.3**: Saat inspeksi langsung hasil render PDF multi-halaman, ditemukan bahwa penempatan blok `@page` di dalam `@media print` memicu bug parser CSS `mPDF` yang memecah tabel menjadi 44 halaman tidak rapi. Perbaikan dilakukan dengan memisahkan `@page { size: A4 landscape; margin: 10mm; }` ke level atas dan membatasi blok `@page` + `@media print` (termasuk `print-color-adjust: exact`) hanya pada mode browser (`@if (!$isPdfRender)`), sementara konfigurasi halaman `A4-L` dan margin `10mm` pada PDF sudah ditangani langsung oleh instance `Mpdf` di [RiskWorksheetController::exportPdf()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/RiskManagement/RiskWorksheetController.php#L424-L435).
- **Cakupan Ekspor CSV**: [RiskWorksheetController::exportCsv()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/RiskManagement/RiskWorksheetController.php#L446-L582) tidak diubah sehingga tetap datar (*flat table*) untuk kebutuhan filter/olah data di Excel.

### B. Penambahan Pengujian Otomatis ([RiskWorksheetHierarchyAndLifecycleTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/RiskManagement/RiskWorksheetHierarchyAndLifecycleTest.php))
- Memperluas `test_full_outline_hierarchy_crud_scoring_and_exports()` untuk memverifikasi pada HTML Preview Cetak (`?format=html`):
  - Tidak ada atribut `rowspan` pada `<tbody>`.
  - CSS pengulangan header (`display: table-header-group;`), pencegah potong baris (`page-break-inside: avoid; break-inside: avoid;`), dan `print-color-adjust: exact;` hadir.
  - Nama `Pekerjaan 1` (4 baris: 3 risiko pada Tahap 1 + 1 baris fallback pada Tahap 2 kosong) muncul **tepat 1 kali** di `<tbody>`.
  - Nama `Tahap 1` (3 risiko) muncul **tepat 1 kali** di `<tbody>`.
  - Jumlah kemunculan kelas `.row-job-start` (2), `.cell-group-start` (2), `.cell-group-mid` (3), dan `.cell-group-end` (2) tepat sesuai struktur baris.
  - Ekspor CSV tetap mempertahankan nama `Pekerjaan 1` di 4 baris dan nama `Tahap 1` di 3 baris.
- Menambahkan `test_print_preview_edge_cases_and_multipage_pdf_rendering()`:
  - Memverifikasi *edge case* Pekerjaan dengan Tahap pertama kosong (0 risiko) diikuti Tahap kedua dengan 2 risiko.
  - Memverifikasi ekspor PDF multi-halaman (27 baris lintas beberapa Pekerjaan & Tahap) menghasilkan berkas `%PDF` valid dengan jumlah halaman antara `2` sampai `10` (mencegah regresi bug paginasi `mPDF`).

---

## 2. Hasil Verifikasi

| Jenis Pengujian | Perintah / Metode | Hasil |
|---|---|---|
| Inspeksi langsung `mPDF` v8.3 (24 baris, multi-halaman) | Render langsung `print.blade.php` (`$isPdfRender = true`, tanpa kompresi stream) | **5 halaman ringkas** (`p1:9, p2:9, p3:9, p4:9, p5:9` — seluruh 9 sel `<th>` header kolom berulang otomatis di setiap halaman). Inspeksi koordinat garis vektor PDF juga mengonfirmasi **0 garis horizontal internal** pada kolom `Pekerjaan` & `Tahap` di dalam grup yang sama. |
| Pengujian terfokus Manajemen Risiko | `php artisan test --filter=Risk` | **PASS** — `9 passed (196 assertions)` dalam `3.81s` |
| Pengujian regresi penuh aplikasi | `php -d memory_limit=512M vendor/bin/phpunit` | **PASS** — `OK (343 tests, 2054 assertions)` dalam `00:58.802` (`Memory: 148.00 MB`) |
