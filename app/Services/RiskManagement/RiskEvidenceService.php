<?php

namespace App\Services\RiskManagement;

use App\Models\RiskIncident;
use App\Models\RiskIncidentEvidence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

class RiskEvidenceService
{
    /**
     * Sinkronisasi data dukung bertipe tautan (URL) tanpa menghapus lampiran file jika ada.
     *
     * @param  array<int, array<string, mixed>|string>  $links
     */
    public function syncLinkEvidences(RiskIncident $incident, array $links, ?int $actorId = null): void
    {
        $incident->evidences()->where('evidence_type', RiskIncidentEvidence::TYPE_LINK)->delete();

        $order = 1;
        foreach ($links as $entry) {
            $url = is_array($entry) ? trim((string) ($entry['url'] ?? '')) : trim((string) $entry);
            $title = is_array($entry) ? trim((string) ($entry['title'] ?? '')) : '';

            if ($url === '') {
                continue;
            }

            RiskIncidentEvidence::create([
                'risk_incident_id' => $incident->id,
                'order' => $order++,
                'evidence_type' => RiskIncidentEvidence::TYPE_LINK,
                'title' => $title !== '' ? $title : null,
                'url' => $url,
                'created_by' => $actorId,
            ]);
        }
    }

    /**
     * Abstraksi siap-pakai untuk penambahan fitur unggah banyak berkas di masa depan.
     *
     * @param  array<int, UploadedFile>  $uploadedFiles
     * @return Collection<int, RiskIncidentEvidence>
     */
    public function attachUploadedFiles(
        RiskIncident $incident,
        array $uploadedFiles,
        ?int $actorId = null,
        string $disk = 'public'
    ): Collection {
        $nextOrder = (int) ($incident->evidences()->max('order') ?? 0) + 1;
        $created = collect();

        foreach ($uploadedFiles as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            $storedPath = $file->store('risk_incident_evidences/' . $incident->id, $disk);

            $evidence = RiskIncidentEvidence::create([
                'risk_incident_id' => $incident->id,
                'order' => $nextOrder++,
                'evidence_type' => RiskIncidentEvidence::TYPE_FILE,
                'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'file_path' => $storedPath,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
                'created_by' => $actorId,
            ]);

            $created->push($evidence);
        }

        return $created;
    }
}
