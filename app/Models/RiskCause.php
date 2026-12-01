<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskCause extends Model
{
    use HasFactory;

    protected $fillable = [
        'risk_item_id',
        'order',
        'cause_description',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }

    public function riskItem(): BelongsTo
    {
        return $this->belongsTo(RiskItem::class, 'risk_item_id');
    }
}
