<?php

namespace App\Models;

use App\Support\RiskMatrix;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiskImpact extends Model
{
    use HasFactory;

    protected $fillable = [
        'risk_item_id',
        'order',
        'impact_description',
        'impact_scale',
        'likelihood_scale',
        'risk_score',
        'risk_level',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'impact_scale' => 'integer',
            'likelihood_scale' => 'integer',
            'risk_score' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $impact) {
            $evaluated = RiskMatrix::evaluate(
                (int) $impact->impact_scale,
                (int) $impact->likelihood_scale
            );

            $impact->risk_score = $evaluated['score'];
            $impact->risk_level = $evaluated['level'];
        });

        static::saved(function (self $impact) {
            $impact->riskItem?->syncHighestRiskScore();
        });

        static::deleted(function (self $impact) {
            $impact->riskItem?->syncHighestRiskScore();
        });
    }

    public function riskItem(): BelongsTo
    {
        return $this->belongsTo(RiskItem::class, 'risk_item_id');
    }

    public function affectedParties(): HasMany
    {
        return $this->hasMany(RiskImpactParty::class, 'risk_impact_id')->orderBy('order')->orderBy('id');
    }

    public function getBadgeClassAttribute(): string
    {
        return RiskMatrix::badgeClass($this->risk_level);
    }
}
