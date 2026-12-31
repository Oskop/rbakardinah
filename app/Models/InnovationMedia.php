<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InnovationMedia extends Model
{
    protected $table = 'innovation_media';

    protected $fillable = [
        'innovation_id',
        'media_role',
        'file_path',
        'original_filename',
        'file_size',
        'mime_type',
        'caption',
        'alt_text',
        'sort_order',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'sort_order' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    public function innovation(): BelongsTo
    {
        return $this->belongsTo(Innovation::class);
    }

    public function getUrlAttribute(): string
    {
        return url('/storage/' . ltrim($this->file_path, '/'));
    }

    public function getMediaRoleLabelAttribute(): string
    {
        $roles = config('innovations.media_roles', []);
        return $roles[$this->media_role] ?? ucfirst((string) $this->media_role);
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
}
