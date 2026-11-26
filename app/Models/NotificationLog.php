<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'notification_event_id',
        'event_key',
        'user_id',
        'recipient_id',
        'channel',
        'recipient_target',
        'subject_type',
        'subject_id',
        'message',
        'payload',
        'status',
        'http_status',
        'response_body',
        'error_message',
        'attempts',
        'sent_at',
        'triggered_by',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'http_status' => 'integer',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(NotificationEvent::class, 'notification_event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(UserNotificationRecipient::class, 'recipient_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'sent' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'failed' => 'bg-rose-100 text-rose-800 border-rose-200',
            'skipped' => 'bg-amber-100 text-amber-800 border-amber-200',
            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }
}
