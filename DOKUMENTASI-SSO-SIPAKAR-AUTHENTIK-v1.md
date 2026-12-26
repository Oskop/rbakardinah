# Dokumentasi Teknis — Integrasi OIDC SSO Authentik ke SiPakar

> **Target Aplikasi:** SiPakar (`http://172.16.61.249:8099` — Laravel, `PHP/8.5.9`)  
> **Domain Publik:** `https://sipakar.rsudkardinah.my.id`  
> **Metode:** **OIDC Authorization Code Flow** (tanpa perlu paket tambahan — cukup `Http::` bawaan Laravel)  
> **Status Authentik:** **SUDAH AKTIF (Staging)** — Proxy Provider lama (`provider-sipakar`) tetap berjalan normal sampai cutover  
> **Tanggal:** 23 Desember 2026  

---

## 1. Tujuan & Keunggulan
- Pegawai RSUD Kardinah yang sudah login di **Authentik** (`https://auth.rsudkardinah.my.id` — sudah dilindungi **Turnstile CAPTCHA + MFA TOTP + Rate Limit + fail2ban**) cukup **klik tile SiPakar** → **langsung masuk ke dashboard SiPakar tanpa ketik ulang username/password**.
- Klaim kepegawaian lengkap dari SSO SIMRS (`172.16.61.111:8080`) otomatis diteruskan melalui scope **`simrs:pegawai`** (**tanpa `password_hash`**).
- **Akses lokal LAN** (`http://172.16.61.249:8099/login`) tetap berjalan normal — login lokal & `/login/sso` lama **tidak perlu dihapus**.

---

## 2. Alur OIDC End-to-End

```text
[1] User login 1x di Authentik (https://auth.rsudkardinah.my.id)
      ├─ Turnstile CAPTCHA + Rate Limit + fail2ban + MFA TOTP
      └─ Verifikasi ke SSO SIMRS 172.16.61.111:8080 (fallback 172.16.62.249:8086)
             │  → Menyimpan klaim pegawai ke user.attributes (tanpa password_hash)
             ▼
[2] User klik tile "SiPakar" di dashboard Authentik
      └─ GET https://sipakar.rsudkardinah.my.id/auth/authentik/redirect
             │
             ▼
[3] SiPakar redirect browser ke endpoint Authorize Authentik
      └─ Karena sesi Authentik sudah aktif → langsung kembali membawa ?code=... (< 1 detik)
      └─ Callback: https://sipakar.rsudkardinah.my.id/auth/authentik/callback?code=...&state=...
             │
             ▼
[4] Backend SiPakar tukar `code` → `access_token` + `id_token` (server-to-server)
      └─ POST https://auth.rsudkardinah.my.id/application/o/token/
      └─ GET  https://auth.rsudkardinah.my.id/application/o/userinfo/
             │
             ▼
[5] SiPakar buat session lokal (Auth::login) → Redirect /dashboard
```

---

## 3. Detail Endpoint Authentik (Live & Terverifikasi)

| Parameter | Nilai |
| --- | --- |
| **Discovery URL** | `https://auth.rsudkardinah.my.id/application/o/sipakar-oidc/.well-known/openid-configuration` |
| **Issuer** | `https://auth.rsudkardinah.my.id/application/o/sipakar-oidc/` |
| **Authorization Endpoint** | `https://auth.rsudkardinah.my.id/application/o/authorize/` |
| **Token Endpoint** | `https://auth.rsudkardinah.my.id/application/o/token/` |
| **UserInfo Endpoint** | `https://auth.rsudkardinah.my.id/application/o/userinfo/` |
| **Client ID** | `sipakar-oidc` |
| **Client Secret** | *(minta ke tim PDE — tersimpan di server Authentik `/home/pde/authentik-app/data/sipakar-oidc-creds.env`)* |
| **Scopes** | `openid profile email simrs:pegawai` |
| **Redirect URI 1 (Publik)** | `https://sipakar.rsudkardinah.my.id/auth/authentik/callback` *(STRICT)* |
| **Redirect URI 2 (Lokal LAN)** | `http://172.16.61.249:8099/auth/authentik/callback` *(STRICT)* |
| **Authorization Flow** | `default-provider-authorization-implicit-consent` *(tanpa layar konfirmasi "Allow?")* |
| **Token Validity** | Auth Code `2 menit` \| Access Token `15 menit` \| Refresh Token `7 hari` |

