<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class SystemSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'type',
        'group',
        'label',
        'description',
        'updated_by',
    ];

    /**
     * Relasi ke user yang terakhir kali memperbarui setting.
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Mengambil nilai setting dengan tipe data yang sesuai.
     */
    public function getCastedValueAttribute()
    {
        return self::castValue($this->value, $this->type);
    }

    /**
     * Helper casting nilai berdasarkan kolom tipe data.
     */
    public static function castValue($value, string $type)
    {
        if (is_null($value)) {
            return null;
        }

        return match ($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer', 'int' => (int) $value,
            'float', 'double' => (float) $value,
            'json', 'array' => json_decode($value, true),
            default => (string) $value,
        };
    }

    /**
     * Mendapatkan nilai setting berdasarkan key dengan fallback default.
     */
    public static function get(string $key, $default = null)
    {
        $setting = self::where('key', $key)->first();

        if (!$setting) {
            return $default;
        }

        return $setting->casted_value;
    }

    /**
     * Menyimpan atau memperbarui nilai setting.
     */
    public static function set(string $key, $value, ?int $userId = null): self
    {
        $setting = self::firstOrNew(['key' => $key]);

        if (!$setting->exists) {
            $setting->type = is_bool($value)
                ? 'boolean'
                : (is_int($value) ? 'integer' : (is_array($value) ? 'json' : 'string'));
            $setting->group = 'general';
            $setting->label = ucwords(str_replace('_', ' ', $key));
        }

        $stringValue = is_bool($value) ? ($value ? '1' : '0') : (is_array($value) ? json_encode($value) : (string) $value);

        $setting->value = $stringValue;
        if ($userId) {
            $setting->updated_by = $userId;
        }
        $setting->save();

        return $setting;
    }

    /**
     * Helper spesifik: memeriksa apakah tombol dan aksi Hapus RBA diizinkan.
     * Default: false (aman/terkunci).
     */
    public static function isRbaDeletionAllowed(): bool
    {
        $setting = self::where('key', 'allow_rba_deletion')->first();

        if ($setting) {
            return (bool) $setting->casted_value;
        }

        // Fallback ke environment variable jika belum ada di database
        return (bool) env('ENABLE_RBA_DELETION', false);
    }

    /**
     * Helper spesifik: memeriksa apakah Administrator diizinkan menetapkan Pagu
     * meskipun masih terdapat rincian usulan Operator yang belum divalidasi Supervisor.
     * Default: false (Mode Ketat — wajib validasi Supervisor).
     */
    public static function isPaguWithoutSupervisorValidationAllowed(): bool
    {
        $setting = self::getSafe('allow_pagu_without_supervisor_validation');

        if ($setting !== null) {
            return (bool) $setting;
        }

        return (bool) env('ENABLE_PAGU_WITHOUT_SUPERVISOR_VALIDATION', false);
    }

    /**
     * Ambil nilai setting dengan fallback aman jika tabel belum tersedia (misal unit test terisolasi).
     */
    public static function getSafe(string $key, mixed $default = null): mixed
    {
        try {
            $setting = self::where('key', $key)->first();
            if (!$setting) {
                return $default;
            }

            return $setting->casted_value;
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Status master switch notifikasi eksternal global (default false).
     */
    public static function isExternalNotificationsEnabled(): bool
    {
        return (bool) self::getSafe('external_notifications_enabled', config('notifications.enabled', false));
    }

    /**
     * Status mode simulasi dry-run notifikasi (default false).
     */
    public static function isNotificationDryRun(): bool
    {
        return (bool) self::getSafe('external_notifications_dry_run', config('notifications.dry_run', false));
    }

    /**
     * Mode dispatch antrean notifikasi ('after_response', 'queue', atau 'sync').
     */
    public static function getNotificationDispatchMode(): string
    {
        $mode = (string) self::getSafe('notification_dispatch_mode', config('notifications.dispatch_mode', 'after_response'));

        return in_array($mode, ['after_response', 'queue', 'sync'], true) ? $mode : 'after_response';
    }

    /**
     * Apakah user diizinkan mengatur sendiri preferensi dan tujuan notifikasinya di halaman Profil.
     */
    public static function isUserNotificationSelfServiceAllowed(): bool
    {
        return (bool) self::getSafe('notification_allow_user_self_service', config('notifications.allow_user_self_service', true));
    }

    /**
     * Ambil konfigurasi runtime suatu channel notifikasi (menggabungkan DB SystemSetting + config/notifications).
     */
    public static function getNotificationChannelConfig(string $channel): array
    {
        $base = config("notifications.channels.{$channel}", []);

        if ($channel === 'whatsapp') {
            $apiKey = self::getDecryptedWhatsappApiKey();

            return array_merge($base, [
                'enabled' => (bool) self::getSafe('wa_gateway_enabled', $base['enabled'] ?? false),
                'base_url' => rtrim((string) self::getSafe('wa_gateway_base_url', $base['base_url'] ?? 'http://172.16.61.112'), '/'),
                'send_path' => '/' . ltrim((string) self::getSafe('wa_gateway_send_path', $base['send_path'] ?? '/api/v1/send'), '/'),
                'timeout_seconds' => max(1, (int) self::getSafe('wa_gateway_timeout', $base['timeout_seconds'] ?? 5)),
                'api_key' => $apiKey !== '' ? $apiKey : (string) ($base['api_key'] ?? ''),
            ]);
        }

        return $base;
    }

    /**
     * Simpan X-API-Key WhatsApp Gateway secara terenkripsi ke system_settings.
     */
    public static function setWhatsappApiKey(?string $plainApiKey, ?int $userId = null): void
    {
        $trimmed = trim((string) $plainApiKey);
        $setting = self::firstOrNew([
            'key' => 'wa_gateway_api_key_encrypted',
        ]);

        if (!$setting->exists) {
            $setting->type = 'string';
            $setting->group = 'notifications';
            $setting->label = 'X-API-Key WhatsApp Gateway (Terenkripsi)';
        }

        $setting->value = $trimmed !== '' ? Crypt::encryptString($trimmed) : null;
        if ($userId) {
            $setting->updated_by = $userId;
        }
        $setting->save();
    }

    /**
     * Dekripsi X-API-Key WhatsApp Gateway dari DB jika tersedia.
     */
    public static function getDecryptedWhatsappApiKey(): string
    {
        $encrypted = self::getSafe('wa_gateway_api_key_encrypted');
        if (!is_string($encrypted) || $encrypted === '') {
            return '';
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Ambil versi ter-masking dari API key aktif untuk tampilan Admin UI (jangan pernah ekspos plain key).
     */
    public static function getMaskedWhatsappApiKey(): string
    {
        $cfg = self::getNotificationChannelConfig('whatsapp');
        $key = (string) ($cfg['api_key'] ?? '');
        if ($key === '') {
            return '';
        }

        $len = strlen($key);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', min(12, $len - 4)) . substr($key, -4);
    }
}

