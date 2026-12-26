# Rencana Implementasi (Final): Modul OIDC Baru (Authentik *Authorization Code Flow*) Terpisah dari Modul OIDC Lama

Dokumen ini merupakan rencana implementasi **final** sesuai seluruh keputusan review Anda untuk membangun **Modul OIDC Baru (Authentik OIDC)** berdasarkan [DOKUMENTASI-SSO-SIPAKAR-AUTHENTIK-v1.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/DOKUMENTASI-SSO-SIPAKAR-AUTHENTIK-v1.md) secara **terpisah penuh dan decoupled** dari **Modul OIDC Lama (`SIMRS OIDC ROPC`)**, sehingga perpindahan (*cutover* / *rollback*) antar modul dapat dilakukan instan cukup melalui `.env`.

---

## 1. Keputusan Final Terkonfirmasi

1. **User Baru dari Authentik (`AUTHENTIK_OIDC_AUTO_PROVISION`) — Opsi A (`default: true`)**:
   - Pegawai baru yang belum ada di tabel `users` SiPakar otomatis dibuatkan akun (*JIT Provisioning*) dengan `role = config('authentik_oidc.default_role', 'Operator')`, `unit_id = null`, `is_active = true`, `auth_provider = 'simrs_oidc'`, dan metadata lengkap `simrs:pegawai` (tanpa `password_hash`).
   - Tetap dapat dimatikan kapan saja via `.env` (`AUTHENTIK_OIDC_AUTO_PROVISION=false`).
2. **Sinkronisasi Sesi & Proteksi Anti-Hilang Data — Opsi 1 (Aktif, Konsisten dengan OIDC Lama)**:
   - Menerapkan middleware terpisah **`VerifyAuthentikOidcSession`** (auto-refresh `refresh_token` 7 hari terproteksi `Cache::lock` Token Rotation + cek berkala `/application/o/userinfo/` tiap 5 menit + toleran gangguan jaringan singkat Opsi 1 selama `access_token` belum habis; bisa dimatikan via `AUTHENTIK_OIDC_SYNC_SESSION=false`).
   - Menerapkan **Pre-Submit Session Guard** + **Modal Notifikasi (*Sesi Habis — Data Belum Tersimpan*)** dengan tombol **Re-Login Cepat via Popup Authentik** (`GET /auth/authentik/redirect?popup=1` → Turnstile + MFA TOTP tetap terjaga → `postMessage` + validasi `same_user` → update CSRF token & lanjutkan submit form tanpa kehilangan teks maupun berkas `<input type="file">`), plus **Backend Fallback** (pesan eksplisit *"TIDAK TERSIMPAN"* di `/login` untuk direct `POST`, dan `HTTP 401` JSON untuk AJAX).
3. **Tampilan Halaman `/login` Saat Kedua Modul Aktif Bersamaan**:
   - Saat `AUTHENTIK_OIDC_ENABLED=true` dan `SIMRS_OIDC_ENABLED=true` (masa transisi / cadangan LAN): Tab **Pegawai SIMRS (SSO)** menampilkan tombol utama **"🔐 Masuk dengan SSO Authentik (RSUD Kardinah)"** di bagian atas sekaligus tetap menyediakan form ROPC lama di bawahnya (dengan pemisah *"atau login langsung via SIGITA SEHATI (LAN)"*).
   - Saat cutover penuh (`AUTHENTIK_OIDC_ENABLED=true`, `SIMRS_OIDC_ENABLED=false`): Tab **Pegawai SIMRS (SSO)** otomatis hanya menampilkan tombol **"🔐 Masuk dengan SSO Authentik"** (form ROPC lama hilang), sementara Tab **Akun Lokal SIPAKAR** tetap berjalan normal.
   - Saat rollback (`AUTHENTIK_OIDC_ENABLED=false`, `SIMRS_OIDC_ENABLED=true`): Kembali identik 100% seperti kondisi OIDC lama.
4. **Kompilasi Aset Frontend**: Menggunakan **`bun run build`** (bukan `npm`).

---

## 2. Pemisahan & Matriks Switch Dua Modul OIDC

