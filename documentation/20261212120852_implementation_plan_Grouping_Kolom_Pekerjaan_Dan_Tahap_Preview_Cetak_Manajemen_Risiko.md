# Rencana Implementasi (Final): Pengelompokan Kolom Pekerjaan & Tahap serta Header Multi-Halaman pada Preview Cetak & PDF Manajemen Risiko

Dokumen ini merupakan revisi final rencana perbaikan tata letak cetak Kertas Kerja Manajemen Risiko pada [print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php) sesuai keputusan review Anda.

---

## 1. Keputusan Terkonfirmasi

1. **Teknik Penggabungan Sel — Pilihan B (*Borderless Continuation*)**:
   - Tidak menggunakan `rowspan` agar 100% aman saat dokumen mencetak **banyak halaman** (*multi-page*) di **Browser Print Preview (`window.print()`)** maupun **PDF (`mpdf/mpdf` v8.3)**.
   - Nama **Pekerjaan** hanya dicetak **1 kali** pada baris pertama Pekerjaan tersebut; baris lanjutan di bawahnya pada kolom `Pekerjaan` dibiarkan kosong dengan garis horizontal pemisah dihilangkan sehingga tampak menyatu rapi tanpa pengulangan teks.
2. **Kolom `Tahap` Ikut Dikelompokkan**:
   - Apabila dalam **1 Tahap** terdapat lebih dari 1 Risiko, nama **Tahap** juga hanya dicetak **1 kali** pada baris pertama Tahap tersebut, sementara baris risiko lanjutannya menggunakan pola *borderless continuation* yang sama.
3. **Pengulangan Header Nama Kolom di Setiap Halaman Cetak**:
   - Ketika tabel cetak terpotong ke halaman 2, 3, dst. (baik pada Print Preview browser maupun unduh PDF via `mPDF`), baris **header nama kolom tabel (`<thead>`)** harus selalu tampil otomatis di bagian atas setiap halaman baru.
4. **Cakupan Perubahan**:
   - Perubahan hanya diterapkan pada **Preview Cetak (`?format=html`)** dan **Unduh PDF (`mPDF`)** melalui [print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php).
   - **Ekspor CSV** pada [RiskWorksheetController::exportCsv()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/RiskManagement/RiskWorksheetController.php) tetap dipertahankan datar (*flat table*) agar tetap mudah disaring/diolah di Excel.

---

## 2. Rancangan Teknis Implementasi

### A. Pre-Computation Baris & Kelas Border Pasangan (*Border-Collapse Safe*)

Pada CSS `border-collapse: collapse` (baik di browser maupun `mPDF`), garis horizontal di antara dua sel vertikal hanya benar-benar hilang apabila **kedua sisi yang bertemu** (`border-bottom` sel atas **dan** `border-top` sel bawah) sama-sama dihilangkan (`none` / `0`).

Oleh karena itu, sebelum merender `<tbody>`, view [print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php) akan menghitung total baris aktual dalam setiap grup:
- Untuk setiap `Job` (`Pekerjaan`):
  - `$jobTotalRows = $job->stages->isEmpty() ? 1 : $job->stages->sum(fn ($stage) => max(1, $stage->riskItems->count()))`
  - Lacak posisi baris berjalan `$jobRowIndex` (`0` sampai `$jobTotalRows - 1`).
- Untuk setiap `Stage` (`Tahap`):
  - `$stageTotalRows = max(1, $stage->riskItems->count())`
  - Lacak posisi baris berjalan `$stageRowIndex` (`0` sampai `$stageTotalRows - 1`).

Penentuan kelas CSS sel untuk setiap posisi indeks (`$index` dari `$total`):

| Kondisi Posisi | Isi Teks Sel | Kelas CSS | Efek Border Horizontal |
|---|---|---|---|
| `$total === 1` (hanya 1 baris) | Tampilkan nama | *(default `td`)* | Garis atas & bawah utuh |
| `$total > 1` & `$index === 0` (baris pertama grup) | Tampilkan nama | `.cell-group-start` | `border-bottom: none !important;` |
| `$total > 1` & `$index > 0` & `$index < $total - 1` (baris tengah) | Kosong (`&nbsp;`) | `.cell-group-mid` | `border-top: none !important; border-bottom: none !important;` |
| `$total > 1` & `$index === $total - 1` (baris terakhir grup) | Kosong (`&nbsp;`) | `.cell-group-end` | `border-top: none !important;` (garis bawah penutup grup tetap utuh) |

Selain itu, baris pertama setiap **Pekerjaan** diberi kelas `.row-job-start` (`border-top: 2px solid #475569;`) agar batas antar-Pekerjaan terlihat tegas dan mudah dibaca.

### B. Penanganan Multi-Halaman & Pengulangan Header Kolom

