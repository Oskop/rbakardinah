<?php

namespace App\Services\Innovations;

use App\Models\Innovation;
use App\Models\InnovationCollaboration;
use App\Models\InnovationDocument;
use App\Models\InnovationMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class InnovationService
{
    /**
     * Buat slug unik berbasis judul atau input slug manual.
     */
    public function generateUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($source);
        if ($baseSlug === '') {
            $baseSlug = 'inovasi';
        }

        $slug = $baseSlug;
        $counter = 2;

        while (
            Innovation::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * Normalisasi string launch_date parsial ISO-8601 (YYYY / YYYY-MM / YYYY-MM-DD / null).
     */
    public function normalizeLaunchDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Ambil daftar tahun peluncuran unik secara database-agnostic (MySQL & SQLite).
     *
     * @return array<int>
     */
    public function getAvailableLaunchYears(bool $publishedOnly = false): array
    {
        return Innovation::query()
            ->when($publishedOnly, fn($q) => $q->published())
            ->whereNotNull('launch_date')
            ->where('launch_date', '!=', '')
            ->selectRaw('DISTINCT SUBSTR(launch_date, 1, 4) as launch_year_str')
            ->orderByDesc('launch_year_str')
            ->pluck('launch_year_str')
            ->filter(fn($yr) => is_string($yr) && strlen($yr) === 4 && ctype_digit($yr))
            ->map(fn($yr) => (int) $yr)
            ->values()
            ->all();
    }

    /**
     * Simpan inovasi baru beserta media gambar (disk public), pustaka PDF (disk local privat),
     * dan pemetaan kerjasama/integrasi M:N dalam satu transaksi atomik.
     */
    public function create(array $data, array $files, User $actor): Innovation
    {
        $uploadedPublicFiles = [];
        $uploadedPrivateFiles = [];

        try {
            return DB::transaction(function () use ($data, $files, $actor, &$uploadedPublicFiles, &$uploadedPrivateFiles) {
                $slugSource = !empty($data['slug']) ? (string) $data['slug'] : (string) $data['title'];

                $innovation = Innovation::create([
                    'slug' => $this->generateUniqueSlug($slugSource),
                    'title' => trim((string) $data['title']),
                    'short_name' => $this->nullableTrim($data['short_name'] ?? null),
                    'innovation_type' => $this->nullableTrim($data['innovation_type'] ?? null),
                    'summary' => $this->nullableTrim($data['summary'] ?? null),
                    'description' => $this->nullableTrim($data['description'] ?? null),
                    'launch_date' => $this->normalizeLaunchDate($data['launch_date'] ?? null),
                    'issues' => $this->nullableTrim($data['issues'] ?? null),
                    'notes' => $this->nullableTrim($data['notes'] ?? null),
                    'pic_name' => $this->nullableTrim($data['pic_name'] ?? null),
                    'unit_id' => !empty($data['unit_id']) ? (int) $data['unit_id'] : null,
                    'sub_unit_id' => !empty($data['sub_unit_id']) ? (int) $data['sub_unit_id'] : null,
                    'operational_status' => $this->nullableTrim($data['operational_status'] ?? 'aktif') ?? 'aktif',
                    'external_url' => $this->nullableTrim($data['external_url'] ?? null),
                    'is_published' => (bool) ($data['is_published'] ?? false),
                    'is_featured' => (bool) ($data['is_featured'] ?? false),
                    'show_issues_publicly' => (bool) ($data['show_issues_publicly'] ?? false),
                    'display_order' => (int) ($data['display_order'] ?? 0),
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                // 1. Logo & Banner (disk public)
                $logoFile = $files['logo'] ?? null;
                if ($logoFile instanceof UploadedFile) {
                    $path = $this->storePublicFile($logoFile, "innovations/{$innovation->id}/logo");
                    $uploadedPublicFiles[] = $path;
                    $innovation->logo_path = $path;
                }

                $bannerFile = $files['banner'] ?? null;
                if ($bannerFile instanceof UploadedFile) {
                    $path = $this->storePublicFile($bannerFile, "innovations/{$innovation->id}/banner");
                    $uploadedPublicFiles[] = $path;
                    $innovation->banner_path = $path;
                }

                if ($innovation->isDirty(['logo_path', 'banner_path'])) {
                    $innovation->save();
                }

                // 2. Galeri Media Gambar Baru (disk public)
                $this->storeNewGalleryItems(
                    $innovation,
                    $data['new_gallery'] ?? [],
                    $files['new_gallery'] ?? [],
                    $uploadedPublicFiles
                );

                // 3. Pustaka Dokumen PDF Baru (disk local privat)
                $newDocumentKeyMap = $this->storeNewDocuments(
                    $innovation,
                    $data['new_documents'] ?? [],
                    $files['new_documents'] ?? [],
                    $actor,
                    $uploadedPrivateFiles
                );

                // 4. Kerjasama / Integrasi + Pemetaan M:N ke Dokumen PDF
                $this->syncCollaborations(
                    $innovation,
                    $data['collaborations'] ?? [],
                    $newDocumentKeyMap
                );

                return $innovation->fresh(['unit', 'subUnit', 'media', 'documents', 'collaborations.documents']);
            });
        } catch (Throwable $e) {
            $this->cleanupFiles('public', $uploadedPublicFiles);
            $this->cleanupFiles('local', $uploadedPrivateFiles);
            throw $e;
        }
    }

    /**
     * Perbarui inovasi beserta perubahan gambar, pustaka PDF privat, dan pemetaan M:N kerjasama/integrasi.
     */
    public function update(Innovation $innovation, array $data, array $files, User $actor): Innovation
    {
        $uploadedPublicFiles = [];
        $uploadedPrivateFiles = [];
        $publicFilesToDeleteAfterCommit = [];
        $privateFilesToDeleteAfterCommit = [];

        try {
            $updated = DB::transaction(function () use (
                $innovation,
                $data,
                $files,
                $actor,
                &$uploadedPublicFiles,
                &$uploadedPrivateFiles,
                &$publicFilesToDeleteAfterCommit,
                &$privateFilesToDeleteAfterCommit
            ) {
                $slugSource = !empty($data['slug']) ? (string) $data['slug'] : (string) $data['title'];

                $innovation->fill([
                    'slug' => $this->generateUniqueSlug($slugSource, $innovation->id),
                    'title' => trim((string) $data['title']),
                    'short_name' => $this->nullableTrim($data['short_name'] ?? null),
                    'innovation_type' => $this->nullableTrim($data['innovation_type'] ?? null),
                    'summary' => $this->nullableTrim($data['summary'] ?? null),
                    'description' => $this->nullableTrim($data['description'] ?? null),
                    'launch_date' => $this->normalizeLaunchDate($data['launch_date'] ?? null),
                    'issues' => $this->nullableTrim($data['issues'] ?? null),
                    'notes' => $this->nullableTrim($data['notes'] ?? null),
                    'pic_name' => $this->nullableTrim($data['pic_name'] ?? null),
                    'unit_id' => !empty($data['unit_id']) ? (int) $data['unit_id'] : null,
                    'sub_unit_id' => !empty($data['sub_unit_id']) ? (int) $data['sub_unit_id'] : null,
                    'operational_status' => $this->nullableTrim($data['operational_status'] ?? 'aktif') ?? 'aktif',
                    'external_url' => $this->nullableTrim($data['external_url'] ?? null),
                    'is_published' => (bool) ($data['is_published'] ?? false),
                    'is_featured' => (bool) ($data['is_featured'] ?? false),
                    'show_issues_publicly' => (bool) ($data['show_issues_publicly'] ?? false),
                    'display_order' => (int) ($data['display_order'] ?? 0),
                    'updated_by' => $actor->id,
                ]);

                // 1. Update / Hapus Logo
                $logoFile = $files['logo'] ?? null;
                if ($logoFile instanceof UploadedFile) {
                    if (!empty($innovation->logo_path)) {
                        $publicFilesToDeleteAfterCommit[] = $innovation->logo_path;
                    }
                    $path = $this->storePublicFile($logoFile, "innovations/{$innovation->id}/logo");
                    $uploadedPublicFiles[] = $path;
                    $innovation->logo_path = $path;
                } elseif (!empty($data['remove_logo'])) {
                    if (!empty($innovation->logo_path)) {
                        $publicFilesToDeleteAfterCommit[] = $innovation->logo_path;
                    }
                    $innovation->logo_path = null;
                }

                // 2. Update / Hapus Banner
                $bannerFile = $files['banner'] ?? null;
                if ($bannerFile instanceof UploadedFile) {
                    if (!empty($innovation->banner_path)) {
                        $publicFilesToDeleteAfterCommit[] = $innovation->banner_path;
                    }
                    $path = $this->storePublicFile($bannerFile, "innovations/{$innovation->id}/banner");
                    $uploadedPublicFiles[] = $path;
                    $innovation->banner_path = $path;
                } elseif (!empty($data['remove_banner'])) {
                    if (!empty($innovation->banner_path)) {
                        $publicFilesToDeleteAfterCommit[] = $innovation->banner_path;
                    }
                    $innovation->banner_path = null;
                }

                $innovation->save();

                // 3. Update / Hapus Galeri Media Eksisting
                $deleteMediaIds = array_map('intval', (array) ($data['delete_media_ids'] ?? []));
                $existingMediaMeta = (array) ($data['existing_media'] ?? []);
                foreach ($innovation->media()->get() as $media) {
                    $meta = $existingMediaMeta[$media->id] ?? null;
                    $markedDelete = in_array($media->id, $deleteMediaIds, true)
                        || (is_array($meta) && !empty($meta['_delete']));

                    if ($markedDelete) {
                        $publicFilesToDeleteAfterCommit[] = $media->file_path;
                        $media->delete();
                        continue;
                    }

                    if (is_array($meta)) {
                        $media->update([
                            'media_role' => $this->nullableTrim($meta['media_role'] ?? $media->media_role) ?? 'gallery',
                            'caption' => $this->nullableTrim($meta['caption'] ?? null),
                            'alt_text' => $this->nullableTrim($meta['alt_text'] ?? null),
                            'sort_order' => (int) ($meta['sort_order'] ?? $media->sort_order),
                            'is_public' => array_key_exists('is_public', $meta) ? (bool) $meta['is_public'] : false,
                        ]);
                    }
                }

                // 4. Tambah Galeri Media Baru
                $this->storeNewGalleryItems(
                    $innovation,
                    $data['new_gallery'] ?? [],
                    $files['new_gallery'] ?? [],
                    $uploadedPublicFiles
                );

                // 5. Update / Hapus Dokumen PDF Eksisting (disk local privat)
                $deleteDocumentIds = array_map('intval', (array) ($data['delete_document_ids'] ?? []));
                $existingDocumentsMeta = (array) ($data['existing_documents'] ?? []);
                foreach ($innovation->documents()->get() as $document) {
                    $meta = $existingDocumentsMeta[$document->id] ?? null;
                    $markedDelete = in_array($document->id, $deleteDocumentIds, true)
                        || (is_array($meta) && !empty($meta['_delete']));

                    if ($markedDelete) {
                        $privateFilesToDeleteAfterCommit[] = $document->file_path;
                        $document->delete();
                        continue;
                    }

                    if (is_array($meta)) {
                        $document->update([
                            'title' => trim((string) ($meta['title'] ?? $document->title)) ?: $document->title,
                            'document_number' => $this->nullableTrim($meta['document_number'] ?? null),
                            'document_date' => !empty($meta['document_date']) ? $meta['document_date'] : null,
                            'is_public' => array_key_exists('is_public', $meta) ? (bool) $meta['is_public'] : false,
                        ]);
                    }
                }

                // 6. Tambah Dokumen PDF Baru (disk local privat)
                $newDocumentKeyMap = $this->storeNewDocuments(
                    $innovation,
                    $data['new_documents'] ?? [],
                    $files['new_documents'] ?? [],
                    $actor,
                    $uploadedPrivateFiles
                );

                // 7. Sinkronisasi Kerjasama / Integrasi + Pivot M:N Dokumen PDF
                if (array_key_exists('collaborations', $data) || !empty($data['collaborations_synced'])) {
                    $this->syncCollaborations(
                        $innovation,
                        $data['collaborations'] ?? [],
                        $newDocumentKeyMap
                    );
                }

                return $innovation->fresh(['unit', 'subUnit', 'media', 'documents', 'collaborations.documents']);
            });

            // Hapus berkas lama setelah transaksi commit sukses
            $this->cleanupFiles('public', $publicFilesToDeleteAfterCommit);
            $this->cleanupFiles('local', $privateFilesToDeleteAfterCommit);

            return $updated;
        } catch (Throwable $e) {
            $this->cleanupFiles('public', $uploadedPublicFiles);
            $this->cleanupFiles('local', $uploadedPrivateFiles);
            throw $e;
        }
    }

    /**
     * Hapus inovasi beserta seluruh aset gambar publik & berkas PDF privat secara bersih.
     */
    public function delete(Innovation $innovation): void
    {
        $innovationId = $innovation->id;
        $publicFiles = [];
        $privateFiles = [];

        if (!empty($innovation->logo_path)) {
            $publicFiles[] = $innovation->logo_path;
        }
        if (!empty($innovation->banner_path)) {
            $publicFiles[] = $innovation->banner_path;
        }

        foreach ($innovation->media()->get() as $media) {
            $publicFiles[] = $media->file_path;
        }
        foreach ($innovation->documents()->get() as $doc) {
            $privateFiles[] = $doc->file_path;
        }

        DB::transaction(function () use ($innovation) {
            $innovation->delete();
        });

        $this->cleanupFiles('public', $publicFiles);
        $this->cleanupFiles('local', $privateFiles);

        Storage::disk('public')->deleteDirectory("innovations/{$innovationId}");
        Storage::disk('local')->deleteDirectory("innovations/{$innovationId}");
    }

    /**
     * Simpan berkas galeri baru ke disk public.
     */
    protected function storeNewGalleryItems(
        Innovation $innovation,
        array $galleryMetaList,
        array $galleryFilesList,
        array &$uploadedPublicFiles
    ): void {
        $nextOrder = ((int) $innovation->media()->max('sort_order')) + 1;

        foreach ($galleryFilesList as $index => $fileEntry) {
            $file = $fileEntry instanceof UploadedFile
                ? $fileEntry
                : (is_array($fileEntry) && isset($fileEntry['file']) && $fileEntry['file'] instanceof UploadedFile ? $fileEntry['file'] : null);

            if (!$file) {
                continue;
            }

            $meta = is_array($galleryMetaList[$index] ?? null) ? $galleryMetaList[$index] : [];
            $path = $this->storePublicFile($file, "innovations/{$innovation->id}/gallery");
            $uploadedPublicFiles[] = $path;

            InnovationMedia::create([
                'innovation_id' => $innovation->id,
                'media_role' => $this->nullableTrim($meta['media_role'] ?? 'gallery') ?? 'gallery',
                'file_path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'file_size' => (int) ($file->getSize() ?: 0),
                'mime_type' => $file->getClientMimeType() ?: $file->getMimeType(),
                'caption' => $this->nullableTrim($meta['caption'] ?? null),
                'alt_text' => $this->nullableTrim($meta['alt_text'] ?? null),
                'sort_order' => isset($meta['sort_order']) && $meta['sort_order'] !== '' ? (int) $meta['sort_order'] : $nextOrder++,
                'is_public' => array_key_exists('is_public', $meta) ? (bool) $meta['is_public'] : true,
            ]);
        }
    }

    /**
     * Simpan pustaka PDF baru ke disk local privat dan kembalikan peta client_key => document_id.
     *
     * @return array<string, int>
     */
    protected function storeNewDocuments(
        Innovation $innovation,
        array $docMetaList,
        array $docFilesList,
        User $actor,
        array &$uploadedPrivateFiles
    ): array {
        $keyMap = [];

        foreach ($docFilesList as $index => $fileEntry) {
            $file = $fileEntry instanceof UploadedFile
                ? $fileEntry
                : (is_array($fileEntry) && isset($fileEntry['file']) && $fileEntry['file'] instanceof UploadedFile ? $fileEntry['file'] : null);

            if (!$file) {
                continue;
            }

            $meta = is_array($docMetaList[$index] ?? null) ? $docMetaList[$index] : [];
            $path = $this->storePrivateFile($file, "innovations/{$innovation->id}/documents");
            $uploadedPrivateFiles[] = $path;

            $fallbackTitle = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'Dokumen PDF';

            $doc = InnovationDocument::create([
                'innovation_id' => $innovation->id,
                'title' => $this->nullableTrim($meta['title'] ?? null) ?? $fallbackTitle,
                'document_number' => $this->nullableTrim($meta['document_number'] ?? null),
                'document_date' => !empty($meta['document_date']) ? $meta['document_date'] : null,
                'file_path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'file_size' => (int) ($file->getSize() ?: 0),
                'mime_type' => $file->getClientMimeType() ?: 'application/pdf',
                'is_public' => (bool) ($meta['is_public'] ?? false),
                'uploaded_by' => $actor->id,
            ]);

            // Dukung mapping baik via index numerik ("0", "1") maupun temp_key custom ("new_0")
            $keyMap[(string) $index] = $doc->id;
            if (!empty($meta['temp_key'])) {
                $keyMap[(string) $meta['temp_key']] = $doc->id;
            }
        }

        return $keyMap;
    }

    /**
     * Sinkronisasi baris kerjasama/integrasi beserta relasi M:N ke pustaka PDF inovasi ini.
     *
     * @param  array<string, int>  $newDocumentKeyMap
     */
    protected function syncCollaborations(
        Innovation $innovation,
        array $collaborationsData,
        array $newDocumentKeyMap
    ): void {
        // Pastikan hanya ID dokumen milik inovasi ini yang boleh ditautkan (anti-IDOR)
        $validDocumentIds = $innovation->documents()->pluck('id')->map(fn($id) => (int) $id)->all();
        $validExistingCollabIds = $innovation->collaborations()->pluck('id')->map(fn($id) => (int) $id)->all();

        $retainedIds = [];
        $order = 1;

        foreach ($collaborationsData as $item) {
            if (!is_array($item)) {
                continue;
            }

            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            $existingId = !empty($item['id']) ? (int) $item['id'] : null;
            $payload = [
                'collaboration_type' => $this->nullableTrim($item['collaboration_type'] ?? 'integrasi') ?? 'integrasi',
                'title' => $title,
                'partner_name' => $this->nullableTrim($item['partner_name'] ?? null),
                'description' => $this->nullableTrim($item['description'] ?? null),
                'sort_order' => isset($item['sort_order']) && $item['sort_order'] !== '' ? (int) $item['sort_order'] : $order,
            ];

            if ($existingId && in_array($existingId, $validExistingCollabIds, true)) {
                $collaboration = InnovationCollaboration::where('innovation_id', $innovation->id)->findOrFail($existingId);
                $collaboration->update($payload);
            } else {
                $collaboration = $innovation->collaborations()->create($payload);
            }

            $retainedIds[] = $collaboration->id;
            $order++;

            // Kumpulkan ID PDF eksisting + PDF baru yang diunggah pada submit yang sama
            $linkedDocIds = [];

            foreach ((array) ($item['document_ids'] ?? []) as $docId) {
                $intId = (int) $docId;
                if ($intId > 0 && in_array($intId, $validDocumentIds, true)) {
                    $linkedDocIds[] = $intId;
                }
            }

            foreach ((array) ($item['new_document_indices'] ?? []) as $newKey) {
                $strKey = (string) $newKey;
                if (isset($newDocumentKeyMap[$strKey])) {
                    $linkedDocIds[] = $newDocumentKeyMap[$strKey];
                }
            }

            $collaboration->documents()->sync(array_values(array_unique($linkedDocIds)));
        }

        // Hapus baris kerjasama/integrasi yang dibuang oleh pengguna
        $innovation->collaborations()
            ->when(!empty($retainedIds), fn($q) => $q->whereNotIn('id', $retainedIds))
            ->delete();
    }

    protected function storePublicFile(UploadedFile $file, string $directory): string
    {
        return Storage::disk('public')->putFile($directory, $file);
    }

    protected function storePrivateFile(UploadedFile $file, string $directory): string
    {
        return Storage::disk('local')->putFile($directory, $file);
    }

    protected function cleanupFiles(string $disk, array $paths): void
    {
        foreach ($paths as $path) {
            if (!empty($path) && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    protected function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }
}
