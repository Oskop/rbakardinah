<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiskTreatmentPlan extends Model
{
    use HasFactory;

    public const PROGRESS_STATUSES = [
        'planned' => 'Direncanakan',
        'in_progress' => 'Sedang Berjalan',
        'completed' => 'Selesai',
    ];

    protected $fillable = [
        'risk_item_id',
        'order',
        'action_plan',
        'execution_time_label',
        'execution_start_date',
        'execution_end_date',
        'progress_status',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'execution_start_date' => 'date',
            'execution_end_date' => 'date',
        ];
    }

    public function riskItem(): BelongsTo
    {
        return $this->belongsTo(RiskItem::class, 'risk_item_id');
    }

    public function communications(): HasMany
    {
        return $this->hasMany(RiskTreatmentCommunication::class, 'risk_treatment_plan_id')
            ->orderBy('order')
            ->orderBy('id');
    }

    public function getProgressLabelAttribute(): string
    {
        return self::PROGRESS_STATUSES[$this->progress_status] ?? ucfirst((string) $this->progress_status);
    }
}
