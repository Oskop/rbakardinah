# Walkthrough: Sinkronisasi Masa Berlaku Sesi SiPakar dengan Server OIDC SIMRS & Proteksi Anti-Hilang Data (Paket Lengkap)

Implementasi sinkronisasi masa berlaku sesi SiPakar terhadap server **OIDC SIMRS (SIGITA SEHATI)** beserta arsitektur 2 lapis **Proteksi Anti-Hilang Data** saat pengiriman form telah selesai dikerjakan dan diverifikasi 100% sesuai rencana final pada [20261223161335_implementation_plan_Sinkronisasi_Masa_Berlaku_Sesi_SiPakar_Dengan_OIDC_SIMRS.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/documentation/20261223161335_implementation_plan_Sinkronisasi_Masa_Berlaku_Sesi_SiPakar_Dengan_OIDC_SIMRS.md).

---

## 1. Ringkasan Perubahan yang Diimplementasikan

### A. Konfigurasi Kebijakan Sesi OIDC
- **[config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php)** & **[.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example)**:
  - Menambahkan pengaturan `sync_session` (`SIMRS_OIDC_SYNC_SESSION=true`), `auto_refresh_session` (`SIMRS_OIDC_AUTO_REFRESH_SESSION=true`), `session_check_interval` (`300` detik / 5 menit), `session_check_timeout` (`3` detik), `refresh_leeway_seconds` (`60` detik), dan `fail_closed_on_unreachable` (`false`, sesuai Opsi 1).

### B. Peningkatan Servis OIDC & Proteksi *Token Rotation*
- **[SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php)**:
  - Menambahkan `verifyAccessToken()` untuk memverifikasi status token aktif ke `GET /oauth/v2/userinfo` dengan klasifikasi status tegas: `'valid'`, `'unauthorized'` (`401`/`403`), atau `'unreachable'` (timeout/`5xx`).
  - Menambahkan `refreshTokenWithStatus()` yang membedakan `'refreshed'` (`2xx`), `'expired'` (`400`/`401`/`403`), dan `'unreachable'` (timeout/`5xx`), serta menjaga kompatibilitas penuh `refreshToken()` lama.
  - Menambahkan `rotateSessionTokenSafely()` menggunakan `Cache::lock("simrs_oidc_refresh:{$sessionId}", 10)` dan cache hasil rotasi singkat (`30` detik) agar beberapa request paralel tidak memicu *false logout* saat server OIDC menerapkan **Token Rotation**.

### C. Middleware Sinkronisasi Sesi & Backend Fallback (Lapis 2)
- **[VerifySimrsOidcSession.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Middleware/VerifySimrsOidcSession.php)** & **[bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php)**:
  - Terdaftar pada grup `web` tepat setelah `CheckUserActive`; hanya aktif bagi sesi yang masuk via SIMRS OIDC (`simrs_oidc_authenticated === true`) sehingga akun lokal tidak terpengaruh sama sekali.
  - **Opsi A**: Otomatis me-refresh token ketika memasuki jendela *leeway* (`60` detik sebelum `expires_at`) dan memeriksa revocation dini ke `/oauth/v2/userinfo` setiap `300` detik. Bila refresh ditolak (`400`/`401`) atau revocation tidak dapat dipulihkan, sesi lokal langsung di-logout & di-invalidate.
  - **Opsi 1**: Jika server OIDC sementara *unreachable* saat cek berkala sementara `access_token` masih dalam masa berlaku, sesi tetap ditoleransi (dengan *backoff* retry 30 detik + log warning); namun bila `access_token` sudah benar-benar lewat batas waktu dan refresh gagal, sesi diakhiri secara tegas.
  - **Fallback Lapis 2**:
    - Request `POST`/`PUT`/`PATCH`/`DELETE` non-AJAX yang tetap menyentuh server saat sesi expired diarahkan ke `/login` dengan banner flash error tegas bahwa **perubahan yang dikirim TIDAK TERSIMPAN**.
    - Request navigasi `GET` diarahkan ke `/login` dengan pemberitahuan sesi berakhir.
    - Request AJAX/JSON mengembalikan `HTTP 401` JSON dengan `code: "OIDC_SESSION_EXPIRED"`, `csrf_token` baru, dan `login_url`.

