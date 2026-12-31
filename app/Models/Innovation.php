<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Innovation extends Model
{
    use LogsActivity;

    /**
     * Regex ISO-8601 parsial: YYYY, YYYY-MM, atau YYYY-MM-DD.
     */
    public const LAUNCH_DATE_REGEX = '/^(\d{4})(?:-(0[1-9]|1[0-2])(?:-(0[1-9]|[12]\d|3[01]))?)?$/';

    protected $fillable = [
        'slug',
        'title',
        'short_name',
        'innovation_type',
        'summary',
        'description',
        'launch_date',
        'issues',
        'notes',
        'pic_name',
        'unit_id',
        'sub_unit_id',
        'operational_status',
        'external_url',
        'logo_path',
        'banner_path',
        'is_published',
        'is_featured',
        'show_issues_publicly',
        'display_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'show_issues_publicly' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    /**
     * Validasi format & kalender tanggal launching parsial ISO-8601.
     */
    public static function isValidPartialLaunchDate(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return true;
        }

        $trimmed = trim($value);
        if (!preg_match(self::LAUNCH_DATE_REGEX, $trimmed, $matches)) {
            return false;
        }

        $year = (int) $matches[1];
        if ($year < 1900 || $year > 2100) {
            return false;
        }

        if (isset($matches[3]) && $matches[3] !== '') {
            $month = (int) $matches[2];
            $day = (int) $matches[3];
            return checkdate($month, $day, $year);
        }

        return true;
    }

    /**
     * Deteksi tingkat presisi nilai launch_date ('day', 'month', 'year', 'none').
     */
    public static function detectLaunchDatePrecision(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return 'none';
        }

        $length = strlen(trim($value));
        return match ($length) {
            10 => 'day',
            7 => 'month',
            4 => 'year',
            default => 'none',
        };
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

    public function media(): HasMany
    {
        return $this->hasMany(InnovationMedia::class)->orderBy('sort_order')->orderBy('id');
    }

    public function publicMedia(): HasMany
    {
        return $this->media()->where('is_public', true);
    }

    public function collaborations(): HasMany
    {
        return $this->hasMany(InnovationCollaboration::class)->orderBy('sort_order')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(InnovationDocument::class)->orderBy('id');
    }

    public function publicDocuments(): HasMany
    {
        return $this->documents()->where('is_public', true);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeByLaunchYear(Builder $query, int|string $year): Builder
    {
        $yearStr = preg_replace('/\D/', '', (string) $year);
        if (strlen($yearStr) !== 4) {
            return $query;
        }

        return $query->where('launch_date', 'like', "{$yearStr}%");
    }

    /**
     * Ekstrak tahun peluncuran secara on-the-fly dari kolom tunggal launch_date.
     */
    public function getLaunchYearAttribute(): ?int
    {
        if (empty($this->launch_date) || strlen($this->launch_date) < 4) {
            return null;
        }

        $yearPart = substr($this->launch_date, 0, 4);
        return ctype_digit($yearPart) ? (int) $yearPart : null;
    }

    /**
     * Presisi tanggal peluncuran ('day', 'month', 'year', 'none').
     */
    public function getLaunchPrecisionAttribute(): string
    {
        return self::detectLaunchDatePrecision($this->launch_date);
    }

    /**
     * Format tampilan tanggal peluncuran Bahasa Indonesia secara on-the-fly.
     */
    public function getLaunchDateDisplayAttribute(): string
    {
        if (empty($this->launch_date)) {
            return '-';
        }

        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $parts = explode('-', $this->launch_date);

        if (count($parts) === 3 && ctype_digit($parts[0]) && ctype_digit($parts[1]) && ctype_digit($parts[2])) {
            $day = (int) $parts[2];
            $month = $months[(int) $parts[1]] ?? $parts[1];
            return "{$day} {$month} {$parts[0]}";
        }

        if (count($parts) === 2 && ctype_digit($parts[0]) && ctype_digit($parts[1])) {
            $month = $months[(int) $parts[1]] ?? $parts[1];
            return "{$month} {$parts[0]}";
        }

        return $this->launch_date;
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (empty($this->logo_path)) {
            return null;
        }

        return url('/storage/' . ltrim($this->logo_path, '/'));
    }

    public function getBannerUrlAttribute(): ?string
    {
        if (empty($this->banner_path)) {
            return null;
        }

        return url('/storage/' . ltrim($this->banner_path, '/'));
    }

    public function getOperationalStatusLabelAttribute(): string
    {
        $statuses = config('innovations.operational_statuses', []);
        return $statuses[$this->operational_status] ?? ucfirst((string) $this->operational_status);
    }

    public function getOperationalStatusBadgeClassAttribute(): string
    {
        return match ($this->operational_status) {
            'aktif' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'manual' => 'bg-amber-50 text-amber-700 border-amber-200',
            'pengembangan' => 'bg-sky-50 text-sky-700 border-sky-200',
            'nonaktif' => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }

    public function getExcerptAttribute(): string
    {
        if (!empty($this->summary)) {
            return $this->summary;
        }

        if (!empty($this->description)) {
            return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($this->description))), 180);
        }

        return 'Belum ada ringkasan inovasi.';
    }

    public function getPublicUrlAttribute(): string
    {
        return route('innovations.public.show', $this->slug);
    }
}
