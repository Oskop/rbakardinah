# Rencana Implementasi: Filter Hak Akses Pengguna di Halaman Manajemen User

Dokumen ini merancang penambahan filter berbasis **hak akses pengguna** (hak akses **PIC / Pengusul RBA**, **Manajemen Risiko**, **Viewer**, serta **Menu Delegasi**) pada halaman Manajemen User **Administrator** ([admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php)) dan **Supervisor** ([supervisor/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/supervisor/users/index.blade.php)).

---

## 1. Analisis Kondisi Saat Ini

Berdasarkan pemeriksaan pada codebase saat ini:
1. Kedua halaman Manajemen User ([admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php) dan [supervisor/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/supervisor/users/index.blade.php)) menggunakan **DataTables v2.0.3** (*client-side filtering*).
2. Kolom **Role** saat ini memakai atribut `data-search="{{ $user->role }}"` dan `data-filter="{{ $user->role }}"` yang disaring dengan regex exact match `^\s*Operator\s*$` oleh `#filter-role`. Karena itu, pencampuran token hak akses ke dalam `data-search` kolom Role akan merusak filter Role yang sudah ada (serta memengaruhi asserstion pada [Admin/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/UserManagementTest.php) dan [Supervisor/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Supervisor/UserManagementTest.php)).
3. Di sisi lain, halaman **Supervisor** saat ini belum menampilkan badge **`🛡️ Risiko`** (`can_manage_risk`) maupun badge menu delegasi (`menu_permissions`) pada kolom Role operator unitnya — berbeda dengan halaman Administrator yang sudah menampilkannya.

---

## 2. Arsitektur Solusi yang Diusulkan

### A. Pendekatan Teknis: `<tr>` Data Attributes + DataTables Custom Search (`ext.search`)
Alih-alih mengubah `data-search` kolom Role atau melakukan reload halaman penuh:
1. Setiap baris `<tr>` pada tabel user dibekali atribut terstruktur:
   - `data-role="{{ $user->role }}"`
   - `data-pic="{{ $user->role === 'Operator' && $user->can_propose ? '1' : '0' }}"`
   - `data-risk="{{ $user->role === 'Operator' && $user->can_manage_risk ? '1' : '0' }}"`
   - `data-delegated="{{ $user->role !== 'Administrator' ? implode(',', $user->menu_permissions ?? []) : '' }}"`
2. Daftarkan fungsi filter kustom DataTables (`$.fn.dataTable.ext.search.push(...)`) yang hanya berlaku untuk tabel target (`users-table` / `supervisor-users-table`), mengevaluasi nilai dropdown **`#filter-permission`** secara instan bersama filter kolom lainnya (Role, Unit/Sub-Unit, Status, Tipe Akun, dan Cari Bebas).
3. Jika ada query parameter `?permission=...` di URL saat halaman pertama dimuat, dropdown otomatis tersinkron ke nilai tersebut dan langsung memfilter baris tanpa membuang data dari tabel (sehingga tombol **Reset Semua Filter** tetap mengembalikan semua baris).

### B. Opsi Filter Hak Akses (`#filter-permission`)
Dropdown baru **"Hak Akses / Izin Khusus"** menyediakan opsi yang jelas dan dinamis:

| Value | Label di Dropdown | Kriteria Pencocokan Baris |
|---|---|---|
| *(kosong)* | `Semua Hak Akses` | Menampilkan seluruh pengguna |
| `pic` | `✍️ Pengusul RBA (PIC)` | `role === 'Operator'` dan `can_propose === true` |
| `viewer` | `👁️ Viewer (Non-PIC RBA)` | `role === 'Operator'` dan `can_propose === false` |
| `risk_manage` | `🛡️ Input Manajemen Risiko` | `role === 'Operator'` dan `can_manage_risk === true` |
| `pic_and_risk` | `⭐ PIC RBA + Manajemen Risiko` | `role === 'Operator'`, `can_propose === true`, dan `can_manage_risk === true` |
| `delegated:{key}` | *Otomatis per item `User::DELEGATABLE_MENUS`* | Pengguna memiliki `key` tersebut pada `menu_permissions` (saat ini: `📦 Master Barang BMD` & `🛡️ Pantau Manajemen Risiko RS`) |
| `any_special` | `✅ Punya Hak Akses Khusus (PIC / Risiko / Delegasi)` | `role === 'Operator'` dengan minimal satu izin (`can_propose` / `can_manage_risk` / `menu_permissions`), **atau** `Supervisor` yang memiliki delegasi |
| `no_special` | `⛔ Operator Tanpa Hak Khusus (Viewer Murni)` | `role === 'Operator'`, `!can_propose`, `!can_manage_risk`, dan `menu_permissions` kosong |

> [!TIP]
> Karena opsi `delegated:{key}` dibangkitkan secara dinamis dari `User::DELEGATABLE_MENUS`, apabila di masa depan ditambahkan menu delegasi baru, filter di Manajemen User otomatis ikut mendukungnya tanpa perlu mengubah template tampilan.

