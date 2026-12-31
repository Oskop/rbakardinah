# Rencana Implementasi (Final): Fitur Toggle Kebijakan Penetapan Pagu Tanpa Validasi Supervisor

Dokumen ini merupakan rencana implementasi **final** sesuai seluruh konfirmasi Anda untuk menghadirkan fitur toggle kebijakan sementara agar **Administrator** dapat menetapkan **Pagu per Nomor Rekening** meskipun masih terdapat usulan Operator yang belum divalidasi Supervisor — dengan kemampuan beralih secara bebas antara **Mode Ketat (default)** dan **Mode Fleksibel** disertai **Audit Trail (`ActivityLog`)**.

---

## 1. Keputusan Final Terkonfirmasi

1. **Penempatan Tombol Beralih Mode (Di Keduanya)**:
   - Tersedia kartu pengaturan resmi di halaman **Pengaturan Sistem & Kebijakan Keamanan** (`/admin/settings`, sejajar dengan *Proteksi Tindakan Hapus RBA Header*) lengkap dengan riwayat Audit Trail.
   - Tersedia pula **banner status mode + tombol *quick toggle*** langsung di bagian atas halaman **Penetapan Pagu Per Nomor Rekening** (`/admin/headers/{header}/pagu`) sehingga Administrator dapat beralih mode seketika tanpa bolak-balik halaman.
2. **Konfirmasi Saat Simpan di Mode Fleksibel — Opsi A**:
   - Apabila Mode Fleksibel aktif dan Admin menekan **💾 Simpan** pada rekening yang masih memiliki ≥ 1 usulan belum divalidasi Supervisor, muncul dialog konfirmasi singkat (`confirm(...)`) yang menyebutkan nama rekening, jumlah usulan pending validasi, dan nominal pagu sebelum dikirim ke server.
   - Rekening yang seluruh usulannya sudah tervalidasi (atau belum memiliki usulan) tetap langsung tersimpan tanpa popup tambahan.
3. **Mode Default & Audit Trail**:
   - Nilai default key `allow_pagu_without_supervisor_validation` adalah **`false` (Mode Ketat)** sehingga aman secara bawaan dan seluruh pengujian eksisting tetap terjaga.
   - Setiap perpindahan mode **dan** setiap penetapan pagu yang melewati (*bypass*) validasi Supervisor dicatat eksplisit pada tabel `activity_logs` demi kepatuhan audit BPK.

---

## 2. Analisa Dampak ke Alur Eksisting

