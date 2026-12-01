<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskImpactParty extends Model
{
    use HasFactory;

    protected $fillable = [
        'risk_impact_id',
        'order',
        'party_name',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }

    public function impact(): BelongsTo
    {
        return $this->belongsTo(RiskImpact::class, 'risk_impact_id');
    }
}
