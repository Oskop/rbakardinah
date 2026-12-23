# Rencana Implementasi: Sinkronisasi Masa Berlaku Sesi SiPakar dengan Server OIDC SIMRS

Dokumen ini merancang mekanisme agar sesi login pengguna yang masuk melalui **SSO OIDC SIMRS (SIGITA SEHATI)** mengikuti status dan masa berlaku sesi pada server OIDC SIMRS (`SIMRS_OIDC_BASE_URL`), sehingga apabila sesi/token pada server OIDC sudah *expired* atau di-*revoke*, sesi lokal SiPakar ikut berakhir secara otomatis.

---

## 1. Kondisi Saat Ini & Celah yang Akan Ditutup

Berdasarkan analisa kode saat ini ([SimrsSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php), [SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php), [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php), dan [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php)):

1. **Sesi sepenuhnya lokal**: Setelah login via `POST /login/sso`, sesi hanya dicek terhadap `SESSION_LIFETIME` Laravel (`120` menit) dan status lokal `users.is_active` ([CheckUserActive.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Middleware/CheckUserActive.php)). Tidak ada middleware yang memeriksa apakah token OIDC masih berlaku di server OIDC.
2. **Helper refresh belum terpakai & tidak membedakan jenis error**: `SimrsOidcService::fetchUserInfo()` dan `refreshToken()` mengembalikan `null` baik saat server menolak token (`HTTP 400/401`) maupun saat gangguan jaringan (`timeout`/`5xx`).
3. **Risiko *Race Condition* pada *Token Rotation***: Server OIDC SIMRS menerapkan **Token Rotation** saat `grant_type=refresh_token` (mencabut `refresh_token` lama begitu token baru diterbitkan). Jika 2 request paralel (mis. halaman + AJAX DataTables) sama-sama memicu refresh secara bersamaan, request kedua akan mengirim `refresh_token` lama yang baru dicabut dan memicu *false logout*.
4. **Risiko *Remember Me* lokal melewati OIDC**: Checkbox *"Ingat saya"* (`remember`) di Tab SIMRS SSO menyimpan cookie lokal `remember_web_*` yang dapat me-login-kan ulang user tanpa `simrs_access_token` / `simrs_refresh_token` meskipun sesi OIDC sudah berakhir.
5. **Banner `session('error')` belum tampil di halaman login**: [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) baru menampilkan `session('status')`, belum menampilkan `session('error')`, sehingga pesan *"Sesi SSO SIMRS Anda telah berakhir"* tidak terlihat oleh pengguna saat diarahkan kembali ke `/login`.

---

## 2. Arsitektur & Alur Validasi Sesi OIDC

```mermaid
flowchart TD
    A["Request Masuk (Web / AJAX)"] --> B{"Auth::check() &amp; Sesi via SIMRS OIDC?"}
    B -- Tidak / Akun Lokal --> Z["Lanjut ke Controller (Tidak Terpengaruh)"]
    B -- Ya --> C{"SIMRS_OIDC_ENABLED &amp; SYNC_SESSION aktif?"}
    C -- Tidak --> Z
    C -- Ya --> D{"Akses route logout?"}
    D -- Ya --> Z
    D -- Tidak --> E{"Token sudah/hampir expired? (now &gt;= expires_at - leeway)"}
    E -- Ya --> F["Ambil Cache::lock per session_id"]
    F --> G{"Token sudah dirotasi request paralel?"}
    G -- Ya --> H["Salin token terbaru ke session"] --> Z
    G -- Tidak --> I{"Auto-Refresh aktif &amp; ada refresh_token?"}
    I -- Tidak --> X["Logout Paksa &amp; Invalidate Sesi"]
    I -- Ya --> J["POST /oauth/v2/token (grant_type=refresh_token)"]
    J -- "200 OK (Refreshed)" --> K["Simpan token baru ke Session + Cache singkat"] --> Z
    J -- "400 / 401 (Expired / Revoked)" --> X
    J -- "Timeout / 5xx" --> L{"Kebijakan Unreachable"}
    L -- Fail-Closed --> X
    L -- Grace / Fail-Open --> Z
    E -- Tidak --> M{"Interval cek userinfo terlewati? (mis. &gt;= 5 menit)"}
    M -- Tidak --> Z
    M -- Ya --> N["GET /oauth/v2/userinfo (timeout cepat 3d)"]
    N -- "200 OK" --> O["Perbarui simrs_last_verified_at"] --> Z
    N -- "401 Unauthorized" --> F
    N -- "Timeout / 5xx" --> P{"Fail-Closed ketat?"}
    P -- Ya --> X
    P -- Tidak --> Q["Log warning &amp; lanjutkan sementara"] --> Z
    X --> R{"Request AJAX / JSON?"}
    R -- Ya --> S["HTTP 401 JSON (redirect: /login)"]
    R -- Tidak --> T["Redirect /login + flash error"]
```