| Aspek | Modul OIDC Lama (*Tetap Utuh*) | Modul OIDC Baru (*Authentik OIDC*) |
|---|---|---|
| **Flow Autentikasi** | ROPC (`grant_type=password`) ke `172.16.61.111:8080` | **Authorization Code Flow** ke `https://auth.rsudkardinah.my.id` |
| **Config & Toggle** | [config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php) (`SIMRS_OIDC_ENABLED`) | `config/authentik_oidc.php` (`AUTHENTIK_OIDC_ENABLED`) |
| **Service** | `App\Services\Auth\Oidc\SimrsOidcService` | `App\Services\Auth\Authentik\AuthentikOidcService` |
| **Controller** | `App\Http\Controllers\Auth\SimrsSsoController` | `App\Http\Controllers\Auth\AuthentikSsoController` |
| **Routes** | `POST /login/sso`, `/auth/oidc/*` | `GET /auth/authentik/redirect`, `GET /auth/authentik/callback`, `GET /auth/authentik/session-status` |
| **Middleware Sesi** | `VerifySimrsOidcSession` *(hanya untuk `simrs_oidc_authenticated`)* | `VerifyAuthentikOidcSession` *(hanya untuk `authentik_oidc_authenticated`)* |
| **Session Guard UI** | `<x-oidc-session-guard />` | `<x-authentik-session-guard />` + `authentik-popup-callback.blade.php` |
| **Kompatibilitas DB** | `users.auth_provider = 'simrs_oidc'` | Tetap `users.auth_provider = 'simrs_oidc'` *(+ `simrs_metadata.oidc_source = 'authentik_oidc'`)* — tanpa ALTER ENUM MySQL, filter Manajemen User & Org Chart tetap 100% konsisten |

```mermaid
flowchart TD
    L["Halaman /login atau Tile Authentik"] --> M{"Toggle .env"}
    M -- "AUTHENTIK_OIDC_ENABLED=true" --> A1["GET /auth/authentik/redirect"]
    A1 --> A2["Authentik Authorize (Turnstile + MFA TOTP)"]
    A2 --> A3["GET /auth/authentik/callback?code=...&amp;state=..."]
    A3 --> A4["AuthentikOidcService: Tukar Code -&gt; Token + UserInfo (simrs:pegawai)"]
    A4 --> A5["Sync User (simrs_sub -&gt; nip/username -&gt; nip -&gt; email) &amp; Pertahankan Role/Unit"]
    A5 --> A6["Session authentik_oidc_authenticated=true -&gt; Dashboard Role"]
    M -- "SIMRS_OIDC_ENABLED=true (Cadangan LAN)" --> S1["POST /login/sso (Form SIGITA SEHATI)"]
    S1 --> S2["SimrsOidcService (ROPC 172.16.61.111:8080)"]
    S2 --> S3["Session simrs_oidc_authenticated=true -&gt; Dashboard Role"]
    M -- "Selalu Tersedia" --> K1["POST /login (Akun Lokal SIPAKAR)"]
```

---

## 3. Spesifikasi Teknis Detail

### A. Konfigurasi `config/authentik_oidc.php`, `config/trustedproxy.php` & `.env.example`
1. **`config/authentik_oidc.php` (Baru)**:
   - `enabled` (`AUTHENTIK_OIDC_ENABLED=false` default aman sampai kredensial diisi di `.env` server)
   - `client_id` (`sipakar-oidc`), `client_secret`, `authorize_url` (`https://auth.rsudkardinah.my.id/application/o/authorize/`), `token_url` (`https://auth.rsudkardinah.my.id/application/o/token/`), `userinfo_url` (`https://auth.rsudkardinah.my.id/application/o/userinfo/`), `end_session_url` (`https://auth.rsudkardinah.my.id/application/o/sipakar-oidc/end-session/`), `scopes` (`openid profile email simrs:pegawai`), `timeout_seconds` (`10`)
   - `default_role` (`Operator`), `auto_provision` (`true`)
   - `sync_session` (`true`), `auto_refresh_session` (`true`), `session_check_interval` (`300`), `session_check_timeout` (`3`), `refresh_leeway_seconds` (`60`), `fail_closed_on_unreachable` (`false`)
   - `slo_enabled` (`false` default — logout lokal tidak memicu loop karena Authorization Code Flow tidak auto-login di `/`, tetapi dapat diaktifkan bila ingin sekaligus logout dari portal Authentik)
