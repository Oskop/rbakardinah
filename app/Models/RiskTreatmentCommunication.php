<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiskTreatmentCommunication extends Model
{
    use HasFactory;

    public const EXECUTION_TYPES = [
        'date' => 'Tanggal Tunggal',
        'date_range' => 'Rentang Tanggal',
        'period' => 'Periode / Keterangan Waktu',
    ];

    protected $fillable = [
        'risk_treatment_plan_id',
        'order',
        'communication_media',
        'execution_type',
        'execution_time_label',
        'execution_date',
        'execution_end_date',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'execution_date' => 'date',
            'execution_end_date' => 'date',
        ];
    }

    public function treatmentPlan(): BelongsTo
    {
        return $this->belongsTo(RiskTreatmentPlan::class, 'risk_treatment_plan_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(RiskCommunicationParticipant::class, 'risk_treatment_communication_id')
            ->orderBy('order')
            ->orderBy('id');
    }

    public function providers(): HasMany
    {
        return $this->participants()->where('role_type', RiskCommunicationParticipant::ROLE_PROVIDER);
    }

    public function receivers(): HasMany
    {
        return $this->participants()->where('role_type', RiskCommunicationParticipant::ROLE_RECEIVER);
    }

    public function getFormattedExecutionTimeAttribute(): string
    {
        if ($this->execution_type === 'date' && $this->execution_date) {
            return $this->execution_date->format('d/m/Y');
        }

        if ($this->execution_type === 'date_range' && $this->execution_date && $this->execution_end_date) {
            return $this->execution_date->format('d/m/Y') . ' s.d. ' . $this->execution_end_date->format('d/m/Y');
        }

        return (string) $this->execution_time_label;
    }
}
