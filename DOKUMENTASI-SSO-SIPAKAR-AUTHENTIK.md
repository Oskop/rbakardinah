# Dokumentasi Teknis — Integrasi Auto-Login SSO Authentik ke SiPakar

> **Target Aplikasi:** SiPakar (`http://172.16.61.249:8099` — Laravel, `PHP/8.5.9`)  
> **Domain Publik:** `https://sipakar.rsudkardinah.my.id`  
> **Metode:** **Trusted Header SSO** (memanfaatkan Authentik Proxy Outpost `2026.11.1`)  
> **Tanggal:** 23 Desember 2026  

---

## 1. Tujuan
Pegawai RSUD Kardinah yang sudah login (termasuk **Turnstile CAPTCHA** + **MFA TOTP**) di portal **Authentik SSO** (`https://auth.rsudkardinah.my.id`) dapat **langsung masuk ke dashboard SiPakar** tanpa mengetik ulang username & password di halaman `/login` SiPakar.

Akses internal LAN langsung ke `http://172.16.61.249:8099/login` (tanpa lewat Authentik) **tetap berjalan normal** menggunakan form login SIGITA SEHATI / lokal yang sudah ada.

---

## 2. Arsitektur & Alur Trafik

```text
[User Eksternal / Internet]
       │ HTTPS :443
       ▼
[Nginx Proxy Manager — 172.16.61.222:443]
       │
       ▼
[Authentik Proxy Outpost — 172.16.61.222:9080]
       │ Menambahkan header terverifikasi:
       │   X-authentik-username: <username_simrs>
       │   X-authentik-groups: SIMRS_USERS|PDE-Team|...
       │   X-authentik-name: <nama>
       │   X-authentik-email: <email>
       │   X-authentik-jwt: <signed_jwt>
       ▼
[SiPakar (Laravel) — 172.16.61.249:8099]
       │ AuthentikSsoMiddleware mengecek:
       │   1. REMOTE_ADDR === 172.16.61.222 (wajib!)
       │   2. Header X-authentik-username ada & tidak kosong
       │   3. Belum login (!Auth::check())
       ▼
[Auth::login($user) + session regenerate → Redirect /dashboard]
```

---

## 3. Aturan Keamanan Kritis (WAJIB DIPATUHI)

> [!CAUTION]
> **Jangan pernah** mempercayai header `X-authentik-username` tanpa memvalidasi IP pengirim TCP (`$_SERVER['REMOTE_ADDR']`). Tanpa validasi ini, siapa pun di jaringan LAN bisa memalsukan header dan login sebagai user mana pun!

1. **Gunakan `$_SERVER['REMOTE_ADDR']` — bukan `$request->ip()`.**
   - Jika `TrustProxies` di Laravel aktif (untuk mengenali HTTPS dari `172.16.61.222`), `$request->ip()` akan mengembalikan IP publik user (mis. `36.68.52.146`), **bukan** `172.16.61.222`.
   - `$_SERVER['REMOTE_ADDR']` selalu berisi IP peer TCP asli yang menghubungi server SiPakar.
2. **Jangan aktifkan auto-login di route `/logout`** (agar user yang klik Logout tidak langsung masuk lagi).
3. *(Defense-in-Depth)* **Strip header `X-authentik-*`** di web server depan SiPakar bila ada reverse proxy di depan PHP-FPM/Nginx `172.16.61.249:8099` untuk koneksi selain `172.16.61.222`.
4. **Whitelist IP di `.env`**, jangan hardcode bila nantinya IP server Authentik berubah.

---

## 4. Langkah Implementasi di SiPakar (Laravel)

### Langkah 4.1 — Tambahkan Konfigurasi di `.env` dan `config/services.php`

Tambahkan di **`.env`**:
```env
AUTHENTIK_SSO_ENABLED=true
AUTHENTIK_PROXY_IP=172.16.61.222
AUTHENTIK_SSO_REDIRECT=/dashboard
```

Tambahkan di **`config/services.php`**:
```php
'authentik' => [
    'enabled' => env('AUTHENTIK_SSO_ENABLED', false),
    'proxy_ip' => env('AUTHENTIK_PROXY_IP', '172.16.61.222'),
    'redirect' => env('AUTHENTIK_SSO_REDIRECT', '/dashboard'),
],
```

---

### Langkah 4.2 — Buat Middleware `AuthentikSsoMiddleware.php`

Jalankan di root proyek SiPakar:
```bash
php artisan make:middleware AuthentikSsoMiddleware
```

