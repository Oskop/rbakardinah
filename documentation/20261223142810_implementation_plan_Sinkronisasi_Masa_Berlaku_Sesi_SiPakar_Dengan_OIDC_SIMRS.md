# Rencana Implementasi (Revisi): Sinkronisasi Masa Berlaku Sesi SiPakar dengan Server OIDC SIMRS & Proteksi Anti-Hilang Data Saat Submit

Dokumen ini merupakan revisi rencana implementasi berdasarkan hasil review Anda, sekaligus menambahkan rancangan **Proteksi Anti-Hilang Data (*Session Expiry UX Guard*)** agar pengguna yang sudah mengetik panjang pada form (RBA, RKBMD, Manajemen Risiko, dll.) tidak kehilangan datanya dan langsung mendapat pemberitahuan yang jelas apabila sesi OIDC berakhir sebelum/saat menekan tombol kirim (`POST`/`PUT`/`PATCH`/`DELETE`).

---

## 1. Keputusan Terkonfirmasi dari Review Anda

1. **Sinkronisasi Masa Berlaku Sesi — Opsi A (*Auto-Refresh + Cek Revocation Berkala*)**:
   - Selama pengguna aktif, SiPakar otomatis me-refresh `access_token` memakai `refresh_token` sebelum/saat `expires_at` tercapai (dilindungi `Cache::lock` agar aman terhadap *race condition* **Token Rotation**).
   - Sesi SiPakar otomatis ikut *expired* seketika apabila server OIDC menolak refresh (`HTTP 400`/`401`, mis. `invalid_grant`) atau ketika pengecekan berkala `GET /oauth/v2/userinfo` (tiap `300` detik / 5 menit) mengembalikan `401`/`403` dan refresh ikut ditolak.
2. **Penanganan Gangguan Jaringan Server OIDC — Opsi 1 (*Toleran Gangguan Singkat, Fail-Closed Saat Token Lewat Batas*)**:
   - Jika cek berkala `userinfo` gagal karena *timeout* / koneksi / `HTTP 5xx` sementara `access_token` masih dalam masa berlaku, pengguna tetap dapat bekerja (dicatat *warning* di log).
   - Namun jika `access_token` sudah benar-benar melewati batas waktu dan refresh gagal, sesi diakhiri.
3. **Penghapusan *"Ingat saya"* pada Tab Login SIMRS (SSO)**:
   - Checkbox *"Ingat saya di perangkat ini"* dihapus dari Tab Login SIMRS SSO pada [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) dan `SimrsSsoController::login()` selalu memanggil `Auth::login($user, false)` ketika sinkronisasi sesi OIDC aktif.
   - Tab **Akun Lokal SIPAKAR** tetap mendukung *"Ingat saya"* seperti semula.

---

## 2. Solusi Anti-Hilang Data & Notifikasi Saat Sesi OIDC Habis di Tengah Kirim Data (`POST`)

Apabila penanganan sesi habis hanya dilakukan di backend dengan redirect ke `/login`, pesan peringatan memang tampil — tetapi **seluruh teks panjang yang sudah diketik user di form akan langsung hilang terhapus oleh perpindahan halaman**.

Oleh karena itu, diusulkan arsitektur **2 Lapis Proteksi** (bekerja otomatis di seluruh halaman `<x-app-layout>` tanpa perlu mengubah satu per satu form yang sudah ada):

### Lapis 1 — *Pre-Submit Session Guard* + Modal Notifikasi & Re-Login Cepat di Tempat (Rekomendasi Utama)

1. **Endpoint Status Sesi Ringan (`GET /auth/oidc/session-status`)**:
   - Dilewatkan melalui `VerifySimrsOidcSession`.
   - Jika sesi masih valid (atau baru saja sukses di-refresh otomatis): mengembalikan `200 OK` JSON `{ "authenticated": true, "csrf_token": "<token_terbaru>" }`.
   - Jika sesi OIDC sudah *expired* / *revoked* (atau sesi Laravel ikut habis karena idle > 120 menit): mengembalikan `401 Unauthorized` JSON `{ "authenticated": false, "code": "OIDC_SESSION_EXPIRED", "message": "...", "csrf_token": "<token_baru_untuk_relogin>", "login_url": "/login" }`.
