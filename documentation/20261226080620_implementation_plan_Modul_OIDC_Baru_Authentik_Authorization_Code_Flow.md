# Rencana Implementasi: Modul OIDC Baru (Authentik *Authorization Code Flow*) Terpisah dari Modul OIDC Lama

Dokumen ini merupakan hasil analisa [DOKUMENTASI-SSO-SIPAKAR-AUTHENTIK-v1.md](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/DOKUMENTASI-SSO-SIPAKAR-AUTHENTIK-v1.md) dan rancangan pembangunan **Modul OIDC Baru (Authentik OIDC)** secara **terisolasi dan decoupled** dari **Modul OIDC Lama (`SIMRS OIDC ROPC`)**, sehingga Anda dapat:
- Menjalankan keduanya **berdampingan** selama masa uji coba / transisi / cadangan LAN,
- Melakukan **cutover penuh ke Authentik OIDC**, atau
- Melakukan **switch/rollback instan kembali ke OIDC Lama** cukup melalui perubahan `.env` + `php artisan config:clear` **tanpa menyentuh kode aplikasi**.

---

## 1. Perbandingan & Pemisahan Dua Modul OIDC

| Aspek | Modul OIDC Lama (*Tetap Utuh*) | Modul OIDC Baru (*Authentik OIDC*) |
|---|---|---|
| **Flow Autentikasi** | ROPC (`grant_type=password`) langsung ke `172.16.61.111:8080` | **OIDC Authorization Code Flow** ke `https://auth.rsudkardinah.my.id` (Turnstile CAPTCHA + MFA TOTP) |
| **Konfigurasi** | [config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php) (`SIMRS_OIDC_ENABLED`) | `config/authentik_oidc.php` (`AUTHENTIK_OIDC_ENABLED`) |
| **Service** | `App\Services\Auth\Oidc\SimrsOidcService` | `App\Services\Auth\Authentik\AuthentikOidcService` |
| **Controller** | `App\Http\Controllers\Auth\SimrsSsoController` | `App\Http\Controllers\Auth\AuthentikSsoController` |
| **Route Utama** | `POST /login/sso`, `/auth/oidc/*` | `GET /auth/authentik/redirect`, `GET /auth/authentik/callback`, `/auth/authentik/session-status` |
| **Middleware Sesi** | `VerifySimrsOidcSession` *(aktif hanya untuk `simrs_oidc_authenticated`)* | `VerifyAuthentikOidcSession` *(aktif hanya untuk `authentik_oidc_authenticated`)* |
| **Penanda Session** | `simrs_oidc_authenticated`, `simrs_access_token`, `simrs_refresh_token` | `authentik_oidc_authenticated`, `authentik_access_token`, `authentik_refresh_token`, `authentik_claims` |
| **Kompatibilitas User** | `users.auth_provider = 'simrs_oidc'` | Tetap `users.auth_provider = 'simrs_oidc'` *(metadata `oidc_source = 'authentik_oidc'`)* sehingga switch bolak-balik 100% mulus tanpa merusak filter Manajemen User/Org Chart & tanpa ubah ENUM MySQL! |

---

## 2. Temuan Kritis dari Analisa Dokumen vs Codebase SiPakar

