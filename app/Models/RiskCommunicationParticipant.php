<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskCommunicationParticipant extends Model
{
    use HasFactory;

    public const ROLE_PROVIDER = 'provider';
    public const ROLE_RECEIVER = 'receiver';

    protected $fillable = [
        'risk_treatment_communication_id',
        'order',
        'role_type',
        'participant_name',
        'user_id',
        'sub_unit_id',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }

    public function communication(): BelongsTo
    {
        return $this->belongsTo(RiskTreatmentCommunication::class, 'risk_treatment_communication_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subUnit(): BelongsTo
    {
        return $this->belongsTo(SubUnit::class);
    }
}
