<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskIncidentImpact extends Model
{
    use HasFactory;

    protected $fillable = [
        'risk_incident_id',
        'risk_impact_id',
        'order',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(RiskIncident::class, 'risk_incident_id');
    }

    public function riskImpact(): BelongsTo
    {
        return $this->belongsTo(RiskImpact::class, 'risk_impact_id');
    }
}
