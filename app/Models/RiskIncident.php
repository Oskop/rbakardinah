<?php

namespace App\Models;

use App\Traits\LogsActivity;
use App\Traits\TracksUserAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiskIncident extends Model
{
    use HasFactory, LogsActivity, TracksUserAudit;

    protected $fillable = [
        'risk_item_id',
        'order',
        'occurred_at',
        'occurred_time_label',
        'follow_up_description',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function riskItem(): BelongsTo
    {
        return $this->belongsTo(RiskItem::class, 'risk_item_id');
    }

    public function causes(): HasMany
    {
        return $this->hasMany(RiskIncidentCause::class, 'risk_incident_id')->orderBy('order')->orderBy('id');
    }

    public function impacts(): HasMany
    {
        return $this->hasMany(RiskIncidentImpact::class, 'risk_incident_id')->orderBy('order')->orderBy('id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(RiskIncidentEvidence::class, 'risk_incident_id')->orderBy('order')->orderBy('id');
    }

    public function linkEvidences(): HasMany
    {
        return $this->evidences()->where('evidence_type', RiskIncidentEvidence::TYPE_LINK);
    }

    public function fileEvidences(): HasMany
    {
        return $this->evidences()->where('evidence_type', RiskIncidentEvidence::TYPE_FILE);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getOccurredDisplayAttribute(): string
    {
        if ($this->occurred_at) {
            $base = $this->occurred_at->format('d/m/Y H:i') . ' WIB';

            return $this->occurred_time_label
                ? "{$base} ({$this->occurred_time_label})"
                : $base;
        }

        return $this->occurred_time_label ?: '-';
    }
}