### C. Konsistensi Komponen Bersama (*Avoid Duplication*)
Agar logika filter, badge hak akses, dan skrip DataTables tidak diduplikasi antara tampilan **Administrator** dan **Supervisor**:
1. **`resources/views/components/user-permission-filter.blade.php`**: Komponen dropdown `#filter-permission` terstandar yang membangkitkan opsi statis + loop dinamis `User::DELEGATABLE_MENUS`.
2. **`resources/views/components/user-permission-badges.blade.php`**: Komponen tampilan badge kolom Role (`✍️ Pengusul (PIC)` / `👁️ Viewer`, `🛡️ Risiko`, serta pill `DELEGATABLE_MENUS`) sehingga tampilan badge di **Supervisor** selaras penuh dengan **Administrator**.
3. **`resources/views/components/user-permission-filter-script.blade.php`**: Helper JS ringan untuk mendaftarkan aturan filter `#filter-permission` ke instance DataTables target (`tableId`) sekaligus menangani preset `?permission=` dan reset `#btn-reset-filters`.

---

## 3. Rincian Perubahan Berkas

| Berkas | Jenis Perubahan | Keterangan |
|---|---|---|
| [resources/views/components/user-permission-filter.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-filter.blade.php) | Baru | Dropdown filter `#filter-permission` dengan opsi PIC RBA, Viewer, Manajemen Risiko, kombinasi, menu delegasi dinamis, dan Operator tanpa izin khusus. |
| [resources/views/components/user-permission-badges.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-badges.blade.php) | Baru | Komponen render badge status `can_propose`, `can_manage_risk`, dan `menu_permissions` untuk baris user. |
| [resources/views/components/user-permission-filter-script.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-filter-script.blade.php) | Baru | Fungsi JS `window.registerUserPermissionFilter(tableId, tableInstance)` untuk `ext.search` DataTables + deep-link `?permission=`. |
| [resources/views/admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php) | Ubah | Perluas grid toolbar filter ke 5 kolom (`lg:grid-cols-5`), pasang `<x-user-permission-filter />`, pasang atribut `data-role/pic/risk/delegated` pada `<tr>`, pakai `<x-user-permission-badges />`, dan hubungkan reset & skrip filter. |
| [resources/views/supervisor/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/supervisor/users/index.blade.php) | Ubah | Perluas grid toolbar filter ke 5 kolom (`lg:grid-cols-5`), pasang `<x-user-permission-filter />`, tampilkan badge `🛡️ Risiko` dan delegasi via `<x-user-permission-badges />`, pasang atribut `<tr>`, dan hubungkan reset & skrip filter. |
| [tests/Feature/Admin/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/UserManagementTest.php) & [tests/Feature/Supervisor/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Supervisor/UserManagementTest.php) | Ubah | Menambahkan pengujian verifikasi elemen `#filter-permission`, seluruh opsi hak akses (PIC, Manajemen Risiko, delegasi), atribut `<tr>` per kombinasi hak akses, serta tampilan badge `🛡️ Risiko` di halaman Supervisor. |

*(Catatan: [Admin\UserController::index()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Admin/UserController.php) dan [Supervisor\UserController::index()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Supervisor/UserController.php) sudah mengirimkan koleksi penuh `$users` beserta kolom `can_propose`, `can_manage_risk`, dan `menu_permissions`, sehingga tidak memerlukan migrasi database maupun perubahan query berat).*

---

## 4. Verifikasi yang Akan Dijalankan

1. Verifikasi render HTML, atribut `data-*`, dan kompatibilitas filter Role/Unit/Status/Provider yang sudah ada melalui `php artisan test --filter=UserManagement`.
2. Verifikasi build aset Vite (`npm run build`).
3. Regresi test suite penuh (`php -d memory_limit=512M vendor/bin/phpunit`) untuk memastikan tidak ada regresi di modul lain.

---

## 5. Catatan / Pertanyaan Singkat untuk Konfirmasi

1. **Perilaku untuk Role `Administrator` & `Supervisor` pada filter PIC/Manajemen Risiko**:
   - Di sistem saat ini, checkbox **`can_propose` (PIC)** dan **`can_manage_risk` (Manajemen Risiko)** merupakan izin khusus pada role **Operator**, sedangkan **Administrator** selalu memiliki akses penuh secara implisit (bukan Operator PIC). Pada rencana di atas, filter `pic` dan `risk_manage` ditujukan khusus untuk menyaring **Operator** yang diberi flag izin tersebut (`role === 'Operator'`), sementara **Supervisor** hanya muncul pada filter delegasi apabila didelegasikan `DELEGATABLE_MENUS` (mis. `risk_management_monitor` / `master_barangs`). Apakah sudah sesuai, atau Anda juga ingin akun Administrator ikut masuk saat filter Manajemen Risiko dipilih?
2. **Penempatan Izin pada Halaman Supervisor**:
   - Saat ini halaman **Supervisor → Manajemen User** sudah memakai filter Sub-Unit, Role, Status, dan Tipe Akun — namun Supervisor hanya mengelola `can_propose` (sedangkan `can_manage_risk` dikelola Admin). Dengan menambahkan filter `#filter-permission` & badge `🛡️ Risiko` di **Supervisor** juga, Supervisor dapat langsung melihat dan menyaring staf di unitnya yang sudah diberi hak input Risiko oleh Admin. Apakah Anda setuju filter ini dipasang di **keduanya (Admin & Supervisor)**?