2. **Intersepsi Otomatis Sebelum Form Mutasi Dikirim** (komponen global `<x-oidc-session-guard />` di [layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php), khusus aktif saat `session('simrs_oidc_authenticated') === true`):
   - Setiap kali user menekan tombol submit pada form `POST` / `PUT` / `PATCH` / `DELETE` (kecuali form `/logout`), guard memeriksa `GET /auth/oidc/session-status` terlebih dahulu sebelum browser berpindah halaman.
   - **Bila sesi masih aktif (`200 OK`)**: guard memperbarui `<input name="_token">` dengan `csrf_token` terbaru (sekaligus mencegah `419 Page Expired`) lalu melanjutkan pengiriman form secara normal (tetap mempertahankan nilai tombol submitter serta `<input type="file">`).
   - **Bila sesi OIDC sudah habis (`401`)**:
     - Pengiriman form **ditahan (`preventDefault`)** → **halaman tidak reload dan seluruh teks panjang maupun file yang sudah dipilih user TETAP UTUH di layar!**
     - Muncul **Modal Notifikasi Tegas** di atas halaman:
       > **⚠️ Sesi SSO SIMRS Anda Telah Berakhir — Data Belum Tersimpan**
       > *"Sesi login SSO SIMRS Anda telah habis sebelum data dikirim, sehingga data Anda **belum tersimpan**. Teks yang sudah Anda ketik masih aman di halaman ini."*
     - Di dalam modal tersedia **2 pilihan bagi user**:
       1. **🔐 Perbarui Sesi (Re-Login Cepat di Modal Ini)** *(melalui `POST /auth/oidc/reauthenticate`)*:
          - Menampilkan username/NIP akun yang sedang aktif (*read-only*) + input kata sandi SIGITA SEHATI.
          - Backend memverifikasi ulang penuh ke server OIDC SIMRS (`SimrsOidcService::authenticate()`), mengecek `is_active`, menyimpan `access_token` & `refresh_token` baru, dan **memastikan akun yang login ulang adalah user yang sama** (jika ternyata berbeda akun, arahkan ke dashboard baru agar tidak terjadi salah kirim lintas unit).
          - Begitu berhasil: `<meta name="csrf-token">` dan seluruh `<input name="_token">` di halaman diperbarui otomatis, modal tertutup, dan pengiriman form yang tertunda **langsung dilanjutkan (atau siap diklik Simpan ulang) tanpa kehilangan satu huruf pun!**
       2. **Tutup Modal (Salin Data Dulu) / Ke Halaman Login**:
          - User bebas menutup modal sementara untuk menyalin (*copy*) ketikan panjangnya, atau langsung berpindah ke `/login`.
3. **Deteksi Dini Saat Kembali ke Tab (`visibilitychange`)**:
   - Ketika pengguna meninggalkan tab cukup lama lalu kembali membuka tab SiPakar, guard melakukan cek ringan `GET /auth/oidc/session-status`; jika sesi sudah berakhir, modal peringatan tampil lebih awal *sebelum* pengguna terlanjur mengetik lebih banyak.

### Lapis 2 — Jaring Pengaman Backend (*Fallback* Direct `POST` & AJAX)

Jika suatu pengiriman data tetap langsung menyentuh server dalam keadaan sesi OIDC habis (mis. JavaScript dimatikan, sesi habis tepat di milidetik submit, atau request AJAX/fetch langsung):
- **Request Form Web Mutasi (`POST` / `PUT` / `PATCH` / `DELETE`, non-AJAX)**:
  - `VerifySimrsOidcSession` melogout sesi dan me-redirect ke `/login` dengan banner error **khusus dan eksplisit**:
    > **"Sesi SSO SIMRS Anda telah berakhir saat mengirim data. Perubahan yang baru saja Anda kirim TIDAK TERSIMPAN. Silakan login kembali dan kirim ulang data Anda."**
- **Request Navigasi Biasa (`GET` / `HEAD`)**:
  - Redirect ke `/login` dengan pesan:
    > **"Sesi SSO SIMRS Anda telah berakhir. Silakan masuk kembali untuk melanjutkan."**
- **Request AJAX / JSON (`expectsJson()` / `ajax()`)**:
  - Mengembalikan `HTTP 401` JSON terstruktur (`code: "OIDC_SESSION_EXPIRED"`, `message`, `redirect`, `csrf_token`), sehingga tidak merusak parser JSON frontend dan dapat ikut memicu modal notifikasi bila berasal dari `fetch`/`axios`.

---

## 3. Alur Validasi Lengkap

```mermaid
flowchart TD
    A["User Klik Submit Form (POST/PUT/PATCH/DELETE)"] --> B["Lapis 1: Pre-Submit Guard panggil GET /auth/oidc/session-status"]
    B --> C{"Middleware VerifySimrsOidcSession"}
    C --> D{"Token habis / hampir habis? (now &gt;= expires_at - 60d)"}
    D -- Ya --> E["Cache::lock per session_id + Refresh Token Rotation"]
    E -- "200 Refreshed" --> F["200 OK + CSRF Token Baru"]
    E -- "400 / 401 Expired / Revoked" --> G["Logout Lokal + 401 OIDC_SESSION_EXPIRED + CSRF Baru"]
    E -- "Timeout / 5xx &amp; Token Sudah Lewat Batas" --> G
    D -- Tidak --> H{"Interval userinfo &gt;= 5 menit?"}
    H -- Tidak --> F
    H -- Ya --> I["GET /oauth/v2/userinfo (timeout 3d)"]
    I -- "200 Valid" --> F
    I -- "401 Unauthorized" --> E
    I -- "Timeout / 5xx (Opsi 1 Toleran)" --> F
    F --> J["Guard perbarui _token &amp; kirim form normal (Data Tersimpan)"]
    G --> K["Form DITAHAN di Layar — Ketikan Tetap Utuh!"]
    K --> L["Tampil Modal: Sesi Habis, Data Belum Tersimpan"]
    L --> M{"Pilihan User di Modal"}
    M -- "Re-Login Cepat (Password SIMRS)" --> N["POST /auth/oidc/reauthenticate -&gt; Token OIDC &amp; CSRF Baru"]
    N --> J
    M -- "Salin Teks / Ke Halaman Login" --> O["User Salin Data atau Buka /login"]
```