### Daftar Klaim yang Dikirim pada Scope `simrs:pegawai`
Data diambil dari `user.attributes` (hasil sinkronisasi `172.16.61.111:8080`, **tanpa `password_hash`**):
```json
{
  "sub": "000000000624",
  "username": "raga.silinapas",
  "preferred_username": "raga.silinapas",
  "nama": "RAGA SILINAPAS, S.Kom.",
  "nip": "198503192011011011",
  "nik": "3327061903850007",
  "email": "raga@rs.co.id",
  "unit_id": "000000000001",
  "unit_nama": "IT",
  "jabatan_id": "00001",
  "jabatan_nm": "Staf",
  "profesi_id": "02",
  "profesi_nm": "DOKTER",
  "kategori_id": "46",
  "kategori_pegawai": "Non Medis",
  "golongan": "III/D",
  "pangkat_id": "12",
  "pangkat_nm": "Penata Tingkat I",
  "statuspegawai_id": "01",
  "statuspegawai_nm": "PNS",
  "is_dokter": true,
  "is_dokter_umum": false,
  "is_dpjp": true,
  "ihs_id": "10014475916",
  "kode_dpjp_bpjs": "12903",
  "sex_id": "L",
  "role": ["000000000001:IT", "..."],
  "akses": ["A01:Master", "..."],
  "lokasi": ["01.01:POLI ANAK", "..."]
}
```
*(Hanya field yang tersedia dan tidak kosong yang dikirimkan.)*

---

## 4. Langkah Implementasi di SiPakar (Laravel)

### Langkah 4.1 — Tambahkan Konfigurasi di `.env` dan `config/services.php`

**`.env`:**
```env
AUTHENTIK_OIDC_CLIENT_ID=sipakar-oidc
AUTHENTIK_OIDC_CLIENT_SECRET=<minta_dari_tim_pde>
AUTHENTIK_OIDC_AUTHORIZE_URL=https://auth.rsudkardinah.my.id/application/o/authorize/
AUTHENTIK_OIDC_TOKEN_URL=https://auth.rsudkardinah.my.id/application/o/token/
AUTHENTIK_OIDC_USERINFO_URL=https://auth.rsudkardinah.my.id/application/o/userinfo/
AUTHENTIK_OIDC_SCOPES="openid profile email simrs:pegawai"
AUTHENTIK_OIDC_REDIRECT_DASHBOARD=/dashboard
```

**`config/services.php`:**
```php
'authentik' => [
    'client_id' => env('AUTHENTIK_OIDC_CLIENT_ID', 'sipakar-oidc'),
    'client_secret' => env('AUTHENTIK_OIDC_CLIENT_SECRET'),
    'authorize_url' => env('AUTHENTIK_OIDC_AUTHORIZE_URL'),
    'token_url' => env('AUTHENTIK_OIDC_TOKEN_URL'),
    'userinfo_url' => env('AUTHENTIK_OIDC_USERINFO_URL'),
    'scopes' => env('AUTHENTIK_OIDC_SCOPES', 'openid profile email simrs:pegawai'),
    'redirect_dashboard' => env('AUTHENTIK_OIDC_REDIRECT_DASHBOARD', '/dashboard'),
],
```

---

### Langkah 4.2 — Buat Controller `AuthentikSsoController.php`

```bash
php artisan make:controller AuthentikSsoController
```

