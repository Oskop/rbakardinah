<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskMonitoring extends Model
{
    use HasFactory;

    protected $fillable = [
        'risk_item_id',
        'order',
        'monitoring_method',
        'responsible_name',
        'responsible_user_id',
        'execution_time_label',
        'execution_start_date',
        'execution_end_date',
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

    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }
}
