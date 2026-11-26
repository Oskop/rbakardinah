<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'module',
        'name',
        'description',
        'is_active',
        'default_channel',
        'message_template',
        'available_variables',
        'allowed_roles',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'available_variables' => 'array',
            'allowed_roles' => 'array',
        ];
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    /**
     * Periksa apakah role user tertentu diizinkan berlangganan event ini.
     */
    public function allowsRole(?string $role): bool
    {
        if (empty($this->allowed_roles)) {
            return true;
        }

        return $role !== null && in_array($role, $this->allowed_roles, true);
    }

    /**
     * Render template pesan event dengan substitusi placeholder dinamis.
     */
    public function renderMessage(array $variables): string
    {
        $replacements = [];

        foreach ($variables as $key => $value) {
            $stringVal = trim((string) ($value ?? ''));
            $replacements['{' . $key . '}'] = $stringVal !== '' ? $stringVal : '-';
        }

        // Pastikan placeholder terdaftar yang belum terisi tetap bersih
        foreach (array_keys($this->available_variables ?? []) as $knownKey) {
            $token = '{' . $knownKey . '}';
            if (!array_key_exists($token, $replacements)) {
                $replacements[$token] = '-';
            }
        }

        return strtr((string) $this->message_template, $replacements);
    }
}
