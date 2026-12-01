# Rencana Implementasi (Final): Filter Hak Akses Pengguna di Halaman Manajemen User

Dokumen ini merupakan revisi final rencana penambahan filter berbasis **hak akses pengguna** (hak akses **PIC / Pengusul RBA**, **Manajemen Risiko**, **Viewer**, serta **Menu Delegasi**) pada halaman Manajemen User **Administrator** ([admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php)) dan **Supervisor** ([supervisor/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/supervisor/users/index.blade.php)), sesuai konfirmasi keputusan Anda.

---

## 1. Keputusan Bisnis Terkonfirmasi

1. **Cakupan Role saat Filtering Hak Akses**:
   - Filter **`pic`** (`can_propose`) dan **`risk_manage`** (`can_manage_risk`) menyaring secara spesifik akun dengan role **`Operator`** yang memiliki flag izin tersebut (tidak mencampur Administrator yang aksesnya implisit penuh).
   - Filter menu delegasi (`delegated:{key}`) menyaring akun **non-Administrator** (`Operator` maupun `Supervisor`) yang memiliki kunci menu delegasi pada `menu_permissions` (berdasarkan `User::DELEGATABLE_MENUS`).
2. **Penerapan pada Kedua Halaman (Admin & Supervisor)**:
   - Filter `#filter-permission` dan tampilan badge **`🛡️ Risiko`** serta menu delegasi (`menu_permissions`) dipasang seragam pada halaman Manajemen User **Administrator** maupun **Supervisor** (menggunakan komponen Blade bersama), sehingga Supervisor juga dapat memantau dan menyaring staf unitnya yang memiliki hak input Manajemen Risiko.

---

## 2. Analisis Kondisi Codebase Saat Ini

1. Kedua halaman Manajemen User ([admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php) dan [supervisor/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/supervisor/users/index.blade.php)) menggunakan **DataTables v2.0.3** (*client-side filtering*).
2. Kolom **Role** memakai atribut `data-search="{{ $user->role }}"` dan `data-filter="{{ $user->role }}"` yang disaring dengan regex exact match `^\s*Operator\s*$` oleh `#filter-role` (serta diuji eksplisit di [Admin/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/UserManagementTest.php) dan [Supervisor/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Supervisor/UserManagementTest.php)).
3. Untuk menghindari benturan dengan filter Role dan mempertahankan 100% kompatibilitas pengujian yang ada, filter hak akses membaca atribut terstruktur pada elemen `<tr>` melalui API filter kustom DataTables.

---

## 3. Arsitektur Solusi

### A. Atribut Baris (`<tr>`) + DataTables Custom Search (`ext.search`)
1. Setiap baris `<tr>` pada tabel user dilengkapi atribut data terstruktur:
   - `data-role="{{ $user->role }}"`
   - `data-pic="{{ $user->role === 'Operator' && $user->can_propose ? '1' : '0' }}"`
   - `data-risk="{{ $user->role === 'Operator' && $user->can_manage_risk ? '1' : '0' }}"`
   - `data-delegated="{{ $user->role !== 'Administrator' ? implode(',', $user->menu_permissions ?? []) : '' }}"`
2. Helper JS kustom mendaftarkan `$.fn.dataTable.ext.search.push(...)` khusus untuk tabel target (`users-table` dan `supervisor-users-table`), mengevaluasi nilai dropdown **`#filter-permission`** secara instan bersama filter lainnya (`Role`, `Unit/Sub-Unit`, `Status`, `Tipe Akun`, dan `Cari Bebas`).
3. Mendukung prefill query URL `?permission=...` saat halaman dimuat dan langsung membersihkan filter saat tombol **`#btn-reset-filters`** diklik.

### B. Opsi Filter Hak Akses (`#filter-permission`)

