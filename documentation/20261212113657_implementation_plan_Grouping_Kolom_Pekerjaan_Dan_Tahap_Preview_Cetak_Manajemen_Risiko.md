# Rencana Implementasi: Pengelompokan Kolom Pekerjaan & Tahap pada Preview Cetak Manajemen Risiko

Dokumen ini merancang perbaikan tata letak tabel pada tampilan pratinjau cetak & ekspor PDF Manajemen Risiko ([print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php)) agar nama **Pekerjaan** (dan **Tahap**) tidak dicetak berulang kali pada setiap baris di bawahnya.

---

## 1. Masalah Saat Ini & Akar Penyebab

Pada implementasi [print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php) baris 60–170 saat ini:
- Perulangan bertingkat `Job → Stage → RiskItem` mencetak `<td><strong>{{ $job->name }}</strong></td>` dan `<td>{{ $stage->name }}</td>` **di dalam setiap `<tr>`**.
- Akibatnya, apabila **1 Pekerjaan** memiliki **2 atau lebih Tahap**, nama Pekerjaan muncul berulang di setiap baris Tahap tersebut.
- Kondisi yang sama juga terjadi pada kolom **Tahap** apabila **1 Tahap** memiliki **2 atau lebih Risiko**.

---

## 2. Solusi yang Diusulkan (Rekomendasi Utama & Alternatif)

### Pilihan A — `rowspan` Bertingkat (*Merged Cell* Resmi) *(Rekomendasi Utama)*
Menggabungkan sel vertikal (`rowspan`) di kolom **Pekerjaan** dan kolom **Tahap** sehingga setiap nama Pekerjaan maupun nama Tahap tampil **tepat satu kali** untuk seluruh anak barisnya:

- **Perhitungan Jumlah Baris per Grup**:
  - `$stageRowCount = max(1, $stage->riskItems->count())` *(minimal `1` apabila tahap belum memiliki risiko)*
  - `$jobRowCount = $job->stages->isEmpty() ? 1 : $job->stages->sum(fn ($stage) => max(1, $stage->riskItems->count()))`
- **Aturan Render Sel per Baris (`<tr>`)**:
  - Kolom **Pekerjaan** (`<td rowspan="{{ $jobRowCount }}">`) **hanya dicetak pada baris pertama** milik Pekerjaan tersebut (ketika indeks Tahap `=== 0` dan indeks Risiko `=== 0`).
  - Kolom **Tahap** (`<td rowspan="{{ $stageRowCount }}">`) **hanya dicetak pada baris pertama** milik Tahap tersebut (ketika indeks Risiko `=== 0`).
  - Garis pemisah atas antar Pekerjaan yang berbeda dipertegas (`border-top: 2px solid #475569`) agar perpindahan dari satu Pekerjaan ke Pekerjaan berikutnya langsung terbaca jelas.
- **Contoh Visualisasi Tabel (1 Pekerjaan dengan 2 Tahap, Tahap 1 punya 2 Risiko)**:

| Pekerjaan | Tahap | Risiko & Kendali | ... (6 kolom lanjutan) |
|---|---|---|---|
| **1. Pengadaan & IT** *(rowspan=3)* | **a. Perencanaan** *(rowspan=2)* | Risiko 1 | ... |
| *(tergabung dari atas)* | *(tergabung dari atas)* | Risiko 2 | ... |
| *(tergabung dari atas)* | **b. Pelaksanaan** *(rowspan=1)* | Risiko 3 | ... |

> [!NOTE]
> **Catatan Teknis mPDF vs Browser Print Preview:**
> Pada **Browser Print Preview (`?format=html`)**, `rowspan` tampil sangat bersih seperti merged cell Excel/Word. Pada **Unduh PDF (`mpdf/mpdf` v8.3)**, `rowspan` juga didukung, namun apabila ada satu `Pekerjaan` yang tingginya melebihi satu halaman A4 Landscape penuh, mPDF terkadang melakukan pemotongan baris *rowspan* antar-halaman secara kurang seragam dibandingkan browser.

