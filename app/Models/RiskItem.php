<?php

namespace App\Models;

use App\Support\RiskMatrix;
use App\Traits\LogsActivity;
use App\Traits\TracksUserAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RiskItem extends Model
{
    use HasFactory, SoftDeletes, LogsActivity, TracksUserAudit;

    protected $fillable = [
        'risk_stage_id',
        'order',
        'risk_statement',
        'is_controllable',
        'highest_risk_score',
        'highest_risk_level',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'is_controllable' => 'boolean',
            'highest_risk_score' => 'integer',
        ];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(RiskStage::class, 'risk_stage_id');
    }

    public function causes(): HasMany
    {
        return $this->hasMany(RiskCause::class, 'risk_item_id')->orderBy('order')->orderBy('id');
    }

    public function impacts(): HasMany
    {
        return $this->hasMany(RiskImpact::class, 'risk_item_id')->orderBy('order')->orderBy('id');
    }

    public function existingControls(): HasMany
    {
        return $this->hasMany(RiskExistingControl::class, 'risk_item_id')->orderBy('order')->orderBy('id');
    }

    public function controlGaps(): HasMany
    {
        return $this->hasMany(RiskControlGap::class, 'risk_item_id')->orderBy('order')->orderBy('id');
    }

    public function treatmentPlans(): HasMany
    {
        return $this->hasMany(RiskTreatmentPlan::class, 'risk_item_id')->orderBy('order')->orderBy('id');
    }

    public function monitorings(): HasMany
    {
        return $this->hasMany(RiskMonitoring::class, 'risk_item_id')->orderBy('order')->orderBy('id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(RiskIncident::class, 'risk_item_id')->orderByDesc('occurred_at')->orderBy('order')->orderBy('id');
    }

    /**
     * Sinkronisasi nilai skor tertinggi dan tingkat risiko dari seluruh dampak milik risiko ini.
     */
    public function syncHighestRiskScore(): void
    {
        $maxScore = (int) ($this->impacts()->max('risk_score') ?? 0);

        $this->forceFill([
            'highest_risk_score' => $maxScore,
            'highest_risk_level' => $maxScore > 0 ? RiskMatrix::levelForScore($maxScore) : null,
        ])->saveQuietly();
    }

    public function getHighestLevelBadgeClassAttribute(): string
    {
        return RiskMatrix::badgeClass($this->highest_risk_level);
    }
}
