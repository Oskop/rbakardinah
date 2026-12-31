<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class InnovationDocument extends Model
{
    protected $fillable = [
        'innovation_id',
        'title',
        'document_number',
        'document_date',
        'file_path',
        'original_filename',
        'file_size',
        'mime_type',
        'is_public',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'file_size' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    public function innovation(): BelongsTo
    {
        return $this->belongsTo(Innovation::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function collaborations(): BelongsToMany
    {
        return $this->belongsToMany(
            InnovationCollaboration::class,
            'innovation_collaboration_document',
            'innovation_document_id',
            'innovation_collaboration_id'
        )->withTimestamps()->orderBy('innovation_collaborations.sort_order');
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) $this->file_size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }

    public function getAdminDownloadUrlAttribute(): string
    {
        return route('admin.innovations.documents.download', [
            'innovation' => $this->innovation_id,
            'document' => $this->id,
        ]);
    }

    public function getPublicDownloadUrlAttribute(): ?string
    {
        if (!$this->is_public || !$this->relationLoaded('innovation') && !$this->innovation) {
            return null;
        }

        $innovation = $this->innovation;
        if (!$innovation || !$innovation->is_published) {
            return null;
        }

        return route('innovations.public.documents.download', [
            'slug' => $innovation->slug,
            'document' => $this->id,
        ]);
    }
}