Isi **`app/Http/Controllers/AuthentikSsoController.php`**:
```php
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuthentikSsoController extends Controller
{
    public function redirect(Request $request)
    {
        $state = Str::random(40);
        $request->session()->put('authentik_oauth_state', $state);

        // Otomatis sesuai domain akses: publik (https://sipakar...) atau lokal (http://172.16.61.249:8099)
        $redirectUri = url('/auth/authentik/callback');

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.authentik.client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => config('services.authentik.scopes'),
            'state' => $state,
        ]);

        return redirect(config('services.authentik.authorize_url') . '?' . $query);
    }

    public function callback(Request $request)
    {
        $expectedState = (string) $request->session()->pull('authentik_oauth_state', '');
        $givenState = (string) $request->query('state', '');

        if ($expectedState === '' || !hash_equals($expectedState, $givenState)) {
            return redirect('/login')->withErrors(['sso' => 'Sesi SSO tidak valid (state mismatch). Silakan coba lagi.']);
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect('/login')->withErrors(['sso' => 'Kode otorisasi tidak diterima dari Authentik.']);
        }

        $redirectUri = url('/auth/authentik/callback');

        // 1. Tukar authorization code -> access_token + id_token (backend to backend)
        $tokenResp = Http::asForm()->timeout(10)->post(config('services.authentik.token_url'), [
            'grant_type' => 'authorization_code',
            'client_id' => config('services.authentik.client_id'),
            'client_secret' => config('services.authentik.client_secret'),
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ]);

        if (!$tokenResp->successful()) {
            Log::error('Authentik OIDC token exchange failed', [
                'status' => $tokenResp->status(),
                'body' => $tokenResp->body(),
            ]);
            return redirect('/login')->withErrors(['sso' => 'Gagal menukar token ke server Authentik.']);
        }

        $accessToken = (string) $tokenResp->json('access_token', '');

        // 2. Ambil profil & klaim pegawai lengkap dari UserInfo endpoint
        $infoResp = Http::withToken($accessToken)->timeout(10)->get(config('services.authentik.userinfo_url'));
        if (!$infoResp->successful()) {
            Log::error('Authentik OIDC userinfo failed', ['status' => $infoResp->status()]);
            return redirect('/login')->withErrors(['sso' => 'Gagal mengambil profil pengguna dari Authentik.']);
        }

        $claims = $infoResp->json();
        $username = trim((string) ($claims['username'] ?? $claims['preferred_username'] ?? ''));

        if ($username === '') {
            return redirect('/login')->withErrors(['sso' => 'Username tidak ditemukan pada respons SSO.']);
        }

        // 3. Cari / sinkronkan user SiPakar (SESUAIKAN dengan logic POST /login/sso yang ada!)
        $user = User::where('username', $username)->first();
        if (!$user) {
            Log::warning('Authentik OIDC: user belum ada di DB SiPakar', ['username' => $username]);
            return redirect('/login')->withErrors(['sso' => "Akun {$username} belum terdaftar di SiPakar."]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        // OPSIONAL: Simpan klaim SSO di session bila dibutuhkan halaman SiPakar
        $request->session()->put('sso_claims', $claims);

        return redirect(config('services.authentik.redirect_dashboard', '/dashboard'));
    }
}
```

> [!IMPORTANT]
> **Penyesuaian wajib oleh tim dev SiPakar:**
> 1. Sesuaikan `User::where('username', $username)` dengan kolom username yang digunakan pada controller `POST /login/sso`.
> 2. Jika SiPakar memiliki logic **auto-create user** atau **session tambahan** (`unit_id`, `role`, `akses`, `lokasi`, `pegawai_id`, dll.) di `POST /login/sso`, gunakan kembali logic yang sama dengan membaca array `$claims`.
> 3. **Jangan hapus** route login lama (`/login` & `/login/sso`) agar operasional LAN langsung tetap berjalan sebagai cadangan.

---