2. **`config/trustedproxy.php` (Baru)** + **`app/Http/Middleware/ForceTrustedProxyHttps.php` (Baru)**:
   - `config/trustedproxy.php` membaca `env('TRUSTED_PROXIES', '172.16.61.222')` (otomatis digunakan oleh `Illuminate\Http\Middleware\TrustProxies` bawaan Laravel 12 dan aman untuk `php artisan config:cache`).
   - `ForceTrustedProxyHttps` dijalankan pada grup `web` **setelah** `TrustProxies` dan memanggil `URL::forceScheme($request->isSecure() ? 'https' : null)`:
     - Akses publik melalui `172.16.61.222` → `url('/auth/authentik/callback')` menghasilkan `https://sipakar.rsudkardinah.my.id/auth/authentik/callback` (cocok STRICT dengan Redirect URI 1) dan seluruh aset bebas *mixed content*.
     - Akses LAN langsung ke `http://172.16.61.249:8099` → `url('/auth/authentik/callback')` menghasilkan `http://172.16.61.249:8099/auth/authentik/callback` (cocok STRICT dengan Redirect URI 2) dan kebal terhadap header palsu `X-Forwarded-Proto: https` dari klien LAN.

### B. Servis `App\Services\Auth\Authentik\AuthentikOidcService` (Baru)
- **`buildAuthorizationUrl(string $redirectUri, string $state): string`**: menyusun query OIDC (`response_type=code`, `client_id`, `redirect_uri`, `scope`, `state`).
- **`exchangeCodeForTokens(string $code, string $redirectUri): array`**: `POST` form ke `token_url` (`grant_type=authorization_code`), melempar `OidcAuthenticationException` pada kegagalan koneksi/status non-2xx.
- **`fetchUserInfo(string $accessToken): array`**: `GET` dengan Bearer token ke `userinfo_url` dan sanitasi defensif (menghapus kunci `password_hash`/`password` bila suatu saat ada).
- **`syncUser(array $tokenData, array $userInfo): User`**:
  - Menggabungkan klaim JWT `id_token` (jika ada) + `userInfo` (`userInfo` diprioritaskan), disanitasi dari field sensitif, dan menambahkan `'oidc_source' => 'authentik_oidc'`.
  - Pencocokan bertingkat kompatibel penuh dengan user OIDC lama:
    1. `users.simrs_sub` = `$sub` (`$claims['sub']`),
    2. `LOWER(users.nip)` = `LOWER($username)` (`$claims['username'] ?? $claims['preferred_username']`),
    3. `LOWER(users.nip)` = `LOWER($nipClaim)` (`$claims['nip']`, bila berbeda dari `$username`),
    4. `LOWER(users.email)` = `LOWER($email)` (`$claims['email']`).
  - **User eksisting**: perbarui `name`, `email`, `simrs_sub` (jika ada), pertahankan `nip` bila sudah terisi (atau isi `$username ?: $nipClaim`), simpan `simrs_metadata`, dan **JANGAN PERNAH menimpa** `role`, `unit_id`, `sub_unit_id`, `can_propose`, `can_manage_risk`, `menu_permissions` SiPakar!
  - **User baru**: jika `auto_provision === true`, buat akun baru (`role = default_role`, `unit_id = null`, `is_active = true`, `auth_provider = 'simrs_oidc'`, `nip = $username ?: $nipClaim`); jika `auto_provision === false`, lempar `OidcAuthenticationException("Akun {$username} belum terdaftar di SiPakar.")`.
