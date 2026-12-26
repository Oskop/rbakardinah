# Walkthrough: Modul OIDC Baru (Authentik *Authorization Code Flow*) Terpisah dari Modul OIDC Lama

Implementasi **Modul OIDC Baru (Authentik *Authorization Code Flow*)** telah selesai dikerjakan dan diverifikasi 100% sesuai rencana final pada [20261226082251_implementation_plan_Modul_OIDC_Baru_Authentik_Authorization_Code_Flow.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/documentation/20261226082251_implementation_plan_Modul_OIDC_Baru_Authentik_Authorization_Code_Flow.md). Seluruh berkas **Modul OIDC Lama** (`config/simrs_oidc.php`, `SimrsOidcService`, `SimrsSsoController`, `VerifySimrsOidcSession`, `<x-oidc-session-guard />`) tetap **100% utuh tanpa modifikasi**, sehingga Anda dapat mengaktifkan keduanya berdampingan, melakukan cutover penuh, atau rollback ke OIDC lama kapan saja cukup dari `.env`.

---

## 1. Ringkasan Perubahan yang Diimplementasikan

### A. Konfigurasi Terpisah & Pengamanan Reverse Proxy (`TrustProxies` + HTTPS)
- **[config/authentik_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/authentik_oidc.php)** & **[.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example)**:
  - Menambahkan seluruh konfigurasi independen modul Authentik (`AUTHENTIK_OIDC_ENABLED=false` default aman, `AUTHENTIK_OIDC_CLIENT_ID`, `AUTHENTIK_OIDC_CLIENT_SECRET`, endpoint authorize/token/userinfo/end-session, `AUTHENTIK_OIDC_AUTO_PROVISION=true`, kebijakan sinkronisasi sesi, serta `AUTHENTIK_OIDC_SLO_ENABLED=false`).
- **[config/trustedproxy.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/trustedproxy.php)** & **[ForceTrustedProxyHttps.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Middleware/ForceTrustedProxyHttps.php)**:
  - Mendaftarkan proxy tepercaya dari `TRUSTED_PROXIES` (default `172.16.61.222`) untuk `Illuminate\Http\Middleware\TrustProxies` bawaan Laravel 12 (aman terhadap `php artisan config:cache`).
  - `ForceTrustedProxyHttps` (di-prepend pada grup `web` di [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php)) hanya memaksa `URL::forceScheme('https')` bila `$request->isSecure()` terverifikasi oleh `TrustProxies`, sehingga `url('/auth/authentik/callback')` cocok STRICT dengan `https://sipakar.rsudkardinah.my.id/auth/authentik/callback` pada akses publik sekaligus kebal terhadap pemalsuan header `X-Forwarded-Proto` / `X-Forwarded-Host` dari klien LAN.

### B. Servis, Controller & Rute Authorization Code Flow Authentik
- **[AuthentikOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Authentik/AuthentikOidcService.php)**:
  - Mengimplementasikan `buildAuthorizationUrl()`, `exchangeCodeForTokens()`, `fetchUserInfo()`, `parseJwtPayload()`, dan sanitasi defensif `sanitizeClaims()` (menghapus `password_hash`, `password`, `secret`, `client_secret`).
  - `syncUser()` menerapkan pencarian bertingkat kompatibel penuh dengan user OIDC lama (`simrs_sub` → `LOWER(nip) = username` → `LOWER(nip) = nip` → `LOWER(email)`), mendukung **Opsi A** (*JIT Provisioning* default `true`, dapat dimatikan via `.env`), menjaga `users.auth_provider = 'simrs_oidc'` tanpa migrasi ENUM berisiko, menyimpan `oidc_source = 'authentik_oidc'` serta klaim `simrs:pegawai` ke `users.simrs_metadata`, dan **tidak pernah menimpa** `role`, `unit_id`, `sub_unit_id`, `can_propose`, `can_manage_risk`, maupun `menu_permissions` SiPakar.
  - Menyediakan `verifyAccessToken()`, `refreshTokenWithStatus()`, dan `rotateSessionTokenSafely()` dengan kunci cache & sesi terisolasi (`authentik_oidc_*`).
- **[AuthentikSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/AuthentikSsoController.php)** & **[routes/auth.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/auth.php)**:
  - `GET /auth/authentik/redirect` (`authentik.redirect`): menghasilkan anti-CSRF `state` (40 karakter), mendukung mode normal maupun `?popup=1` untuk re-autentikasi tanpa pindah halaman.
  - `GET /auth/authentik/callback` (`authentik.callback`): validasi `state` satu kali pakai via `hash_equals()`, tukar `code` → token → UserInfo, cek `$user->is_active`, regenerasi sesi, bersihkan marker sesi OIDC lama agar tak bentrok, simpan `authentik_claims`, dan redirect sesuai role (`redirect()->intended(...)`) atau kirim `postMessage` saat mode popup.
  - `GET /auth/authentik/session-status` (`authentik.session-status`): endpoint ringan untuk *Pre-Submit Session Guard*.
- **[AuthenticatedSessionController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/AuthenticatedSessionController.php)**:
  - Tetap mempertahankan SLO OIDC lama (`revokeToken`), ditambah dukungan opsional redirect SLO ke `end_session_url` Authentik apabila `AUTHENTIK_OIDC_SLO_ENABLED=true`.

