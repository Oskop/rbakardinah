<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class InnovationCollaboration extends Model
{
    protected $fillable = [
        'innovation_id',
        'collaboration_type',
        'title',
        'partner_name',
        'description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function innovation(): BelongsTo
    {
        return $this->belongsTo(Innovation::class);
    }

    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(
            InnovationDocument::class,
            'innovation_collaboration_document',
            'innovation_collaboration_id',
            'innovation_document_id'
        )->withTimestamps()->orderBy('innovation_documents.id');
    }

    public function publicDocuments(): BelongsToMany
    {
        return $this->documents()->where('innovation_documents.is_public', true);
    }

    public function getCollaborationTypeLabelAttribute(): string
    {
        $types = config('innovations.collaboration_types', []);
        return $types[$this->collaboration_type] ?? ucfirst((string) $this->collaboration_type);
    }
}