---

## 3. Rancangan Teknis Detail

### A. Penandaan Sesi OIDC & Penonaktifan *Remember Cookie* Jalur OIDC
- **[SimrsSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php)**:
  - Saat login OIDC berhasil, simpan penanda eksplisit pada session:
    - `simrs_oidc_authenticated => true`
    - `simrs_access_token`, `simrs_refresh_token`, `simrs_token_expires_in`, `simrs_token_expires_at`
    - `simrs_last_verified_at => now()->timestamp`
  - Dengan penanda `simrs_oidc_authenticated`, akun yang masuk lewat **Tab Akun Lokal SIPAKAR** (sekalipun `users.auth_provider === 'simrs_oidc'`) dan pengujian `actingAs($user)` eksisting **tidak akan terpengaruh**.
  - Saat `config('simrs_oidc.sync_session')` aktif, panggil `Auth::login($user, false)` (abaikan `remember` lokal pada jalur OIDC) agar sesi tidak bisa hidup kembali lewat cookie *remember me* setelah sesi OIDC berakhir.
- **[login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php)**:
  - Tambahkan blok alert yang rapi untuk menampilkan `session('error')` (berguna untuk notifikasi sesi OIDC berakhir maupun akun dinonaktifkan oleh `CheckUserActive`).
  - *(Opsional sesuai konfirmasi #3)*: Sembunyikan checkbox *"Ingat saya di perangkat ini"* pada Tab SIMRS SSO ketika `config('simrs_oidc.sync_session')` aktif agar tidak membingungkan pengguna (tetap tampil pada Tab Akun Lokal).

### B. Peningkatan `SimrsOidcService` (Backward-Compatible)
- **[SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php)**:
  - Mempertahankan penuh signature & perilaku method eksisting (`authenticate()`, `fetchUserInfo()`, `refreshToken()`, `getValidAccessToken()`, `revokeToken()`, `syncUser()`).
  - Menambahkan method status terstruktur untuk validasi sesi:
    1. **`verifyAccessToken(string $accessToken): array`**
       - Memanggil `GET /oauth/v2/userinfo` dengan timeout singkat (`config('simrs_oidc.session_check_timeout', 3)` detik).
       - Mengembalikan:
         - `['status' => 'valid', 'userinfo' => $data, 'http_status' => 200]` jika `2xx`.
         - `['status' => 'unauthorized', 'userinfo' => null, 'http_status' => $status]` jika `401` atau `403`.
         - `['status' => 'unreachable', 'userinfo' => null, 'http_status' => $status]` jika `ConnectionException`, timeout, atau `5xx`.
    2. **`refreshTokenWithStatus(?string $refreshToken = null): array`**
       - Memanggil `POST /oauth/v2/token` dengan `grant_type=refresh_token` menggunakan timeout cepat (`session_check_timeout`).
       - Mengembalikan:
         - `['status' => 'refreshed', 'token_data' => $tokenData, 'http_status' => 200]` jika `2xx` dan mengandung `access_token`, sekaligus memperbarui session (`simrs_access_token`, `simrs_refresh_token`, `simrs_token_expires_in`, `simrs_token_expires_at`, `simrs_last_verified_at`).
         - `['status' => 'expired', 'token_data' => null, 'http_status' => $status]` jika `400`, `401`, atau `403` (termasuk `invalid_grant` / `invalid_token`).
         - `['status' => 'unreachable', 'token_data' => null, 'http_status' => $status]` jika timeout / koneksi gagal / `5xx`.
    3. **Proteksi *Concurrency / Race Condition* Token Rotation**:
       - Menggunakan `Cache::lock("simrs_oidc_refresh:{$sessionId}", 10)->block(5, ...)` saat rotasi `refresh_token`.
       - Setelah request pertama sukses merotasi token, hasil token terbaru dicatat sementara di `Cache::put("simrs_oidc_rotated:{$sessionId}", $rotatedPayload, now()->addSeconds(30))`.
       - Request paralel yang baru mendapatkan lock akan mengecek cache tersebut; jika `expires_at` pada cache lebih baru daripada session lokalnya, request paralel langsung menyalin token baru ke session-nya **tanpa mengirim ulang `refresh_token` lama yang sudah hangus**.

### C. Middleware Validasi Sesi `VerifySimrsOidcSession`
- **`app/Http/Middleware/VerifySimrsOidcSession.php` (Berkas Baru)**:
  - Didaftarkan pada grup `web` di [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) (setelah `CheckUserActive`).
  - Dilewati jika:
    - `!Auth::check()`
    - `!config('simrs_oidc.enabled')` atau `!config('simrs_oidc.sync_session')`
    - `!$request->session()->get('simrs_oidc_authenticated', false)` (pengguna login via Akun Lokal)
    - `$request->routeIs('logout')`
  - **Validasi ketiadaan token**: Jika `simrs_oidc_authenticated === true` tetapi tidak ada `simrs_access_token` maupun `simrs_refresh_token`, langsung logout paksa.
  - **Cek kedaluwarsa & verifikasi berkala**:
    - Jika `now()->timestamp >= ($expiresAt - $leeway)` (access token sudah/hampir habis):
      - Jika `auto_refresh_session` aktif → jalankan refresh terproteksi `Cache::lock`. Jika hasil `'expired'` (atau gagal saat token sudah lewat batas waktu) → logout paksa!
      - Jika `auto_refresh_session` nonaktif (mode ketat) → langsung logout paksa begitu `now()->timestamp >= $expiresAt`!
    - Jika access token masih dalam masa berlaku, namun `(now()->timestamp - $lastVerifiedAt) >= $checkInterval` (interval cek berkala, default 300 detik / 5 menit):
      - Panggil `verifyAccessToken($accessToken)`:
        - `'valid'` → perbarui `simrs_last_verified_at`.
        - `'unauthorized'` (`401`/`403`, misalnya sesi dicabut di server OIDC) → jika `auto_refresh_session` aktif coba refresh sekali; bila tetap `'expired'` → logout paksa!
        - `'unreachable'` → ikuti konfigurasi `fail_closed_on_unreachable` (log warning; tidak langsung memutus jika `false`, atau logout jika `true`).
  - **Aksi Logout Paksa**:
    - Catat `Log::info('SIMRS OIDC session expired; logging out local session', [...])`.
    - `Auth::guard('web')->logout()`, `$request->session()->invalidate()`, `$request->session()->regenerateToken()`.
    - Jika `$request->expectsJson()` atau `$request->ajax()`: kembalikan JSON `401 Unauthorized` berisi `message` & `redirect` ke `route('login')`.
    - Jika request web biasa: kembalikan `redirect()->route('login')->with('error', 'Sesi SSO SIMRS Anda telah berakhir. Silakan masuk kembali.')`.

### D. Konfigurasi Baru di `config/simrs_oidc.php` & `.env.example`
- **[config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php)** & **[.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example)**:
  ```env
  SIMRS_OIDC_SYNC_SESSION=true
  SIMRS_OIDC_AUTO_REFRESH_SESSION=true
  SIMRS_OIDC_SESSION_CHECK_INTERVAL=300
  SIMRS_OIDC_SESSION_CHECK_TIMEOUT=3
  SIMRS_OIDC_REFRESH_LEEWAY=60
  SIMRS_OIDC_FAIL_CLOSED=false
  ```

---

## 4. Rincian Perubahan Berkas

| Berkas | Aksi | Perubahan |
|---|---|---|
| [config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php) | Ubah | Tambah opsi `sync_session`, `auto_refresh_session`, `session_check_interval`, `session_check_timeout`, `refresh_leeway_seconds`, `fail_closed_on_unreachable` |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Ubah | Dokumentasikan seluruh env baru `SIMRS_OIDC_*` |
| [SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php) | Ubah | Tambah `verifyAccessToken()` dan `refreshTokenWithStatus()` yang membedakan `valid/refreshed` vs `unauthorized/expired` vs `unreachable` |
| [SimrsSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php) | Ubah | Set penanda `simrs_oidc_authenticated`, `simrs_last_verified_at`, dan nonaktifkan `remember` lokal saat `sync_session` aktif |
| `app/Http/Middleware/VerifySimrsOidcSession.php` | Baru | Middleware sinkronisasi masa berlaku sesi OIDC + proteksi `Cache::lock` Token Rotation + respons Web/AJAX |
| [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) | Ubah | Daftarkan `VerifySimrsOidcSession` pada grup middleware `web` |
| [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) | Ubah | Tampilkan banner pesan `session('error')` dan sembunyikan checkbox *Ingat saya* pada Tab SIMRS bila `sync_session` aktif |
| `tests/Feature/Auth/SimrsOidcSessionSyncTest.php` | Baru | Pengujian menyeluruh seluruh skenario: token aktif, auto-refresh sukses, refresh ditolak `400`/`401` (logout paksa), revocation via `userinfo` `401`, mode ketat tanpa auto-refresh, gangguan jaringan/timeout, respons `401` JSON untuk AJAX, akun lokal tetap aman, dan kill-switch `sync_session=false` |

---

## 5. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter=Simrs` (mencakup `SimrsSsoTest` eksisting + `SimrsOidcSessionSyncTest` baru).
2. Jalankan pengujian regresi penuh: `php -d memory_limit=512M vendor/bin/phpunit`.
3. Karena [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) mengalami penambahan kelas Tailwind (banner error), jalankan `npm run build` untuk memastikan aset frontend terkompilasi bersih.

---

## 6. Poin Konfirmasi Sebelum Eksekusi

> [!IMPORTANT]
> Mohon konfirmasi **3 hal berikut** sebelum saya mulai mengimplementasikan kode:
>
> 1. **Perilaku saat `access_token` habis (mis. 15 menit) sementara sesi / `refresh_token` di server OIDC masih aktif**:
>    - **Opsi A *(Rekomendasi — Auto-Refresh + Cek Revocation Berkala)***: SiPakar otomatis me-refresh `access_token` memakai `refresh_token` selama user aktif; sesi SiPakar ikut *expired* seketika begitu server OIDC menolak refresh (`400`/`401` karena sesi/refresh token habis atau dicabut) atau saat cek berkala `/oauth/v2/userinfo` (tiap 5 menit) mengembalikan `401`.
>    - **Opsi B *(Ketat sesuai umur `access_token` tanpa Auto-Refresh)***: Begitu `expires_in` pada `access_token` lewat (mis. 15 menit sejak login), sesi SiPakar langsung *expired* dan user diminta login ulang (tidak melakukan refresh token).
>
> 2. **Perilaku saat Server OIDC SIMRS mengalami gangguan jaringan sementara (*timeout* / *unreachable* / HTTP `5xx`)**:
>    - **Opsi 1 *(Rekomendasi — Toleran gangguan singkat, Logout saat ditolak `400`/`401` atau token melewati batas & gagal refresh)***: Bila cek berkala `userinfo` gagal karena jaringan/5xx sementara `access_token` belum habis, user tetap bisa lanjut bekerja (dicatat warning di log); namun bila `access_token` sudah benar-benar lewat masa berlaku dan refresh gagal, sesi diakhiri.
>    - **Opsi 2 *(Fail-Closed Ketat)***: Setiap kegagalan koneksi/timeout ke server OIDC langsung melogout pengguna.
>
> 3. **Checkbox *"Ingat saya"* (`remember me`) pada Tab Login SIMRS (SSO)**:
>    - Apakah Anda setuju *"Ingat saya"* pada Tab Login SIMRS dinonaktifkan saat sinkronisasi sesi OIDC aktif (karena cookie *remember me* lokal dapat me-login-kan ulang user setelah sesi OIDC sudah berakhir)? *(Tab Akun Lokal SIPAKAR tetap mendukung "Ingat saya".)*
