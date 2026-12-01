<?php

namespace App\Models;

use App\Traits\LogsActivity;
use App\Traits\TracksUserAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RiskStage extends Model
{
    use HasFactory, SoftDeletes, LogsActivity, TracksUserAudit;

    protected $fillable = [
        'risk_job_id',
        'order',
        'name',
        'description',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(RiskJob::class, 'risk_job_id');
    }

    public function riskItems(): HasMany
    {
        return $this->hasMany(RiskItem::class, 'risk_stage_id')
            ->orderBy('order')
            ->orderBy('id');
    }
}
