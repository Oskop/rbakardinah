<?php

namespace App\Models;

use App\Traits\TracksUserAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserNotificationRecipient extends Model
{
    use HasFactory, TracksUserAudit;

    protected $fillable = [
        'user_id',
        'channel',
        'label',
        'recipient',
        'is_active',
        'is_primary',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_primary' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $model->channel = strtolower(trim((string) ($model->channel ?: 'whatsapp')));
            $model->recipient = self::normalizeRecipient($model->channel, (string) $model->recipient);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'recipient_id');
    }

    /**
     * Normalisasi target penerima berdasarkan channel (contoh: 0812... -> 62812... untuk WhatsApp).
     */
    public static function normalizeRecipient(string $channel, string $recipient): string
    {
        $trimmed = trim($recipient);
        if ($trimmed === '') {
            return '';
        }

        if ($channel === 'whatsapp') {
            // Biarkan format ID grup WA / JID yang mengandung '@' apa adanya
            if (str_contains($trimmed, '@')) {
                return $trimmed;
            }

            $digits = preg_replace('/[^0-9]/', '', $trimmed) ?? '';
            if ($digits === '') {
                return $trimmed;
            }

            if (str_starts_with($digits, '0')) {
                return '62' . substr($digits, 1);
            }

            if (str_starts_with($digits, '8')) {
                return '62' . $digits;
            }

            return $digits;
        }

        return $trimmed;
    }
}