### Pilihan B — Sel Kosong Tanpa Garis Pemisah Horizontal (*Borderless Continuation*) *(Alternatif Aman Multi-Halaman Panjang)*
Jika di lapangan sering ada satu Pekerjaan yang sangat panjang (> 1 halaman PDF), pendekatan alternatif ini tidak memakai `rowspan`, melainkan:
- Nama Pekerjaan tetap hanya dicetak **1 kali** pada baris pertama Pekerjaan tersebut, dan nama Tahap hanya dicetak **1 kali** pada baris pertama Tahap tersebut.
- Pada baris lanjutan di dalam Pekerjaan/Tahap yang sama, sel dibuat **kosong** dengan garis horizontal pemisah dihilangkan (`border-top: none` pada sel lanjutan, dan garis bawah penutup baru muncul di baris terakhir grup).
- Hasilnya tampak sama-sama menyatu tanpa pengulangan teks **dan 100% kebal terhadap efek potong halaman pada mPDF** meskipun satu Pekerjaan memanjang 2–3 halaman.

---

## 3. Cakupan Perubahan Berkas

| Berkas | Perubahan |
|---|---|
| [resources/views/risk-management/worksheets/print.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/risk-management/worksheets/print.blade.php) | Mengubah loop render `jobs → stages → riskItems` agar menggunakan perhitungan `$jobRowCount` & `$stageRowCount` sehingga kolom `Pekerjaan` dan `Tahap` hanya tampil satu kali per grup, serta mempertegas garis pemisah antar Pekerjaan (`<tbody>` per Pekerjaan atau kelas pemisah khusus). |
| [tests/Feature/RiskManagement/RiskWorksheetHierarchyAndLifecycleTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/RiskManagement/RiskWorksheetHierarchyAndLifecycleTest.php) | Memperluas pengujian HTML Print Preview & PDF agar memverifikasi kasus **1 Pekerjaan memiliki >1 Tahap** dan **1 Tahap memiliki >1 Risiko**: memastikan nama Pekerjaan muncul tepat `1` kali di tabel HTML (`substr_count`), nama Tahap muncul tepat `1` kali, atribut `rowspan` (atau sel lanjutan sesuai pilihan) terbentuk akurat, dan rendering PDF via `mPDF` tetap menghasilkan `%PDF` valid tanpa error. |

*(Catatan: Ekspor CSV pada [RiskWorksheetController::exportCsv()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/RiskManagement/RiskWorksheetController.php) tetap dipertahankan sebagai tabel datar agar tetap kompatibel untuk pengolahan/filter langsung di Excel, kecuali jika Anda juga ingin dikosongkan pada baris lanjutan).*

---

## 4. Rencana Verifikasi

1. Menguji kasus multi-tahap (1 Pekerjaan dengan 2+ Tahap) dan multi-risiko (1 Tahap dengan 2+ Risiko), termasuk Tahap kosong tanpa Risiko, melalui `php artisan test --filter=Risk`.
2. Memastikan baik `?format=html` (Print Preview) maupun endpoint PDF (`mpdf`) lolos pengujian tanpa error HTML/CSS tabel.
3. Menjalankan regresi penuh `php -d memory_limit=512M vendor/bin/phpunit`.

---

## 5. Poin Konfirmasi Sebelum Eksekusi

1. **Pilihan Teknik Penggabungan (`rowspan` vs Borderless Continuation)**:
   - Apakah Anda lebih memilih **Pilihan A (`rowspan` murni)** seperti sel merge Excel standar (rekomendasi utama untuk kerapian visual)?
   - Atau **Pilihan B (sel kosong tanpa garis pemisah)** jika sering ada 1 Pekerjaan yang sangat panjang melewati batas 1 halaman cetak PDF?
2. **Kolom `Tahap` saat 1 Tahap memiliki > 1 Risiko**:
   - Selain kolom `Pekerjaan`, apakah setuju kolom **`Tahap`** juga ikut digabungkan/tidak diulang apabila dalam 1 Tahap terdapat lebih dari 1 Risiko?
3. **Ekspor CSV**:
   - Apakah perubahan tidak-mengulang nama Pekerjaan ini **khusus pada Preview Cetak & PDF** saja (CSV tetap datar agar mudah di-filter di Excel), atau CSV juga ikut dikosongkan?