Isi **`app/Http/Middleware/AuthentikSsoMiddleware.php`**:
```php
<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuthentikSsoMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('services.authentik.enabled', false)) {
            return $next($request);
        }

        // Jangan auto-login jika sudah punya sesi aktif atau sedang logout
        if (Auth::check() || $request->is('logout', 'auth/logout')) {
            return $next($request);
        }

        // WAJIB: validasi IP peer TCP asli (bukan $request->ip() jika TrustProxies aktif)
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
        $trustedProxy = (string) config('services.authentik.proxy_ip', '172.16.61.222');

        if ($remoteAddr !== $trustedProxy) {
            return $next($request);
        }

        $username = trim((string) $request->header('X-authentik-username', ''));
        if ($username === '') {
            return $next($request);
        }

        // SESUAIKAN nama kolom di tabel `users` SiPakar dengan logic POST /login/sso
        // Contoh umum: 'username', 'nip', atau 'simrs_username'
        $user = User::where('username', $username)->first();

        if (!$user) {
            // OPSIONAL: Jika SiPakar punya logic auto-create/sync user dari DB SIMRS
            // di controller POST /login/sso, panggil helper/service yang sama di sini.
            Log::warning('Authentik SSO: user tidak ditemukan di database SiPakar', [
                'username' => $username,
                'remote_addr' => $remoteAddr,
            ]);
            return $next($request);
        }

        // OPSIONAL: Cek flag user aktif bila tabel users punya kolom is_active / status
        // if (isset($user->is_active) && !$user->is_active) {
        //     abort(403, 'Akun Anda dinonaktifkan di SiPakar.');
        // }

        Auth::login($user);
        $request->session()->regenerate();

        Log::info('Authentik SSO: auto-login berhasil', [
            'username' => $username,
            'user_id' => $user->id,
        ]);

        // Jika akses awalnya adalah '/' atau '/login', langsung arahkan ke dashboard
        if ($request->is('/', 'login')) {
            return redirect(config('services.authentik.redirect', '/dashboard'));
        }

        return $next($request);
    }
}
```

> [!IMPORTANT]
> **Penyesuaian wajib oleh tim dev SiPakar:**
> 1. Sesuaikan kolom pencarian `User::where('username', $username)` dengan kolom yang dipakai pada controller `POST /login/sso` (`username_simrs`).
> 2. Jika pada `POST /login/sso` terdapat **session tambahan** yang diset setelah login (mis. `unit_id`, `role_id`, `pegawai_id`, `nama`, dll.), **set session yang sama** tepat setelah `Auth::login($user)` agar seluruh halaman dashboard SiPakar berjalan normal.
> 3. Sesuaikan URL redirect `/dashboard` dengan route dashboard utama SiPakar.

---

### Langkah 4.3 — Registrasikan Middleware

#### Untuk Laravel 11 / 12 / 13 (`bootstrap/app.php`)
```php
use App\Http\Middleware\AuthentikSsoMiddleware;

->withMiddleware(function (Middleware $middleware) {
    // 1. Trust reverse proxy Authentik agar HTTPS & domain terbaca benar
    $middleware->trustProxies(at: ['172.16.61.222']);

    // 2. Daftarkan alias middleware
    $middleware->alias([
        'authentik.sso' => AuthentikSsoMiddleware::class,
    ]);
})
```

Lalu pasang pada route `/` dan `/login` di **`routes/web.php`**:
```php
Route::middleware(['authentik.sso'])->group(function () {
    Route::get('/', ...);
    Route::get('/login', ...)->name('login');
});
```

#### Alternatif untuk Laravel 10 (`app/Http/Kernel.php`)
Tambahkan di `$middlewareAliases`:
```php
'authentik.sso' => \App\Http\Middleware\AuthentikSsoMiddleware::class,
```
Dan di `app/Http/Middleware/TrustProxies.php`:
```php
protected $proxies = ['172.16.61.222'];
```

---

### Langkah 4.4 — Perbaiki URL Hardcoded `http://172.16.61.249:8099` Saat Diakses via HTTPS

Saat diaudit pada 23 Des 2026, HTML SiPakar masih menghasilkan URL absolut seperti:
- `http://172.16.61.249:8099/images/hero.png`
- `http://172.16.61.249:8099/images/LogoSipakar.png`
- `action="http://172.16.61.249:8099/login/sso"`

Tambahkan di **`app/Providers/AppServiceProvider.php`** (method `boot()`):
```php
use Illuminate\Support\Facades\URL;

public function boot(): void
{
    if (request()->header('X-Forwarded-Proto') === 'https') {
        URL::forceScheme('https');
    }
}
```
Dengan `trustProxies(at: ['172.16.61.222'])` + `URL::forceScheme('https')`:
- Akses lewat **`https://sipakar.rsudkardinah.my.id`** otomatis memakai URL `https://sipakar.rsudkardinah.my.id/...` (bebas *mixed content* dan form tidak redirect ke IP privat).
- Akses internal LAN lewat **`http://172.16.61.249:8099`** tetap memakai URL `http://172.16.61.249:8099/...`.

