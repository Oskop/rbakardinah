<?php

namespace App\Models;

use App\Traits\LogsActivity;
use App\Traits\TracksUserAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RiskWorksheet extends Model
{
    use HasFactory, SoftDeletes, LogsActivity, TracksUserAudit;

    protected $fillable = [
        'unit_id',
        'sub_unit_id',
        'year',
        'title',
        'notes',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function subUnit(): BelongsTo
    {
        return $this->belongsTo(SubUnit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(RiskJob::class, 'risk_worksheet_id')
            ->orderBy('order')
            ->orderBy('id');
    }

    public function getOrganizationDisplayAttribute(): string
    {
        if ($this->subUnit && $this->unit) {
            return "{$this->subUnit->name} ({$this->unit->name})";
        }

        return $this->subUnit?->name ?? $this->unit?->name ?? 'Lintas Unit';
    }
}
