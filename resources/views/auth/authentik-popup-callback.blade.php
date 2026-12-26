<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pembaruan Sesi SSO Authentik - SIPAKAR</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 16px; }
        .card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 24px; max-width: 420px; width: 100%; box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08); text-align: center; }
        .icon { font-size: 36px; margin-bottom: 10px; }
        h1 { font-size: 17px; margin: 0 0 8px 0; }
        p { font-size: 13px; color: #475569; line-height: 1.5; margin: 0 0 18px 0; }
        .btn { display: inline-block; padding: 10px 16px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none; border: none; cursor: pointer; background: #059669; color: #fff; }
        .btn-secondary { background: #e2e8f0; color: #1e293b; margin-left: 8px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">{{ !empty($payload['authenticated']) ? '✅' : '⚠️' }}</div>
        <h1>{{ !empty($payload['authenticated']) ? 'Sesi SSO Authentik Diperbarui' : 'Pembaruan Sesi Gagal' }}</h1>
        <p>{{ $payload['message'] ?? 'Memproses hasil autentikasi SSO Authentik...' }}</p>
        <div>
            <button type="button" class="btn" onclick="window.close()">Tutup Jendela</button>
            @if (!empty($payload['redirect_url']))
                <a href="{{ $payload['redirect_url'] }}" class="btn btn-secondary">Buka Dashboard</a>
            @endif
        </div>
    </div>

    <script>
        (function () {
            const payload = @json($payload);
            try {
                if (window.opener && !window.opener.closed) {
                    window.opener.postMessage(payload, window.location.origin);
                    window.setTimeout(function () {
                        window.close();
                    }, 250);
                }
            } catch (e) {
                // Jika browser membatasi penutupan otomatis, pengguna dapat menekan tombol Tutup Jendela
            }
        })();
    </script>
</body>
</html>