| Value | Label di Dropdown | Kriteria Pencocokan Baris |
|---|---|---|
| *(kosong)* | `Semua Hak Akses` | Menampilkan seluruh pengguna |
| `pic` | `✍️ Pengusul RBA (PIC)` | `role === 'Operator'` dan `can_propose === true` |
| `viewer` | `👁️ Viewer (Non-PIC RBA)` | `role === 'Operator'` dan `can_propose === false` |
| `risk_manage` | `🛡️ Input Manajemen Risiko` | `role === 'Operator'` dan `can_manage_risk === true` |
| `pic_and_risk` | `⭐ PIC RBA + Manajemen Risiko` | `role === 'Operator'`, `can_propose === true`, dan `can_manage_risk === true` |
| `delegated:{key}` | *Otomatis per item `User::DELEGATABLE_MENUS`* | Non-Admin dengan `key` tersebut di `menu_permissions` (saat ini: `📦 Master Barang BMD` & `🛡️ Pantau Manajemen Risiko RS`) |
| `any_special` | `✅ Punya Hak Akses Khusus (PIC / Risiko / Delegasi)` | `Operator` dengan minimal satu izin (`can_propose` / `can_manage_risk` / `menu_permissions`), **atau** `Supervisor` yang memiliki delegasi |
| `no_special` | `⛔ Operator Tanpa Hak Khusus (Viewer Murni)` | `role === 'Operator'`, `!can_propose`, `!can_manage_risk`, dan `menu_permissions` kosong |

### C. Komponen Bersama (*Avoid Duplication*)
Untuk mencegah duplikasi logika antara view Administrator dan Supervisor:
1. **`resources/views/components/user-permission-filter.blade.php`**: Komponen dropdown `#filter-permission` dengan opsi statis + loop dinamis `User::DELEGATABLE_MENUS`.
2. **`resources/views/components/user-permission-badges.blade.php`**: Komponen tampilan badge hak akses di kolom Role (`✍️ Pengusul (PIC)` / `👁️ Viewer`, `🛡️ Risiko`, serta pill `DELEGATABLE_MENUS`).
3. **`resources/views/components/user-permission-filter-script.blade.php`**: Helper JS `window.registerUserPermissionFilter(tableId, tableInstance)` untuk `ext.search` DataTables + deep-link `?permission=` + integrasi reset filter.

---

## 4. Rincian Perubahan Berkas

| Berkas | Jenis Perubahan | Keterangan |
|---|---|---|
| [resources/views/components/user-permission-filter.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-filter.blade.php) | Baru | Dropdown `#filter-permission` terstandar dengan opsi statis & `User::DELEGATABLE_MENUS` dinamis. |
| [resources/views/components/user-permission-badges.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-badges.blade.php) | Baru | Komponen bersama render badge `can_propose`, `can_manage_risk`, dan `menu_permissions`. |
| [resources/views/components/user-permission-filter-script.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-filter-script.blade.php) | Baru | Fungsi JS filter baris DataTables kustom + preset `?permission=`. |
| [resources/views/admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php) | Ubah | Grid filter menjadi 5 kolom (`lg:grid-cols-5`), tambah `<x-user-permission-filter />`, atribut `<tr>`, `<x-user-permission-badges />`, dan panggil `registerUserPermissionFilter('users-table', table)`. |
| [resources/views/supervisor/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/supervisor/users/index.blade.php) | Ubah | Grid filter menjadi 5 kolom (`lg:grid-cols-5`), tambah `<x-user-permission-filter />`, tampilkan badge `🛡️ Risiko` + delegasi via `<x-user-permission-badges />`, atribut `<tr>`, dan panggil `registerUserPermissionFilter('supervisor-users-table', table)`. |
| [tests/Feature/Admin/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/UserManagementTest.php) & [tests/Feature/Supervisor/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Supervisor/UserManagementTest.php) | Ubah | Pengujian elemen `#filter-permission`, seluruh opsi hak akses, atribut `data-role/pic/risk/delegated` pada `<tr>`, serta tampilan badge `🛡️ Risiko` dan delegasi di halaman Admin & Supervisor. |

---

## 5. Rencana Verifikasi

1. Jalankan `php artisan test --filter=UserManagement` untuk memastikan fitur filter hak akses dan kompatibilitas filter Role/Unit/Sub-Unit/Status/Provider berjalan normal.
2. Jalankan `npm run build` untuk memastikan tidak ada isu kompilasi Tailwind class baru.
3. Jalankan `php -d memory_limit=512M vendor/bin/phpunit` untuk verifikasi regresi penuh.

---

> [!IMPORTANT]
> Seluruh poin konfirmasi sudah final dan terakomodasi. Silakan tekan **Proceed** atau balas **"lanjutkan"** apabila siap dieksekusi.