- **`verifyAccessToken()`**, **`refreshTokenWithStatus()`**, & **`rotateSessionTokenSafely()`**:
  - Pola teruji identik dengan `SimrsOidcService`, menggunakan kunci cache terpisah (`authentik_oidc_refresh:{$sessionId}` & `authentik_oidc_rotated:{$sessionId}`) dan kunci sesi terpisah (`authentik_access_token`, `authentik_refresh_token`, `authentik_token_expires_at`, `authentik_last_verified_at`).

### C. Controller `App\Http\Controllers\Auth\AuthentikSsoController` (Baru)
1. **`redirect(Request $request)` (`GET /auth/authentik/redirect`, nama `authentik.redirect`)**:
   - Jika `!config('authentik_oidc.enabled')`: redirect ke `/login` dengan pesan error jelas.
   - Generate `$state = Str::random(40)` dan simpan `authentik_oauth_state` di session.
   - Jika `?popup=1` disertakan (dari modal Anti-Hilang Data): simpan `authentik_oauth_popup => true` dan `authentik_oauth_expected_user_id` di session.
   - Redirect ke URL authorize Authentik dengan `redirect_uri = url('/auth/authentik/callback')`.
2. **`callback(Request $request)` (`GET /auth/authentik/callback`, nama `authentik.callback`)**:
   - Cek `authentik_oidc.enabled`, cek error query (`?error=...`), validasi `state` satu kali pakai via `hash_equals($expectedState, $givenState)` (`session()->pull`).
   - Tukar `code` → token, ambil `userInfo`, jalankan `syncUser()`, cek `$user->is_active`.
   - Login dengan `Auth::login($user, false)` + `$request->session()->regenerate()`, simpan:
     - `authentik_oidc_authenticated => true`
     - `authentik_access_token`, `authentik_refresh_token`, `authentik_token_expires_in`, `authentik_token_expires_at`, `authentik_last_verified_at`
     - `authentik_claims` (klaim `simrs:pegawai` terverifikasi & tersanitasi)
   - **Mode Popup Re-Auth (`$isPopup === true`)**: render view ringan `auth.authentik-popup-callback` yang mengirim `window.opener.postMessage({ type: 'AUTHENTIK_REAUTH_RESULT', authenticated: true, same_user: ..., csrf_token: ..., redirect_url: ... }, window.location.origin)` lalu menutup jendela popup otomatis!
   - **Mode Normal**: `redirect()->intended($dashboardUrlForRole)`.
3. **`sessionStatus(Request $request)` (`GET /auth/authentik/session-status`, nama `authentik.session-status`)**:
   - Dilewatkan melalui `VerifyAuthentikOidcSession`; mengembalikan `200 OK` + `csrf_token` bila aktif, atau `401 Unauthorized` (`code: 'AUTHENTIK_SESSION_EXPIRED'`) + `csrf_token` baru & `popup_url` bila habis/guest.

### D. Middleware `VerifyAuthentikOidcSession` & Komponen `<x-authentik-session-guard />`
- **`VerifyAuthentikOidcSession`**: terdaftar di grup `web` [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) setelah `VerifySimrsOidcSession`. Hanya berjalan ketika `Auth::check() && config('authentik_oidc.enabled') && config('authentik_oidc.sync_session') && session('authentik_oidc_authenticated') === true`. Menerapkan Opsi A (auto-refresh + cek berkala `userinfo`) + Opsi 1 (toleran gangguan singkat, *backoff* 30 detik, fail-closed bila token lewat batas & gagal refresh) + Backend Fallback (pesan eksplisit *"TIDAK TERSIMPAN"* di `/login` untuk direct `POST`, dan `401` JSON untuk AJAX).
- **`<x-authentik-session-guard />`**: hanya dirender saat `session('authentik_oidc_authenticated') === true`. Mencegat form mutasi pada fase *bubble* (`if (event.defaultPrevented) return`), menahan submit jika `GET /auth/authentik/session-status` membalas `401`, menampilkan **Modal Peringatan (*Sesi SSO Authentik Telah Berakhir — Data Belum Tersimpan*)** dengan tombol **"🔐 Perbarui Sesi via Authentik"** (membuka popup `GET /auth/authentik/redirect?popup=1&expected_user_id=...`), menerima `postMessage` origin-checked dari popup, memperbarui seluruh CSRF token di DOM, dan langsung melanjutkan submit form secara native (menjaga tombol *submitter* & `<input type="file">`) tanpa kehilangan satu huruf pun!

