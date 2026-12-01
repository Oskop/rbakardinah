<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class RiskIncidentEvidence extends Model
{
    use HasFactory;

    protected $table = 'risk_incident_evidences';

    public const TYPE_LINK = 'link';
    public const TYPE_FILE = 'file';

    protected $fillable = [
        'risk_incident_id',
        'order',
        'evidence_type',
        'title',
        'url',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'file_size' => 'integer',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(RiskIncident::class, 'risk_incident_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isLink(): bool
    {
        return $this->evidence_type === self::TYPE_LINK;
    }

    public function isFile(): bool
    {
        return $this->evidence_type === self::TYPE_FILE;
    }

    public function displayUrl(): ?string
    {
        if ($this->isFile()) {
            return $this->file_path ? Storage::url($this->file_path) : null;
        }

        return $this->url;
    }

    public function displayLabel(): string
    {
        if ($this->title && trim($this->title) !== '') {
            return $this->title;
        }

        if ($this->isFile()) {
            return $this->original_filename ?: 'Berkas Lampiran';
        }

        return (string) $this->url;
    }
}