*(Cek juga `.env` agar `SESSION_DOMAIN` dikosongkan / tidak dikunci ke IP `172.16.61.249`, dan `SESSION_SECURE_COOKIE` dikosongkan agar cookie tetap jalan di HTTP LAN maupun HTTPS publik.)*

---

### Langkah 4.5 — (Opsional) Strip Header Palsu di Nginx Depan SiPakar

Jika di `172.16.61.249` ada Nginx di depan PHP, tambahkan blok pengaman agar header `X-authentik-*` dari IP selain `172.16.61.222` dibuang:
```nginx
set $ak_user "";
if ($remote_addr = 172.16.61.222) {
    set $ak_user $http_x_authentik_username;
}
# Teruskan hanya nilai tervalidasi (kosongkan jika bukan dari 172.16.61.222)
proxy_set_header X-authentik-username $ak_user;
```
*(Untuk PHP-FPM langsung, `$_SERVER['REMOTE_ADDR']` di middleware sudah menjadi pengaman utama.)*

---

### Langkah 4.6 — Terapkan Perubahan
```bash
php artisan config:clear
php artisan route:clear
php artisan cache:clear
```

---

## 5. Checklist Pengujian & Verifikasi

| # | Skenario Uji | Hasil yang Diharapkan |
| --- | --- | --- |
| 1 | Buka Incognito → `https://sipakar.rsudkardinah.my.id` → login di Authentik (+ Turnstile/MFA jika diminta) | **Langsung masuk ke dashboard SiPakar** tanpa ketik password kedua kali |
| 2 | Cek aset gambar & form di `https://sipakar.rsudkardinah.my.id` (DevTools → Network) | Semua URL memakai `https://sipakar.rsudkardinah.my.id/...`, **bukan** `http://172.16.61.249:8099/...` |
| 3 | Buka langsung `http://172.16.61.249:8099/login` dari jaringan LAN | Tetap menampilkan form login normal (tidak error) |
| 4 | **Uji Anti-Spoofing** dari PC LAN (bukan `172.16.61.222`):<br>`curl -i -H "X-authentik-username: dhimas.ghofur" http://172.16.61.249:8099/login` | **Tetap HTTP `200` halaman login** (tidak di-redirect ke `/dashboard`) |
| 5 | Cek user yang ada di Authentik tapi **belum terdaftar** di DB SiPakar | Tidak crash; kembali ke halaman login normal & tercatat warning di `storage/logs/laravel.log` |
| 6 | Cek **Logout** di SiPakar | Sesi SiPakar terhapus (tidak langsung auto-login ulang pada request `/logout`) |

---

## 6. Troubleshooting Cepat

| Gejala | Kemungkinan Penyebab & Solusi |
| --- | --- |
| Sudah login Authentik tapi tetap muncul `/login` SiPakar | 1. Cek `storage/logs/laravel.log` apakah muncul *"user tidak ditemukan di database SiPakar"*.<br>2. Pastikan kolom pencarian sesuai dengan `POST /login/sso`.<br>3. Cek `AUTHENTIK_SSO_ENABLED=true` dan sudah `php artisan config:clear`. |
| Muncul error `419 Page Expired` saat submit form | `trustProxies` belum diset ke `172.16.61.222` atau `SESSION_DOMAIN` masih terkunci ke `172.16.61.249`. |
| Gambar/CSS rusak (*mixed content*) di `https://sipakar.rsudkardinah.my.id` | `URL::forceScheme('https')` belum aktif saat `X-Forwarded-Proto === 'https'`. |
| Login berhasil tapi halaman dashboard error/kosong | Ada key session custom (mis. role/unit/pegawai) yang diset oleh controller `POST /login/sso` dan belum disalin ke `AuthentikSsoMiddleware`. |
| Ingin mematikan darurat fitur auto-login | Ubah `AUTHENTIK_SSO_ENABLED=false` di `.env` lalu jalankan `php artisan config:clear` — **zero downtime**. |

---

## 7. Referensi Infrastruktur Terkait
- **Server Authentik & Outpost:** `172.16.61.222` (`srv-authentik-app`)
- **Provider SiPakar di Authentik:** `provider-sipakar` → `internal_host: http://172.16.61.249:8099`
- **External URL:** `https://sipakar.rsudkardinah.my.id`
- **Egress Guard `172.16.61.222`:** port `172.16.61.249:8099/tcp` sudah masuk allowlist.
- **Audit Monitoring:** log login Authentik & akses `sipakar.rsudkardinah.my.id` sudah terekam di Grafana (`srv-vvip4`, `http://10.112.7.53:3000`).