Untuk menjamin nama kolom selalu muncul di setiap halaman pada **Browser Print Preview (`@media print`)** maupun **PDF (`mPDF` v8.3)**:
1. Mempertahankan `<thead>` langsung di dalam `<table class="register">` tanpa pembungkus `overflow`/`flex` yang dapat mengganggu paginasi cetak.
2. Menambahkan aturan CSS cetak & PDF:
   ```css
   table.register { width: 100%; border-collapse: collapse; margin-top: 8px; }
   table.register thead { display: table-header-group; }
   table.register tfoot { display: table-footer-group; }
   table.register tbody tr { page-break-inside: avoid; break-inside: avoid; }
   ```
3. Memastikan `<thead> th` memiliki latar `#f1f5f9`, border penuh `1px solid #94a3b8`, serta warna teks kontras tinggi agar selalu terbaca jelas saat diulang di halaman berikutnya (dengan `-webkit-print-color-adjust: exact; print-color-adjust: exact;` pada `@media print` agar warna header dan badge skoring Tabel 9 ikut tercetak rapi di browser).
4. Memastikan mPDF tetap mengulang `<thead>` secara konsisten di setiap halaman (`mPDF` v8.3 secara default mengulang `<thead>` otomatis apabila `<thead>` berada langsung di dalam `<table>` dan tidak terhalang `rowspan` besar — yang kini sudah dihilangkan karena memilih Pilihan B!).

### C. Cakupan Kasus Khusus (*Edge Cases*)
- **1 Pekerjaan dengan banyak Tahap, tiap Tahap punya banyak Risiko**:
  - Baris 1 (Tahap 1, Risiko 1): nama Pekerjaan tampil (`cell-group-start`), nama Tahap 1 tampil (`cell-group-start`).
  - Baris 2 (Tahap 1, Risiko 2): Pekerjaan kosong (`cell-group-mid`), Tahap 1 kosong (`cell-group-end`).
  - Baris 3 (Tahap 2, Risiko 3): Pekerjaan kosong (`cell-group-end`), nama Tahap 2 tampil (default 1 baris).
- **Tahap kosong tanpa Risiko di dalam Pekerjaan yang memiliki banyak Tahap**:
  - Tetap dihitung sebagai `1` baris dalam `$jobTotalRows`, sehingga sel Pekerjaan pada baris fallback `"Belum ada risiko pada tahap ini."` ikut menerapkan aturan `cell-group-*` (tidak mengulang nama Pekerjaan!).
- **Pekerjaan kosong tanpa Tahap**:
  - `$jobTotalRows === 1`, menampilkan nama Pekerjaan satu kali dengan fallback `colspan="8"`.

---

## 3. Rincian Perubahan Berkas

| Berkas | Perubahan |
|---|---|
| [resources/views/risk-management/worksheets/print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php) | Menambahkan CSS pengulangan header multi-halaman (`thead { display: table-header-group; }`, `break-inside: avoid`, `print-color-adjust: exact`), kelas `.cell-group-start` / `.cell-group-mid` / `.cell-group-end` & `.row-job-start`, serta mengubah render loop `jobs → stages → riskItems` agar nama Pekerjaan dan nama Tahap hanya dicetak satu kali per grup tanpa `rowspan`. |
| [tests/Feature/RiskManagement/RiskWorksheetHierarchyAndLifecycleTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/RiskManagement/RiskWorksheetHierarchyAndLifecycleTest.php) | Menambahkan verifikasi eksplisit pada Print Preview HTML (`?format=html`) & PDF (`mPDF`) untuk skenario multi-Tahap dan multi-Risiko: memastikan nama Pekerjaan muncul tepat `1` kali di tabel (`substr_count`), nama Tahap muncul tepat `1` kali meskipun memiliki 3 Risiko, kelas `cell-group-start`/`cell-group-mid`/`cell-group-end` dan CSS `display: table-header-group` hadir, tidak ada `rowspan` pada body, dan output `mPDF` tetap menghasilkan `%PDF` valid. |

---

## 4. Rencana Verifikasi

1. Jalankan pengujian terfokus `php artisan test --filter=Risk` untuk memverifikasi kasus multi-tahap, multi-risiko, tahap kosong, pratinjau cetak HTML, PDF `mPDF`, serta memastikan ekspor CSV tetap datar.
2. Jalankan pengujian regresi penuh `php -d memory_limit=512M vendor/bin/phpunit`.

---

> [!IMPORTANT]
> Seluruh poin review Anda (Pilihan B *borderless continuation*, pengelompokan kolom Tahap, pengulangan header kolom di setiap halaman multi-halaman, dan khusus Preview Cetak & PDF saja) sudah terakomodasi. Silakan tekan **Proceed** atau balas **"lanjutkan"** agar saya mulai mengeksekusi perubahannya.