---

## 4. Rincian Perubahan Berkas

| Berkas | Aksi | Ringkasan |
|---|---|---|
| `config/authentik_oidc.php` | Baru | Konfigurasi lengkap modul OIDC baru (Authentik) |
| `config/trustedproxy.php` | Baru | Daftar proxy tepercaya dinamis dari `TRUSTED_PROXIES` (`172.16.61.222`) |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Ubah | Dokumentasikan env `TRUSTED_PROXIES` dan `AUTHENTIK_OIDC_*` |
| `app/Http/Middleware/ForceTrustedProxyHttps.php` | Baru | Paksa skema HTTPS hanya bila `$request->isSecure()` tervalidasi oleh `TrustProxies` |
| `app/Services/Auth/Authentik/AuthentikOidcService.php` | Baru | Servis Authorization Code Flow, `syncUser()` kompatibel OIDC lama, verifikasi & rotasi token aman |
| `app/Http/Controllers/Auth/AuthentikSsoController.php` | Baru | Controller `redirect()`, `callback()` (normal + popup re-auth), dan `sessionStatus()` |
| `app/Http/Middleware/VerifyAuthentikOidcSession.php` | Baru | Middleware sinkronisasi sesi Authentik & fallback backend Web/AJAX |
| [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) | Ubah | Daftarkan `ForceTrustedProxyHttps` dan `VerifyAuthentikOidcSession` di grup `web` |
| [routes/auth.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/auth.php) | Ubah | Daftarkan route `authentik.redirect`, `authentik.callback`, dan `authentik.session-status` |
| [AuthenticatedSessionController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/AuthenticatedSessionController.php) | Ubah | Pertahankan SLO OIDC lama & tambahkan dukungan opsional SLO Authentik (`AUTHENTIK_OIDC_SLO_ENABLED`) |
| [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) | Ubah | Tombol **"🔐 Masuk dengan SSO Authentik"** (berdampingan atau eksklusif terhadap form OIDC lama sesuai `.env`) |
| `resources/views/components/authentik-session-guard.blade.php` | Baru | Pre-Submit Session Guard + Modal Anti-Hilang Data & Popup Re-Login Authentik |
| `resources/views/auth/authentik-popup-callback.blade.php` | Baru | Halaman penutup popup yang mengirim `postMessage` origin-checked kembali ke halaman utama |
| [layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php) | Ubah | Sisipkan `<x-authentik-session-guard />` |
| `tests/Feature/Auth/AuthentikOidcTest.php` | Baru | Pengujian menyeluruh: Authorization Code Flow end-to-end, pemetaan klaim `simrs:pegawai` tanpa menimpa role/unit SiPakar, sanitasi `password_hash`, JIT provisioning on/off, state mismatch, akun nonaktif, TrustProxies HTTPS vs LAN anti-spoof, toggle switch OIDC Lama ↔ Baru di `/login`, sinkronisasi sesi Authentik (auto-refresh, revocation, Opsi 1 toleran, direct POST tidak tersimpan, popup re-auth `same_user`) |

---

## 5. Rencana Verifikasi

1. Jalankan pengujian terfokus kedua modul OIDC: `php artisan test --filter=Authentik` dan `php artisan test --filter=Simrs`.
2. Jalankan kompilasi aset frontend menggunakan **`bun run build`**.
3. Jalankan pengujian regresi penuh aplikasi: `php -d memory_limit=512M vendor/bin/phpunit`.

---

> [!IMPORTANT]
> Seluruh keputusan review Anda (**Opsi A** *auto-provision*, **Opsi 1** sinkronisasi sesi & Anti-Hilang Data, tampilan `/login` berdampingan saat transisi, serta **`bun run build`**) sudah terkunci pada rencana final ini. Silakan klik **Proceed** atau balas **"lanjutkan"** agar saya mulai mengeksekusi implementasinya.
