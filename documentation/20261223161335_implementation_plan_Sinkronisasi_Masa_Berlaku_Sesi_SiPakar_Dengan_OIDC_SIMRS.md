# Rencana Implementasi (Final): Sinkronisasi Masa Berlaku Sesi SiPakar dengan Server OIDC SIMRS & Proteksi Anti-Hilang Data (Paket Lengkap)

Dokumen ini merupakan rencana implementasi **final** sesuai seluruh keputusan review Anda untuk menyelaraskan masa berlaku sesi SiPakar dengan server **OIDC SIMRS (SIGITA SEHATI)** sekaligus melindungi input form pengguna saat sesi OIDC berakhir sebelum/ketika menekan tombol kirim data.

---

## 1. Keputusan Final Terkonfirmasi

1. **Sinkronisasi Masa Berlaku Sesi — Opsi A (*Auto-Refresh + Cek Revocation Berkala*)**:
   - Selama pengguna aktif, SiPakar otomatis me-refresh `access_token` menggunakan `refresh_token` sebelum/saat `expires_at` tercapai (terproteksi `Cache::lock` untuk mencegah *race condition* **Token Rotation**).
   - Sesi SiPakar langsung ikut *expired* seketika begitu server OIDC menolak refresh (`HTTP 400`/`401`, mis. `invalid_grant`) atau ketika verifikasi berkala `GET /oauth/v2/userinfo` (tiap `300` detik / 5 menit) mengembalikan `401`/`403` dan refresh ditolak.
2. **Penanganan Gangguan Jaringan Server OIDC — Opsi 1 (*Toleran Gangguan Singkat, Fail-Closed Saat Token Lewat Batas*)**:
   - Bila cek berkala `userinfo` gagal karena *timeout* / gangguan koneksi / `HTTP 5xx` sementara `access_token` masih dalam masa berlaku, pengguna tetap dapat bekerja (dicatat *warning* di log).
   - Namun jika `access_token` sudah benar-benar melewati batas waktu dan proses refresh gagal, sesi diakhiri secara tegas.
3. **Penghapusan *"Ingat saya"* pada Tab Login SIMRS (SSO)**:
   - Checkbox *"Ingat saya di perangkat ini"* dihapus dari Tab Login SIMRS SSO pada [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php), dan [SimrsSsoController::login()](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php) selalu memanggil `Auth::login($user, false)` ketika sinkronisasi sesi OIDC aktif.
   - Tab **Akun Lokal SIPAKAR** tetap mempertahankan opsi *"Ingat saya"* seperti semula.
4. **Proteksi Saat Kirim Data (`POST`/`PUT`/`PATCH`/`DELETE`) — Paket Lengkap (Lapis 1 + Lapis 2)**:
   - **Lapis 1 (*Pre-Submit Session Guard* + Modal Notifikasi & Re-Login Cepat di Tempat)**: menahan pengiriman form sebelum halaman berpindah apabila sesi OIDC habis, menjaga seluruh ketikan panjang dan berkas (`<input type="file">`) tetap utuh di layar, menampilkan notifikasi tegas bahwa sesi habis dan data belum tersimpan, serta menyediakan **Re-Login Cepat** langsung di modal agar data dapat langsung dikirim setelah sesi diperbarui.
   - **Lapis 2 (*Backend Fallback*)**: untuk pengiriman langsung (*direct POST* non-JS) atau request AJAX/JSON, backend melogout sesi dan mengembalikan banner error eksplisit di `/login` (*"data tidak tersimpan"*) atau JSON `HTTP 401` (`code: "OIDC_SESSION_EXPIRED"`).

---

## 2. Arsitektur & Alur Lengkap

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
    G --> K["Form DITAHAN di Layar — Ketikan &amp; File Tetap Utuh!"]
    K --> L["Tampil Modal: Sesi Habis, Data Belum Tersimpan"]
    L --> M{"Pilihan User di Modal"}
    M -- "Re-Login Cepat (Password SIMRS)" --> N["POST /auth/oidc/reauthenticate -&gt; Token OIDC &amp; CSRF Baru"]
    N --> J
    M -- "Salin Teks / Ke Halaman Login" --> O["User Salin Data atau Buka /login"]