### C. Sinkronisasi Sesi Authentik, Halaman Login & Proteksi Anti-Hilang Data (Opsi 1)
- **[VerifyAuthentikOidcSession.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Middleware/VerifyAuthentikOidcSession.php)**:
  - Terdaftar pada grup `web` di [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) dan hanya aktif untuk sesi `authentik_oidc_authenticated === true`.
  - Menerapkan auto-refresh `refresh_token`, cek berkala `/application/o/userinfo/`, toleransi gangguan jaringan sementara sebelum token habis (*backoff* 30 detik), serta Backend Fallback (`HTTP 401` JSON `AUTHENTIK_SESSION_EXPIRED` untuk AJAX dan banner tegas *"TIDAK TERSIMPAN"* di `/login` untuk direct `POST`/`PUT`/`PATCH`/`DELETE`).
- **[login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php)**:
  - Mendukung penuh 3 mode switch via `.env`: berdampingan (*Authentik* + form ROPC lama saat keduanya `true`), cutover penuh (*Authentik* + Akun Lokal saat `SIMRS_OIDC_ENABLED=false`), dan rollback penuh ke OIDC lama saat `AUTHENTIK_OIDC_ENABLED=false`.
- **[authentik-session-guard.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/components/authentik-session-guard.blade.php)**, **[authentik-popup-callback.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/authentik-popup-callback.blade.php)**, & **[layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php)**:
  - Memproteksi seluruh form mutasi untuk sesi Authentik: menahan submit bila sesi habis agar ketikan panjang & `<input type="file">` tetap utuh, menampilkan modal peringatan + tombol **Perbarui Sesi via Authentik** (popup dengan validasi `event.origin === window.location.origin` & cek `same_user`), menyinkronkan CSRF token baru, dan melanjutkan pengiriman form secara native.

---

## 2. Hasil Pengujian & Verifikasi

| Jenis Verifikasi | Perintah | Hasil |
|---|---|---|
| Kompilasi aset frontend (Bun + Vite) | `bun run build` | **PASS** (`vite v7.3.1`, `app-Bs1iZIVc.css` `111.18 kB`, `app-CBbTb_k3.js` `83.04 kB`, selesai `4.57s`) |
| Pengujian terfokus Modul Authentik OIDC | `php artisan test --filter=Authentik` | **PASS** — `11 passed (123 assertions)` dalam `2.78s` ([AuthentikOidcTest.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/tests/Feature/Auth/AuthentikOidcTest.php)) |
| Pengujian regresi Modul OIDC Lama (`Simrs`) | `php artisan test --filter=Simrs` | **PASS** — `25 passed (168 assertions)` dalam `34.26s` |
| Pengujian regresi penuh aplikasi | `php -d memory_limit=512M vendor/bin/phpunit` | **PASS** — `OK (366 tests, 2272 assertions)` dalam `01:29.607` (`Memory: 150.00 MB`) |

---

## 3. Panduan Aktivasi & Switch di Server Produksi (`172.16.61.249:8099`)

1. Tambahkan konfigurasi di `.env` server (lengkapi `AUTHENTIK_OIDC_CLIENT_SECRET` dari `/home/pde/authentik-app/data/sipakar-oidc-creds.env`):
   ```env
   TRUSTED_PROXIES=172.16.61.222

   # Mode transisi/staging (keduanya aktif berdampingan)
   AUTHENTIK_OIDC_ENABLED=true
   SIMRS_OIDC_ENABLED=true

   AUTHENTIK_OIDC_CLIENT_ID=sipakar-oidc
   AUTHENTIK_OIDC_CLIENT_SECRET=<isi_secret_dari_tim_pde>
   AUTHENTIK_OIDC_AUTHORIZE_URL=https://auth.rsudkardinah.my.id/application/o/authorize/
   AUTHENTIK_OIDC_TOKEN_URL=https://auth.rsudkardinah.my.id/application/o/token/
   AUTHENTIK_OIDC_USERINFO_URL=https://auth.rsudkardinah.my.id/application/o/userinfo/
   AUTHENTIK_OIDC_END_SESSION_URL=https://auth.rsudkardinah.my.id/application/o/sipakar-oidc/end-session/
   AUTHENTIK_OIDC_SCOPES="openid profile email simrs:pegawai"
   AUTHENTIK_OIDC_AUTO_PROVISION=true
   AUTHENTIK_OIDC_SYNC_SESSION=true
   ```
   *(Pastikan `SESSION_DOMAIN=null`, `SESSION_SAME_SITE=lax`, dan `SESSION_SECURE_COOKIE` dikosongkan agar cookie state & sesi berjalan baik di HTTP LAN maupun HTTPS publik.)*
2. Jalankan pembersihan cache setelah update `.env`:
   ```bash
   php artisan config:clear
   php artisan route:clear
   ```
3. **Cutover penuh** (setelah uji staging sukses): set `SIMRS_OIDC_ENABLED=false` & `AUTHENTIK_OIDC_ENABLED=true`.
4. **Rollback instan ke OIDC lama** (bila diperlukan): set `AUTHENTIK_OIDC_ENABLED=false` & `SIMRS_OIDC_ENABLED=true` lalu `php artisan config:clear`.