1. **Pemetaan Klaim `simrs:pegawai` Authentik vs Skema Tabel `users` (KRITIS)**
   - Contoh kode di dokumen menulis `User::where('username', $username)`, padahal tabel `users` SiPakar ([User.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Models/User.php)) **tidak memiliki kolom `username`**.
   - Pada OIDC Lama ([SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php#L240-L307)), `username` SIMRS (`raga.silinapas`) disimpan pada kolom `users.nip`, dan ID pegawai (`000000000624`) pada `users.simrs_sub`.
   - Sementara pada payload scope `simrs:pegawai` Authentik, tersedia **keempat identitas sekaligus**: `sub` (`"000000000624"`), `username` / `preferred_username` (`"raga.silinapas"`), `nip` (`"198503192011011011"`), dan `email` (`"raga@rs.co.id"`).
   - **Solusi pencarian bertingkat yang 100% kompatibel dengan user eksisting OIDC Lama**:
     1. Cocokkan `users.simrs_sub` dengan `$claims['sub']` (jika non-kosong),
     2. Cocokkan `LOWER(users.nip)` dengan `$username` (`$claims['username'] ?? $claims['preferred_username']`),
     3. Cocokkan `LOWER(users.nip)` dengan `$claims['nip']` (jika ada & berbeda dari `$username`),
     4. Fallback cocokkan `LOWER(users.email)` dengan `$claims['email']`.
   - **Perlindungan Data SiPakar**: Klaim `"unit_id": "000000000001"` dan `"role": ["000000000001:IT"]` pada JSON Authentik adalah data SIMRS — **tidak boleh pernah menimpa** `users.unit_id`, `users.sub_unit_id`, `users.role`, `can_propose`, `can_manage_risk`, maupun `menu_permissions` milik SiPakar. Seluruh klaim `simrs:pegawai` (setelah sanitasi defensif menghapus `password_hash`/`password` bila suatu saat terkirim) disimpan aman ke `users.simrs_metadata` dan session `authentik_claims`.

2. **Perbaikan `TrustProxies` & Skema HTTPS yang Aman untuk Redirect URI STRICT (Langkah 4.4)**
   - Authentik memvalidasi `redirect_uri` secara **STRICT**:
     - Publik: `https://sipakar.rsudkardinah.my.id/auth/authentik/callback`
     - LAN: `http://172.16.61.249:8099/auth/authentik/callback`
   - Saat ini `TrustProxies` belum dikonfigurasi untuk proxy `172.16.61.222`.
   - Di Laravel 12, konfigurasi paling aman & kompatibel dengan `php artisan config:cache` adalah:
     - Menambahkan **`config/trustedproxy.php`** yang membaca `env('TRUSTED_PROXIES', '172.16.61.222')` (otomatis dipakai oleh `Illuminate\Http\Middleware\TrustProxies` bawaan Laravel 12 untuk `X-Forwarded-For`, `X-Forwarded-Host`, `X-Forwarded-Port`, `X-Forwarded-Proto`).
     - Menambahkan middleware **`App\Http\Middleware\ForceTrustedProxyHttps`** pada grup `web` (dijalankan **setelah** `TrustProxies`) yang memanggil `URL::forceScheme($request->isSecure() ? 'https' : null)` — lebih aman dibandingkan membaca header mentah `X-Forwarded-Proto` di `AppServiceProvider::boot()` (yang berjalan sebelum `TrustProxies` dan dapat dipalsukan klien LAN).

3. **Kompatibilitas `users.auth_provider` & Tampilan Manajemen User**
   - Migrasi [2026_08_27_010000_add_oidc_fields_to_users_table.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/database/migrations/2026_08_27_010000_add_oidc_fields_to_users_table.php) mendefinisikan `ENUM('local', 'simrs_oidc')`, yang dipakai oleh filter Manajemen User Admin/Supervisor dan Org Chart.
   - Dengan mempertahankan `auth_provider = 'simrs_oidc'` untuk akun pegawai hasil Authentik OIDC (dan mencatat `'oidc_source' => 'authentik_oidc'` pada `simrs_metadata`), **tidak diperlukan migrasi ALTER ENUM yang berisiko**, dan seluruh filter UI tetap berjalan mulus saat switch antar modul OIDC.

4. **Validasi `is_active` & Penanganan Error Callback**
   - `AuthentikSsoController::callback()` wajib mengecek:
     - Parameter `error` / `error_description` jika user membatalkan atau otorisasi ditolak oleh Authentik.
     - Validasi anti-CSRF `state` memakai `hash_equals()` dan satu kali pakai (`session()->pull(...)`).
     - Cek `!$user->is_active` sebelum `Auth::login($user)` agar akun nonaktif tidak masuk.
     - Redirect berbasis role (`admin.dashboard` / `supervisor.dashboard` / `operator.dashboard` / `dashboard`) dengan `redirect()->intended(...)` agar *deep-link* tetap terjaga.

5. **Proteksi Anti-Hilang Data untuk Authorization Code Flow (Bila Sinkronisasi Sesi Authentik Diaktifkan)**
   - Karena Authentik dilindungi Turnstile CAPTCHA + MFA TOTP (tidak memakai ROPC password di backend), modal Re-Auth cepat pada Authentik bekerja menggunakan **popup/tab re-autentikasi** (`GET /auth/authentik/redirect?popup=1`) yang mengirim `window.opener.postMessage` berisi `csrf_token` baru setelah callback selesai (tervalidasi `same_user`), lalu menutup popup otomatis dan langsung melanjutkan submit form yang tertunda — **ketikan panjang & file tetap 100% utuh!**

---

## 3. Alur Switch & Arsitektur Modul

```mermaid
flowchart TD
    L["Halaman /login atau Klik Tile Authentik"] --> M{"Konfigurasi .env"}
    M -- "AUTHENTIK_OIDC_ENABLED=true" --> A1["GET /auth/authentik/redirect"]
    A1 --> A2["Authentik Authorize (Turnstile + MFA TOTP)"]
    A2 --> A3["GET /auth/authentik/callback?code=...&amp;state=..."]
    A3 --> A4["AuthentikOidcService: Tukar Code -&gt; Token + UserInfo (simrs:pegawai)"]
    A4 --> A5["Sync User (simrs_sub -&gt; nip/username -&gt; nip -&gt; email) &amp; Pertahankan Role/Unit"]
    A5 --> A6["Session authentik_oidc_authenticated=true -&gt; Dashboard Role"]
    M -- "SIMRS_OIDC_ENABLED=true (Lama / Cadangan LAN)" --> S1["POST /login/sso (Form SIGITA SEHATI)"]
    S1 --> S2["SimrsOidcService (ROPC 172.16.61.111:8080)"]
    S2 --> S3["Session simrs_oidc_authenticated=true -&gt; Dashboard Role"]
    M -- "Selalu Tersedia" --> K1["POST /login (Akun Lokal SIPAKAR)"]
```

### Matriks Switch di `.env` (Zero Code Change)

| Skenario Operasional | `AUTHENTIK_OIDC_ENABLED` | `SIMRS_OIDC_ENABLED` | Perilaku di `/login` & Rute |
|---|---|---|---|
| **Staging / Transisi / Cadangan LAN** | `true` | `true` | Tombol **SSO Authentik** + Form **OIDC SIMRS Lama** + Tab **Akun Lokal** semua aktif |
| **Cutover Penuh ke Authentik** | `true` | `false` | Hanya Tombol **SSO Authentik** + Tab **Akun Lokal** (route `/login/sso` lama nonaktif aman) |
| **Rollback Instan ke OIDC Lama** | `false` | `true` | Kembali persis seperti kondisi sekarang (route `/auth/authentik/*` ditolak aman ke `/login`) |

---

## 4. Rincian Perubahan Berkas

| Berkas | Aksi | Ringkasan Perubahan |
|---|---|---|
| `config/authentik_oidc.php` | Baru | Konfigurasi lengkap modul OIDC baru (`enabled`, `client_id`, `client_secret`, `authorize_url`, `token_url`, `userinfo_url`, `end_session_url`, `scopes`, `timeout_seconds`, `default_role`, `auto_provision`, `sync_session`, `auto_refresh_session`, `session_check_interval`, `session_check_timeout`, `refresh_leeway_seconds`, `fail_closed_on_unreachable`, `slo_enabled`) |
| `config/trustedproxy.php` | Baru | Konfigurasi `proxies` dinamis dari `TRUSTED_PROXIES` (default `172.16.61.222`) untuk Laravel 12 `TrustProxies` |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Ubah | Dokumentasikan seluruh env `TRUSTED_PROXIES` & `AUTHENTIK_OIDC_*` (`AUTHENTIK_OIDC_ENABLED=false` default aman) |
| `app/Http/Middleware/ForceTrustedProxyHttps.php` | Baru | Paksa skema HTTPS hanya bila `$request->isSecure()` tervalidasi oleh `TrustProxies` (anti-spoof dari LAN) |
| `app/Services/Auth/Authentik/AuthentikOidcService.php` | Baru | Servis decoupled untuk Authorization Code Flow (`buildAuthorizationUrl()`, `exchangeCodeForTokens()`, `fetchUserInfo()`, `syncUser()`, plus `verifyAccessToken()`, `refreshTokenWithStatus()`, `rotateSessionTokenSafely()` bila sinkronisasi sesi aktif) |
| `app/Http/Controllers/Auth/AuthentikSsoController.php` | Baru | Endpoint `redirect()`, `callback()` (termasuk mode popup re-auth bila Opsi 1 dipilih), dan `sessionStatus()` |
| `app/Http/Middleware/VerifyAuthentikOidcSession.php` | Baru *(jika Opsi 1)* | Middleware sinkronisasi sesi khusus `authentik_oidc_authenticated` (terpisah penuh dari `VerifySimrsOidcSession`) |
| [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) | Ubah | Daftarkan `ForceTrustedProxyHttps` (dan `VerifyAuthentikOidcSession` jika Opsi 1) di grup `web` |
| [routes/auth.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/auth.php) | Ubah | Daftarkan `GET /auth/authentik/redirect`, `GET /auth/authentik/callback`, dan `GET /auth/authentik/session-status` |
| [AuthenticatedSessionController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/AuthenticatedSessionController.php) | Ubah | Tetap jalankan SLO OIDC lama bila ada `simrs_refresh_token`; opsional dukung SLO `end_session_url` Authentik bila `AUTHENTIK_OIDC_SLO_ENABLED=true` |
| [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) | Ubah | Tampilkan tombol **"🔐 Masuk dengan SSO Authentik"** saat `AUTHENTIK_OIDC_ENABLED=true` dengan dukungan tampilan berdampingan atau eksklusif terhadap form OIDC lama & Tab Akun Lokal |
| `resources/views/components/authentik-session-guard.blade.php` & `resources/views/auth/authentik-popup-callback.blade.php` | Baru *(jika Opsi 1)* | Pre-Submit Session Guard + Modal Notifikasi & Popup Re-Login Authentik khusus sesi `authentik_oidc_authenticated` |
| [layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php) | Ubah *(jika Opsi 1)* | Muat `<x-authentik-session-guard />` di samping `<x-oidc-session-guard />` |
| `tests/Feature/Auth/AuthentikOidcTest.php` | Baru | Suite pengujian lengkap: redirect & state, callback tukar code→token→userinfo, pemetaan `simrs:pegawai` tanpa menimpa role/unit SiPakar, sanitasi `password_hash`, state mismatch, akun nonaktif, TrustProxies HTTPS vs LAN HTTP anti-spoof, toggle switch antar OIDC Lama & Baru, serta sinkronisasi sesi Authentik |

---

## 5. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter=Authentik` dan `php artisan test --filter=Simrs` untuk memastikan modul baru lulus 100% dan modul OIDC lama tidak terganggu sedikit pun.
2. Jalankan kompilasi aset frontend `npm run build`.
3. Jalankan pengujian regresi penuh: `php -d memory_limit=512M vendor/bin/phpunit`.

---

## 6. Poin Konfirmasi Sebelum Eksekusi

> [!IMPORTANT]
> Mohon konfirmasi **3 hal berikut** sebelum saya mulai mengimplementasikan Modul OIDC Baru ini:
>
> 1. **Perilaku jika Pegawai dari Authentik Belum Terdaftar di DB SiPakar (`AUTHENTIK_OIDC_AUTO_PROVISION`)**:
>    - **Opsi A *(Rekomendasi — Konsisten dengan OIDC Lama)***: Default `true` (*JIT Provisioning* otomatis membuat user baru dengan role default `Operator`, `unit_id = null`, `is_active = true`, `auth_provider = 'simrs_oidc'`, dan tetap dapat dimatikan via `.env`).
>    - **Opsi B *(Ketat sesuai contoh kode di dokumen)***: Default `false` — tolak login dengan pesan *"Akun belum terdaftar di SiPakar"* jika belum ada di tabel `users`.
>
> 2. **Sinkronisasi Masa Berlaku Sesi & Proteksi Anti-Hilang Data pada Modul Authentik OIDC**:
>    - **Opsi 1 *(Rekomendasi — Konsisten dengan Modul OIDC Lama)***: Terapkan middleware `VerifyAuthentikOidcSession` (Opsi A auto-refresh `refresh_token` 7 hari + cek berkala `/application/o/userinfo/` + Opsi 1 toleran gangguan singkat) beserta **Pre-Submit Session Guard & Modal Re-Login Popup Authentik** (dapat dimatikan via `AUTHENTIK_OIDC_SYNC_SESSION=false`).
>    - **Opsi 2 *(Login Authorization Code Flow Saja Dulu)***: Hanya implementasikan login OIDC Authorization Code Flow (`redirect` + `callback` + `TrustProxies`), masa berlaku sesi mengikuti `SESSION_LIFETIME` lokal Laravel.
>
> 3. **Tampilan di Halaman `/login` Saat Kedua Modul Aktif Bersamaan (`AUTHENTIK_OIDC_ENABLED=true` & `SIMRS_OIDC_ENABLED=true`)**:
>    - Apakah Anda setuju saat keduanya aktif bersamaan (masa transisi/cadangan LAN), halaman `/login` menampilkan **tombol utama "🔐 Masuk dengan SSO Authentik"** di Tab SIMRS SSO sekaligus tetap menyediakan form ROPC lama di bawahnya (dan otomatis hanya menampilkan tombol SSO Authentik + Tab Akun Lokal ketika `SIMRS_OIDC_ENABLED=false`)?