- **Operator ([RbaDetailPolicy.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Policies/RbaDetailPolicy.php))**: Setelah Pagu ditetapkan pada suatu rekening, `isPaguIssued()` aktif sehingga Operator terkunci dari menambah (`create`), mengedit nominal (`update`), atau menghapus (`delete`) rincian pada rekening tersebut. Operator tetap dapat mengunggah PDF revisi (`uploadVersion`) bila nominal melebihi pagu serta mengajukan (`submit`) item `Draft` (tidak menimbulkan *deadlock*).
- **Supervisor ([ReviewController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Supervisor/ReviewController.php#L360-L410))**: Tetap dapat menyusul memvalidasi (`toggleDetailValidation`) maupun menolak (`rejectDetail`) rincian belanja yang sudah diajukan Operator meskipun Admin telah menetapkan pagu.
- **Laporan, Cetak RBA & REST API Pagu ([PaguApiController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Api/V1/PaguApiController.php))**: Membaca langsung dari `rba_account_pagus`, sehingga langsung terintegrasi konsisten.

---

## 3. Alur Perbandingan Mode Ketat vs Mode Fleksibel

```mermaid
flowchart TD
    A["Admin Klik Simpan Pagu pada Rekening X"] --> B{"Ada RbaDetail is_validated = false?"}
    B -- Tidak --> S["Simpan / Update RbaAccountPagu (200 OK)"]
    B -- Ya --> C{"allow_pagu_without_supervisor_validation aktif?"}
    C -- "Tidak (Mode Ketat / Default)" --> R["Tolak 422 / Flash Error + Daftar Operator &amp; Supervisor"]
    C -- "Ya (Mode Fleksibel / Bypass)" --> K["Opsi A: Dialog confirm() di Browser -&gt; POST Simpan"]
    K --> L["Simpan RbaAccountPagu + Catat ActivityLog Khusus Bypass"]
    L --> OK["200 OK + Notifikasi Sukses (dengan catatan Mode Fleksibel)"]
```

---

## 4. Spesifikasi Perubahan Berkas

| Berkas | Aksi | Ringkasan Perubahan |
|---|---|---|
| `database/migrations/2026_12_31_090000_add_pagu_bypass_setting_to_system_settings.php` | Baru | Menyisipkan setting default `allow_pagu_without_supervisor_validation = '0'` (`type: boolean`, `group: rba`) secara idempoten |
| [app/Models/SystemSetting.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/SystemSetting.php) | Ubah | Menambahkan helper `isPaguWithoutSupervisorValidationAllowed(): bool` dan melengkapi `set()` agar otomatis mengisi `type` & `label` default bila key baru dibuat |
| [app/Http/Controllers/Admin/SystemSettingController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/SystemSettingController.php) | Ubah | Mengirim `$allowPaguWithoutValidation` ke view settings (`recentLogs` 10 entri terakhir); refactor `update()` mendukung pembaruan independen `allow_rba_deletion` maupun `allow_pagu_without_supervisor_validation` (tetap *backward-compatible*), pencatatan `ActivityLog`, serta dukungan aman `redirect_to` lokal (agar *quick toggle* dari halaman Pagu langsung kembali ke halaman Pagu) |
| [app/Http/Controllers/Admin/RbaAccountPaguController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/RbaAccountPaguController.php) | Ubah | Mengirim `$allowPaguWithoutValidation` pada `index()`; pada `store()` izinkan simpan bila mode fleksibel aktif meski `$unvalidatedDetails->isNotEmpty()`, catat entri audit khusus `ActivityLog` (`action: 'pagu_bypass_validation'`) berisi jumlah & daftar rincian yang belum divalidasi, serta kembalikan `bypassed_unvalidated_count` dan pesan informatif pada respons JSON/flash |
| [resources/views/admin/settings/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/settings/index.blade.php) | Ubah | Menambahkan kartu **Kebijakan Validasi Supervisor Saat Penetapan Pagu** lengkap dengan badge status dinamis (`MODE KETAT` vs `MODE FLEKSIBEL`), deskripsi, tombol toggle berkonfirmasi, dan banner pengingat kuning saat mode fleksibel aktif |
| [resources/views/admin/headers/pagu.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/headers/pagu.blade.php) | Ubah | Menambahkan banner status mode + tombol *quick toggle* langsung di bagian atas halaman Pagu (beserta tautan ke Pengaturan Sistem), menyesuaikan teks keterangan baris secara dinamis, dan menambahkan dialog `confirm(...)` (Opsi A) pada `savePagu()` khusus baris yang memiliki usulan pending validasi saat Mode Fleksibel aktif |
| [tests/Feature/Admin/PaguTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/PaguTest.php) & [tests/Feature/Admin/SystemSettingTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/SystemSettingTest.php) | Ubah | Menambahkan pengujian menyeluruh: default tetap blokir (`422`), aktifkan mode fleksibel → simpan Web & AJAX berhasil meski ada item belum divalidasi + tercatat di `ActivityLog`, nonaktifkan kembali → kembali diblokir (`422`), toggle di `/admin/settings` & quick-toggle dari halaman Pagu (redirect kembali ke halaman Pagu), proteksi non-admin (`403`), serta verifikasi banner UI |

---

## 5. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter="PaguTest|SystemSettingTest"`.
2. Jalankan kompilasi aset frontend menggunakan **`bun run build`**.
3. Jalankan pengujian regresi penuh aplikasi: `php -d memory_limit=512M vendor/bin/phpunit`.

---

> [!IMPORTANT]
> Seluruh konfirmasi Anda (toggle di Pengaturan Sistem + banner *quick toggle* di halaman Pagu, serta **Opsi A** dialog konfirmasi singkat untuk baris yang masih punya item belum divalidasi di Mode Fleksibel) sudah ditetapkan pada rencana final ini. Silakan klik **Proceed** atau balas **"lanjutkan"** agar saya mulai mengeksekusinya.
