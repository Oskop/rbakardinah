<?php

namespace App\Models;

use App\Traits\LogsActivity;
use App\Traits\TracksUserAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RiskJob extends Model
{
    use HasFactory, SoftDeletes, LogsActivity, TracksUserAudit;

    protected $fillable = [
        'risk_worksheet_id',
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

    public function worksheet(): BelongsTo
    {
        return $this->belongsTo(RiskWorksheet::class, 'risk_worksheet_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(RiskStage::class, 'risk_job_id')
            ->orderBy('order')
            ->orderBy('id');
    }
}