### Langkah 4.3 — Tambahkan Route di `routes/web.php`
```php
use App\Http\Controllers\AuthentikSsoController;

Route::get('/auth/authentik/redirect', [AuthentikSsoController::class, 'redirect'])->name('authentik.redirect');
Route::get('/auth/authentik/callback', [AuthentikSsoController::class, 'callback'])->name('authentik.callback');
```

---

### Langkah 4.4 — Wajib: Perbaiki `TrustProxies` & Skema HTTPS
Saat diaudit pada 23 Des 2026, HTML SiPakar masih menghasilkan URL hardcoded `http://172.16.61.249:8099/...`.
Agar `url('/auth/authentik/callback')` cocok persis dengan `redirect_uri` **`https://sipakar.rsudkardinah.my.id/auth/authentik/callback`**:

1. **`bootstrap/app.php`** (Laravel 11+):
   ```php
   ->withMiddleware(function (Middleware $middleware) {
       $middleware->trustProxies(at: ['172.16.61.222']);
   })
   ```
   *(Untuk Laravel 10: set `protected $proxies = ['172.16.61.222'];` di `app/Http/Middleware/TrustProxies.php`.)*

2. **`app/Providers/AppServiceProvider.php`** (method `boot()`):
   ```php
   use Illuminate\Support\Facades\URL;

   public function boot(): void
   {
       if (request()->header('X-Forwarded-Proto') === 'https') {
           URL::forceScheme('https');
       }
   }
   ```
3. Bersihkan cache config & route:
   ```bash
   php artisan config:clear
   php artisan route:clear
   ```

---

## 5. Checklist Pengujian & Cutover

| # | Skenario | Hasil yang Diharapkan |
| --- | --- | --- |
| 1 | Login ke `https://auth.rsudkardinah.my.id`, lalu buka `https://sipakar.rsudkardinah.my.id/auth/authentik/redirect` | Langsung masuk `/dashboard` SiPakar tanpa form login lagi |
| 2 | Cek `$claims` di session / log dev | Berisi `username`, `nama`, `nip`, `unit_id`, `role`, `akses`, `lokasi` — **tidak ada `password_hash`** |
| 3 | Buka `http://172.16.61.249:8099/login` dari LAN | Form login lama tetap berjalan normal |
| 4 | Buka `http://172.16.61.249:8099/auth/authentik/redirect` dari LAN | Tetap berhasil selama PC LAN bisa akses `https://auth.rsudkardinah.my.id` |
| 5 | **Cutover tile Authentik** (dilakukan oleh tim PDE setelah tes #1–#4 sukses) | Ubah Launch URL tile **SiPakar** di Authentik ke `https://sipakar.rsudkardinah.my.id/auth/authentik/redirect` |

---

## 6. Rekomendasi Jaringan (Split DNS Lokal RS)
Agar pegawai di LAN RS bisa langsung klik tile **SiPakar** di dashboard Authentik tanpa memutar ke internet:
Tambahkan override di DNS lokal RS (FortiGate / MikroTik / Unbound / AdGuard):
- `auth.rsudkardinah.my.id` → `172.16.61.222`
- `sipakar.rsudkardinah.my.id` → `172.16.61.222`
- `simrs.rsudkardinah.my.id` → `172.16.61.222`
- `pacs.rsudkardinah.my.id` → `172.16.61.222`
- `silapis.rsudkardinah.my.id` → `172.16.61.222`
- `simsurtu.rsudkardinah.my.id` → `172.16.61.222`

---

## 7. Referensi Server
- **Server Authentik:** `172.16.61.222` (`https://auth.rsudkardinah.my.id`)
- **Upstream SSO Pegawai (Primary):** `http://172.16.61.111:8080/oauth/v2/token` *(fallback `172.16.62.249:8086`)*
- **File Kredensial SiPakar OIDC (server Authentik, `chmod 600`):** `/home/pde/authentik-app/data/sipakar-oidc-creds.env`
- **Audit Monitoring:** Grafana `srv-vvip4` (`http://10.112.7.53:3000`)