```

---

## 3. Spesifikasi Teknis Detail

### A. Konfigurasi ([config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php) & [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example))
Menambahkan opsi konfigurasi terpusat:
```php
'sync_session' => (bool) env('SIMRS_OIDC_SYNC_SESSION', true),
'auto_refresh_session' => (bool) env('SIMRS_OIDC_AUTO_REFRESH_SESSION', true),
'session_check_interval' => (int) env('SIMRS_OIDC_SESSION_CHECK_INTERVAL', 300),
'session_check_timeout' => (int) env('SIMRS_OIDC_SESSION_CHECK_TIMEOUT', 3),
'refresh_leeway_seconds' => (int) env('SIMRS_OIDC_REFRESH_LEEWAY', 60),
'fail_closed_on_unreachable' => (bool) env('SIMRS_OIDC_FAIL_CLOSED', false),
```
- Menyediakan *kill-switch* instan (`SIMRS_OIDC_SYNC_SESSION=false`) jika diperlukan tanpa mengganggu login OIDC maupun login lokal.

### B. Peningkatan Servis OIDC ([SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php))
- Mempertahankan kompatibilitas penuh method lama (`authenticate()`, `fetchUserInfo()`, `refreshToken()`, `getValidAccessToken()`, `revokeToken()`, `syncUser()`).
- Menambahkan 2 method berstatus eksplisit:
  1. **`verifyAccessToken(string $accessToken): array`**: memanggil `GET /oauth/v2/userinfo` dengan timeout cepat (`session_check_timeout`, default `3` detik), mengembalikan status `'valid'` (`2xx`), `'unauthorized'` (`401`/`403`), atau `'unreachable'` (koneksi/timeout/`5xx`).
  2. **`refreshTokenWithStatus(?string $refreshToken = null): array`**: memanggil `POST /oauth/v2/token` (`grant_type=refresh_token`) dengan timeout cepat, mengembalikan status `'refreshed'` (`2xx` + perbarui `simrs_access_token`, `simrs_refresh_token`, `simrs_token_expires_in`, `simrs_token_expires_at`, `simrs_last_verified_at`), `'expired'` (`400`/`401`/`403`), atau `'unreachable'` (koneksi/timeout/`5xx`).
- **Proteksi *Concurrency / Race Condition* Token Rotation**:
  - Method `rotateSessionTokenSafely(string $sessionId, ?string $currentRefreshToken, int $currentExpiresAt): array` menggunakan `Cache::lock("simrs_oidc_refresh:{$sessionId}", 10)->block(5, ...)`.
  - Ketika request pertama berhasil merotasi token, pasangan token terbaru disimpan sementara di `Cache::put("simrs_oidc_rotated:{$sessionId}", $payload, now()->addSeconds(30))`.
  - Request paralel yang baru mendapatkan lock akan membaca cache tersebut terlebih dahulu; bila sudah dirotasi request sebelumnya, token baru langsung disalin ke session lokal tanpa memanggil server OIDC dengan `refresh_token` lama yang telah dicabut.

### C. Middleware Validasi Sesi (`app/Http/Middleware/VerifySimrsOidcSession.php` & [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php))
- Didaftarkan pada grup `web` tepat setelah `CheckUserActive`.
- **Hanya berjalan untuk sesi OIDC aktif**: dilewati apabila `!Auth::check()`, `!config('simrs_oidc.enabled')`, `!config('simrs_oidc.sync_session')`, `!$request->session()->get('simrs_oidc_authenticated', false)` (akun lokal & `actingAs()` test tetap aman), atau sedang mengakses route `logout` / `auth.oidc.reauthenticate`.
- **Logika validasi**:
  1. Bila token hilang (`simrs_access_token` dan `simrs_refresh_token` kosong) → logout paksa.
  2. Bila `now()->timestamp >= ($expiresAt - $leeway)`:
     - Jika `auto_refresh_session` aktif & ada `refresh_token` → jalankan `rotateSessionTokenSafely()`.
       - `'refreshed'` → lanjut request.
       - `'expired'` → logout paksa.
       - `'unreachable'` → jika `now()->timestamp >= $expiresAt` atau `fail_closed_on_unreachable === true` → logout paksa; jika `access_token` masih dalam jendela leeway (`now() < $expiresAt`) → catat warning & izinkan lanjut sementara.
     - Jika tidak ada `refresh_token` atau `auto_refresh_session` nonaktif dan `now()->timestamp >= $expiresAt` → logout paksa.
  3. Bila token belum mendekati habis namun `(now()->timestamp - $lastVerifiedAt) >= $checkInterval`:
     - Panggil `verifyAccessToken($accessToken)`:
       - `'valid'` → perbarui `simrs_last_verified_at`.
       - `'unauthorized'` (`401`/`403`) → coba `rotateSessionTokenSafely()` sekali (jika `auto_refresh_session` aktif); bila tetap `'expired'`/`'unreachable'` → logout paksa.
       - `'unreachable'` → log warning & lanjutkan sementara (Opsi 1), kecuali `fail_closed_on_unreachable === true`.
- **Aksi Logout Paksa (Lapis 2 — Backend Fallback)**:
  - Panggil `Auth::guard('web')->logout()`, `$request->session()->invalidate()`, `$request->session()->regenerateToken()`.
  - Jika `$request->expectsJson()` atau `$request->ajax()`: kembalikan **`HTTP 401`** JSON:
    ```json
    {
      "authenticated": false,
      "code": "OIDC_SESSION_EXPIRED",
      "message": "Sesi SSO SIMRS Anda telah berakhir sehingga data tidak tersimpan. Silakan login kembali.",
      "csrf_token": "<fresh_csrf_token>",
      "login_url": "/login"
    }
    ```
  - Jika request form mutasi non-AJAX (`!$request->isMethodSafe()`, yaitu `POST`/`PUT`/`PATCH`/`DELETE`): redirect ke `route('login')` dengan flash `session('error')` khusus:
    > *"Sesi SSO SIMRS Anda telah berakhir saat mengirim data. Perubahan yang baru saja Anda kirim TIDAK TERSIMPAN. Silakan login kembali dan kirim ulang data Anda."*
  - Jika request navigasi biasa (`GET`/`HEAD`): redirect ke `route('login')` dengan flash `session('error')`:
    > *"Sesi SSO SIMRS Anda telah berakhir. Silakan masuk kembali untuk melanjutkan."*

### D. Controller & Endpoint Status / Re-Auth ([SimrsSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php) & [routes/auth.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/auth.php))
1. **`login()`**:
   - Menyimpan `simrs_oidc_authenticated => true`, `simrs_last_verified_at => now()->timestamp`, dan `simrs_login_username => $request->input('username_simrs')` ke session.
   - Memanggil `Auth::login($user, config('simrs_oidc.sync_session') ? false : $request->boolean('remember'))`.
2. **`sessionStatus(Request $request)` (`GET /auth/oidc/session-status`, nama route `auth.oidc.session-status`)**:
   - Berjalan melalui grup `web` (sehingga otomatis melewati `VerifySimrsOidcSession`).
   - Bila sesi masih terautentikasi: kembalikan `200 OK` `{ "authenticated": true, "csrf_token": csrf_token(), "expires_at": session('simrs_token_expires_at') }`.
   - Bila sudah guest (mis. sesi lokal ikut habis setelah idle > 120 menit): kembalikan `401 Unauthorized` dengan payload `OIDC_SESSION_EXPIRED` + `csrf_token` baru agar modal Re-Login tetap bisa bekerja tanpa terkena `419 Page Expired`!
3. **`reauthenticate(Request $request)` (`POST /auth/oidc/reauthenticate`, nama route `auth.oidc.reauthenticate`, `throttle:10,1`)**:
   - Menerima `username_simrs`, `password_simrs`, dan opsional `expected_user_id`.
   - Memanggil `SimrsOidcService::authenticate()` + `fetchUserInfo()` + `syncUser()`, mengecek `$user->is_active`.
   - Menyimpan token OIDC baru + `simrs_oidc_authenticated => true` + `simrs_last_verified_at`, memanggil `Auth::login($user, false)` dan `$request->session()->regenerate()`.
   - **Proteksi lintas akun**: jika `expected_user_id` dikirim dan berbeda dengan `$user->id`, kembalikan `same_user: false` + `redirect_url` dashboard user baru agar form lama tidak pernah tersubmit atas nama akun lain; jika sama (`same_user: true`), kembalikan `200 OK` `{ "authenticated": true, "same_user": true, "csrf_token": csrf_token() }`.

### E. Komponen UI Guard & Halaman Login
1. **[login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php)**:
   - Menambahkan banner alert merah/amber untuk `session('error')` tepat di bagian atas form login (mendukung pesan sesi OIDC habis, data tidak tersimpan, maupun akun dinonaktifkan).
   - Menghapus checkbox *"Ingat saya di perangkat ini"* pada Tab SIMRS SSO (mempertahankannya di Tab Akun Lokal).
2. **`resources/views/components/oidc-session-guard.blade.php` & [layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php)**:
   - Hanya dirender ketika `Auth::check() && session('simrs_oidc_authenticated') && config('simrs_oidc.enabled') && config('simrs_oidc.sync_session')`.
   - **Pre-Submit Form Guard**:
     - Memasang capture listener pada `submit` untuk seluruh `<form>` bermetode selain `GET` (kecuali form menuju `/logout` atau yang memiliki atribut `data-skip-session-guard`).
     - Memeriksa `GET /auth/oidc/session-status` sebelum mengirim:
       - Bila `200 OK`: perbarui `<meta name="csrf-token">` & `<input name="_token">` di form, lalu kirim form secara normal sambil menjaga nilai tombol submitter (`e.submitter`) dan file upload tetap utuh.
       - Bila `401`: hentikan submit (`preventDefault`), simpan referensi form & submitter yang tertunda, tampilkan **Modal Peringatan Tegas (*Sesi Habis — Data Belum Tersimpan*)** dilengkapi form **Re-Login Cepat** (username/NIP *pre-filled* & *read-only*, input password SIGITA SEHATI).
       - Begitu Re-Login Cepat sukses (`same_user: true`): perbarui semua CSRF token di DOM, tutup modal, tampilkan toast singkat *"Sesi diperbarui, mengirim data..."*, dan lanjutkan pengiriman form yang tertunda secara otomatis!
       - Menyediakan tombol **"Tutup (Salin Data Dulu)"** dan **"Ke Halaman Login"** bagi user yang memilih tidak langsung re-login.
   - **Deteksi Dini Saat Kembali ke Tab (`visibilitychange`)**:
     - Saat tab kembali aktif setelah jeda (minimal 60 detik sejak cek terakhir), lakukan cek ringan `GET /auth/oidc/session-status` agar user langsung tahu bila sesi sudah habis sebelum mengetik lebih banyak.

---

## 4. Rincian Perubahan Berkas

| Berkas | Aksi | Ringkasan |
|---|---|---|
| [config/simrs_oidc.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/config/simrs_oidc.php) | Ubah | Tambah konfigurasi sinkronisasi sesi OIDC |
| [.env.example](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/.env.example) | Ubah | Dokumentasikan env `SIMRS_OIDC_SYNC_SESSION`, dll. |
| [SimrsOidcService.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Services/Auth/Oidc/SimrsOidcService.php) | Ubah | Tambah `verifyAccessToken()`, `refreshTokenWithStatus()`, dan `rotateSessionTokenSafely()` (`Cache::lock`) |
| [SimrsSsoController.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/app/Http/Controllers/Auth/SimrsSsoController.php) | Ubah | Flag sesi OIDC, nonaktifkan `remember` jalur OIDC, tambah `sessionStatus()` & `reauthenticate()` |
| `app/Http/Middleware/VerifySimrsOidcSession.php` | Baru | Middleware sinkronisasi sesi OIDC + respons fallback Web (`GET` vs `POST`) & JSON `401` |
| [bootstrap/app.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/bootstrap/app.php) | Ubah | Daftarkan `VerifySimrsOidcSession` pada grup `web` |
| [routes/auth.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/routes/auth.php) | Ubah | Tambah route `auth.oidc.session-status` dan `auth.oidc.reauthenticate` |
| [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) | Ubah | Tambah alert `session('error')`; hapus checkbox *"Ingat saya"* pada Tab SIMRS SSO |
| `resources/views/components/oidc-session-guard.blade.php` | Baru | Komponen *Pre-Submit Session Guard* + Modal Notifikasi & Re-Login Cepat |
| [layouts/app.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/layouts/app.blade.php) | Ubah | Muat `<x-oidc-session-guard />` di layout utama |
| `tests/Feature/Auth/SimrsOidcSessionSyncTest.php` | Baru | Pengujian otomatis menyeluruh seluruh skenario OIDC session sync, race-condition cache, direct `POST`, `session-status`, `reauthenticate`, AJAX `401`, akun lokal, dan kill-switch |

---

## 5. Rencana Verifikasi

1. Jalankan pengujian terfokus: `php artisan test --filter=Simrs`.
2. Jalankan pengujian regresi penuh: `php -d memory_limit=512M vendor/bin/phpunit`.
3. Jalankan kompilasi aset frontend: `npm run build` untuk memverifikasi kelas Tailwind pada [login.blade.php](file:///c:/Users/PDETUF/Project/Rumah%20Sakit/rbakardinah/resources/views/auth/login.blade.php) dan `oidc-session-guard.blade.php`.

---

> [!IMPORTANT]
> Seluruh keputusan Anda (**Opsi A**, **Opsi 1**, penghapusan *"Ingat saya"* pada Tab SIMRS SSO, dan **Paket Lengkap** Anti-Hilang Data) telah ditetapkan pada rencana final ini. Silakan klik **Proceed** atau balas **"lanjutkan"** untuk memulai implementasi.