---

## 4. Rincian Perubahan Berkas

| Berkas | Aksi | Perubahan |
|---|---|---|
| [config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php) | Ubah | Tambah `sync_session`, `auto_refresh_session`, `session_check_interval` (300d), `session_check_timeout` (3d), `refresh_leeway_seconds` (60d), `fail_closed_on_unreachable` (`false`) |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Ubah | Dokumentasikan seluruh variabel baru `SIMRS_OIDC_*` |
| [SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php) | Ubah | Tambah `verifyAccessToken()` & `refreshTokenWithStatus()` (membedakan `valid/refreshed` vs `unauthorized/expired` vs `unreachable`) + proteksi `Cache::lock` anti-*race-condition* Token Rotation (method lama tetap backward-compatible) |
| [SimrsSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php) | Ubah | Set `simrs_oidc_authenticated`, `simrs_last_verified_at`, abaikan `remember` saat `sync_session` aktif, tambah endpoint `sessionStatus()` (`GET /auth/oidc/session-status`) dan `reauthenticate()` (`POST /auth/oidc/reauthenticate`) |
| `app/Http/Middleware/VerifySimrsOidcSession.php` | Baru | Middleware sinkronisasi sesi OIDC pada grup `web`, menangani auto-refresh, cek berkala `userinfo`, dan fallback respons Web (`GET` vs `POST` tidak tersimpan) serta JSON `401` |
| [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) | Ubah | Daftarkan `VerifySimrsOidcSession` pada grup middleware `web` setelah `CheckUserActive` |
| [routes/auth.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/auth.php) | Ubah | Daftarkan route `GET auth/oidc/session-status` dan `POST auth/oidc/reauthenticate` (rate-limited) |
| [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) | Ubah | Tambah banner alert `session('error')` yang jelas; hapus checkbox *"Ingat saya"* dari Tab SIMRS SSO (tetap ada di Tab Akun Lokal) |
| `resources/views/components/oidc-session-guard.blade.php` | Baru | Komponen *Pre-Submit Session Guard* + Modal Notifikasi *"Sesi Habis — Data Belum Tersimpan"* + form Re-Login Cepat di tempat *(khusus aktif untuk sesi OIDC)* |
| [layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php) | Ubah | Sisipkan `<x-oidc-session-guard />` satu kali di layout utama agar melindungi seluruh form di semua modul (RBA, RKBMD, Manajemen Risiko, Master Data, dll.) |
| `tests/Feature/Auth/SimrsOidcSessionSyncTest.php` | Baru | Suite pengujian lengkap: token aktif, auto-refresh + rotasi token, refresh ditolak `400`/`401`, revocation `userinfo` `401`, gangguan jaringan Opsi 1 (toleran vs habis batas waktu), pesan khusus direct `POST` data tidak tersimpan, `GET /auth/oidc/session-status`, `POST /auth/oidc/reauthenticate` (sukses, password salah, proteksi lintas user), `401` JSON AJAX, akun lokal tetap aman, dan kill-switch `sync_session=false` |

---

## 5. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter=Simrs` (`SimrsSsoTest` + `SimrsOidcSessionSyncTest`).
2. Jalankan pengujian regresi penuh: `php -d memory_limit=512M vendor/bin/phpunit`.
3. Jalankan kompilasi aset frontend `npm run build` untuk memastikan seluruh kelas Tailwind pada [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) dan `oidc-session-guard.blade.php` terkompilasi rapi.

---

## 6. Konfirmasi Singkat Sebelum Eksekusi

> [!IMPORTANT]
> Terkait usulan proteksi saat kirim data (`POST`), silakan konfirmasi pilihan Anda sebelum saya mulai eksekusi:
> - **Paket Lengkap *(Rekomendasi)***: **Lapis 1** (*Pre-Submit Guard* + Modal Notifikasi *"Sesi Habis — Data Belum Tersimpan"* + **Re-Login Cepat langsung di modal** agar ketikan panjang bisa langsung tersimpan tanpa hilang) + **Lapis 2** (Fallback backend pesan tegas di `/login` & JSON `401`).
> - **Paket Notifikasi Saja**: **Lapis 1** (*Pre-Submit Guard* + Modal Notifikasi agar user bisa menyalin ketikan sebelum ke `/login`, *tanpa* form re-login di dalam modal) + **Lapis 2** (Fallback backend).
>
> Jika **Paket Lengkap** sudah sesuai, silakan klik **Proceed** atau balas **"lanjutkan"** agar saya mulai mengeksekusinya.