### D. Endpoint Status Sesi, Re-Autentikasi Cepat & Penghapusan *"Ingat Saya"* Tab SIMRS
- **[SimrsSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php)** & **[routes/auth.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/auth.php)**:
  - `login()` kini menandai `simrs_oidc_authenticated`, `simrs_last_verified_at`, dan `simrs_login_username` pada sesi pasca-regenerasi serta menonaktifkan cookie `remember` lokal ketika `sync_session` aktif.
  - Menambahkan `GET /auth/oidc/session-status` (`auth.oidc.session-status`) dan `POST /auth/oidc/reauthenticate` (`auth.oidc.reauthenticate`, `throttle:10,1`) dengan validasi kesesuaian akun (`expected_user_id` → `same_user`) agar form tidak pernah terkirim lintas pengguna.
- **[login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php)**:
  - Menambahkan banner peringatan untuk `session('error')` di bagian atas form login.
  - Menghapus checkbox *"Ingat saya di perangkat ini"* (`#remember_simrs`) dari Tab SIMRS SSO (tetap tersedia di Tab Akun Lokal SIPAKAR).

### E. Komponen Global *Pre-Submit Session Guard* & Modal Re-Login Cepat (Lapis 1)
- **[oidc-session-guard.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/oidc-session-guard.blade.php)** & **[layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php)**:
  - Dirender secara otomatis di seluruh halaman terautentikasi khusus untuk sesi OIDC.
  - Memasang listener `submit` pada fase *bubble* (tetap menghormati dialog `onsubmit="return confirm(...)"` dan `@submit.prevent` Alpine) untuk setiap form mutasi (`POST`/`PUT`/`PATCH`/`DELETE`, kecuali `/logout`).
  - Sebelum form berpindah halaman, guard memanggil `GET /auth/oidc/session-status`:
    - Jika masih aktif (`200 OK`): memperbarui CSRF token dan melanjutkan pengiriman form secara normal sambil menjaga nilai tombol *submitter* dan berkas `<input type="file">`.
    - Jika sesi habis (`401`): menahan pengiriman form agar seluruh teks panjang & file tetap utuh di layar, lalu menampilkan **Modal Peringatan (*Sesi SSO SIMRS Telah Berakhir — Data Belum Tersimpan*)** berisi form **Re-Login Cepat** langsung di modal (plus tombol *"Tutup (Salin Data Dulu)"* dan *"Ke Halaman Login"*). Setelah re-login berhasil, CSRF token seluruh DOM diperbarui otomatis dan pengiriman form yang tertunda langsung dilanjutkan.
  - Dilengkapi pengecekan pasif saat kembali ke tab (`visibilitychange` dengan jeda minimal 60 detik) serta interceptor respons `401 OIDC_SESSION_EXPIRED` pada `window.axios`.

---

## 2. Hasil Pengujian & Verifikasi

| Jenis Verifikasi | Perintah | Hasil |
|---|---|---|
| Kompilasi aset frontend (Vite + Tailwind) | `npm run build` | **PASS** (`vite v7.3.1`, `app-CYrgfGJG.css` `111.04 kB`, `app-CBbTb_k3.js` `83.04 kB`, waktu `5.02s`) |
| Pengujian terfokus SSO & Sinkronisasi Sesi OIDC | `php artisan test --filter=Simrs` | **PASS** — `24 passed (157 assertions)` dalam `33.14s` (12 pengujian baru di [SimrsOidcSessionSyncTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Auth/SimrsOidcSessionSyncTest.php) + 12 pengujian eksisting di [SimrsSsoTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Auth/SimrsSsoTest.php)) |
| Pengujian regresi penuh aplikasi | `php -d memory_limit=512M vendor/bin/phpunit` | **PASS** — `OK (355 tests, 2149 assertions)` dalam `01:26.242` (`Memory: 148.00 MB`) |

---

## 3. Catatan Konfigurasi Produksi

1. Secara default seluruh opsi baru sudah aktif dengan nilai aman (`SIMRS_OIDC_SYNC_SESSION=true`, `SIMRS_OIDC_AUTO_REFRESH_SESSION=true`, `SIMRS_OIDC_SESSION_CHECK_INTERVAL=300`, `SIMRS_OIDC_SESSION_CHECK_TIMEOUT=3`, `SIMRS_OIDC_REFRESH_LEEWAY=60`, `SIMRS_OIDC_FAIL_CLOSED=false`). Anda dapat menyalin baris `SIMRS_OIDC_*` dari [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) ke `.env` server bila ingin menyesuaikan interval atau mematikan sinkronisasi secara darurat (`SIMRS_OIDC_SYNC_SESSION=false`).
2. Jalankan `php artisan config:clear` dan `php artisan route:clear` setelah deploy di server agar konfigurasi dan rute baru (`auth/oidc/session-status` & `auth/oidc/reauthenticate`) aktif.
