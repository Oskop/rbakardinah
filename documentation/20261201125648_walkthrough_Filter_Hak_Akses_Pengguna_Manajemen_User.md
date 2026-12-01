# Walkthrough: Filter Hak Akses Pengguna di Halaman Manajemen User

Penambahan fitur filter **Hak Akses / Izin Khusus** pada halaman Manajemen User **Administrator** dan **Supervisor** telah selesai diimplementasikan sesuai rencana pada [20261201124947_implementation_plan_Filter_Hak_Akses_Pengguna_Manajemen_User.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/documentation/20261201124947_implementation_plan_Filter_Hak_Akses_Pengguna_Manajemen_User.md).

---

## 1. Komponen Bersama Baru (Reusable Components)

| Berkas | Fungsi |
|---|---|
| [user-permission-filter.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-filter.blade.php) | Dropdown filter `#filter-permission` dengan pilihan `pic` (`✍️ Pengusul RBA (PIC)`), `viewer` (`👁️ Viewer (Non-PIC RBA)`), `risk_manage` (`🛡️ Input Manajemen Risiko`), `pic_and_risk` (`⭐ PIC RBA + Manajemen Risiko`), daftar menu delegasi dinamis dari `User::DELEGATABLE_MENUS` (`delegated:master_barangs`, `delegated:risk_management_monitor`), serta ringkasan `any_special` dan `no_special`. |
| [user-permission-badges.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-badges.blade.php) | Merender badge status `✍️ Pengusul (PIC)` / `👁️ Viewer`, `🛡️ Risiko`, dan pill menu delegasi secara seragam di kolom Role pada halaman Admin maupun Supervisor. |
| [user-permission-filter-script.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/user-permission-filter-script.blade.php) | Helper `window.registerUserPermissionFilter(tableId, tableInstance)` yang mendaftarkan filter baris `$.fn.dataTable.ext.search` berbasis atribut `<tr>` (`data-role`, `data-pic`, `data-risk`, `data-delegated`) serta mendukung preset parameter URL `?permission=...`. |

---

## 2. Perubahan Halaman Manajemen User & Pengujian

- **[admin/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/admin/users/index.blade.php)**:
  - Grid toolbar filter diperluas menjadi 5 kolom (`lg:grid-cols-5`) dengan `<x-user-permission-filter />`.
  - Setiap baris `<tr>` membawa atribut `data-role`, `data-pic`, `data-risk`, dan `data-delegated` tanpa mengubah `data-search` kolom Role agar `#filter-role` tetap presisi.
  - Kolom Role menggunakan `<x-user-permission-badges :user="$user" />` serta tombol `#btn-reset-filters` ikut membersihkan `#filter-permission`.
- **[supervisor/users/index.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/supervisor/users/index.blade.php)**:
  - Grid toolbar filter diperluas menjadi 5 kolom (`lg:grid-cols-5`) dengan `<x-user-permission-filter />`.
  - Baris `<tr>` membawa atribut metadata yang sama dan menampilkan badge `🛡️ Risiko` serta pill delegasi menu secara konsisten lewat `<x-user-permission-badges :user="$user" />`.
- **Pengujian Otomatis**:
  - [Admin/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Admin/UserManagementTest.php) (`test_admin_user_management_renders_permission_filter_and_row_metadata`): memverifikasi dropdown `#filter-permission`, seluruh opsi hak akses, pemanggilan `registerUserPermissionFilter('users-table', table)`, atribut metadata `<tr>` per peran/izin, dan badge tampilan.
  - [Supervisor/UserManagementTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Supervisor/UserManagementTest.php) (`test_supervisor_user_management_renders_permission_filter_and_risk_badges`): memverifikasi komponen filter, metadata baris unit, serta rendering badge `🛡️ Risiko` dan delegasi menu di halaman Supervisor.

---

## 3. Hasil Verifikasi Build & Pengujian

1. **Build Vite (`npm run build`)**: Lulus (`✓ built in 3.42s`), menghasilkan [manifest.json](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/public/build/manifest.json), `public/build/assets/app-DXMbtJKj.css`, dan `public/build/assets/app-CBbTb_k3.js`.
2. **Pengujian Terfokus (`php artisan test --filter=UserManagement`)**: **6 passed (72 assertions)** dalam `3.25s`.
3. **Regresi Penuh (`php -d memory_limit=512M vendor/bin/phpunit`)**: **342 passed (2024 assertions)** dalam `01:00.729`.

> [!NOTE]
> Pengujian PHPUnit memverifikasi rendering HTML, opsi dropdown filter, atribut data baris, dan inisialisasi skrip DataTables; perilaku interaktif penyaringan DOM DataTables di browser dapat diuji langsung melalui menu **Manajemen User** Administrator maupun Supervisor.
