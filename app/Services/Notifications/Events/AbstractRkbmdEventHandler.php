<?php

namespace App\Services\Notifications\Events;

use App\Models\RkbmdSubmission;
use App\Models\User;
use App\Services\Notifications\Contracts\NotificationEventHandlerInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

abstract class AbstractRkbmdEventHandler implements NotificationEventHandlerInterface
{
    /**
     * Validasi subject model agar bertipe RkbmdSubmission dengan relasi yang dimuat.
     */
    protected function resolveRkbmdSubject(Model $subject): RkbmdSubmission
    {
        if (!$subject instanceof RkbmdSubmission) {
            throw new InvalidArgumentException('Subject event RKBMD harus merupakan instance RkbmdSubmission.');
        }

        $subject->loadMissing([
            'applicant.unit',
            'applicant.subUnit',
            'unit',
            'subUnit',
            'targetOperator.unit',
            'targetOperator.subUnit',
            'targetUnit',
            'targetSubUnit',
            'repliedBy',
            'items',
            'histories.actor',
        ]);

        return $subject;
    }

    /**
     * Variabel placeholder standar untuk seluruh event modul RKBMD.
     */
    protected function baseVariables(RkbmdSubmission $rkbmd): array
    {
        $subUnitAsal = $rkbmd->subUnit?->name
            ?? $rkbmd->unit?->name
            ?? '-';

        $subUnitTujuan = $rkbmd->targetSubUnit?->name
            ?? $rkbmd->targetOperator?->subUnit?->name
            ?? $rkbmd->targetUnit?->name
            ?? $rkbmd->targetOperator?->unit?->name
            ?? '-';

        return [
            'nomor_permohonan' => $rkbmd->nomor_permohonan,
            'judul' => $rkbmd->title,
            'tahun' => (string) $rkbmd->year,
            'pemohon' => $rkbmd->applicant?->name ?? 'Operator',
            'sub_unit_asal' => $subUnitAsal,
            'sub_unit_tujuan' => $subUnitTujuan,
            'penerima_tujuan' => $rkbmd->targetOperator?->name ?? '-',
            'jumlah_item' => (string) $rkbmd->items->count(),
            'status' => $rkbmd->status,
            'catatan' => $rkbmd->notes ?: '-',
            'url' => route('rkbmd.show', $rkbmd),
        ];
    }

    /**
     * Kandidat di sisi sub-unit/unit tujuan (PIC, seluruh operator/staf non-PIC sub-unit tujuan, & Supervisor unit tujuan).
     *
     * @return Collection<int, User>
     */
    protected function targetSubUnitCandidates(RkbmdSubmission $rkbmd): Collection
    {
        $targetSubUnitId = $rkbmd->target_sub_unit_id ?? $rkbmd->targetOperator?->sub_unit_id;
        $targetUnitId = $rkbmd->target_unit_id ?? $rkbmd->targetOperator?->unit_id;

        return User::where('is_active', true)
            ->where(function ($q) use ($rkbmd, $targetSubUnitId, $targetUnitId) {
                $q->where('id', $rkbmd->target_operator_id);

                // Operator (termasuk staf non-PIC) di sub-unit kerja tujuan
                if ($targetSubUnitId) {
                    $q->orWhere(function ($subQ) use ($targetSubUnitId) {
                        $subQ->where('role', 'Operator')
                            ->where('sub_unit_id', $targetSubUnitId);
                    });
                } elseif ($targetUnitId) {
                    $q->orWhere(function ($unitQ) use ($targetUnitId) {
                        $unitQ->where('role', 'Operator')
                            ->whereNull('sub_unit_id')
                            ->where('unit_id', $targetUnitId);
                    });
                }

                // Supervisor unit tujuan
                if ($targetUnitId) {
                    $q->orWhere(function ($spvQ) use ($targetUnitId) {
                        $spvQ->where('role', 'Supervisor')
                            ->where('unit_id', $targetUnitId);
                    });
                }
            })
            ->get();
    }

    /**
     * Kandidat di sisi pemohon (pemohon asli, rekan operator satu sub-unit pemohon, & Supervisor unit pemohon).
     *
     * @return Collection<int, User>
     */
    protected function applicantSideCandidates(RkbmdSubmission $rkbmd): Collection
    {
        return User::where('is_active', true)
            ->where(function ($q) use ($rkbmd) {
                $q->where('id', $rkbmd->user_id);

                if ($rkbmd->sub_unit_id) {
                    $q->orWhere(function ($subQ) use ($rkbmd) {
                        $subQ->where('role', 'Operator')
                            ->where('sub_unit_id', $rkbmd->sub_unit_id);
                    });
                } elseif ($rkbmd->unit_id) {
                    $q->orWhere(function ($unitQ) use ($rkbmd) {
                        $unitQ->where('role', 'Operator')
                            ->whereNull('sub_unit_id')
                            ->where('unit_id', $rkbmd->unit_id);
                    });
                }

                if ($rkbmd->unit_id) {
                    $q->orWhere(function ($spvQ) use ($rkbmd) {
                        $spvQ->where('role', 'Supervisor')
                            ->where('unit_id', $rkbmd->unit_id);
                    });
                }
            })
            ->get();
    }

    /**
     * Operator yang pernah mengalihkan berkas RKBMD ini di riwayat pengalihan.
     *
     * @return Collection<int, User>
     */
    protected function forwardingActorsCandidates(RkbmdSubmission $rkbmd): Collection
    {
        $forwarderIds = $rkbmd->histories
            ->where('action', 'Pengalihan')
            ->pluck('from_operator_id')
            ->filter()
            ->unique()
            ->values();

        if ($forwarderIds->isEmpty()) {
            return collect();
        }

        return User::whereIn('id', $forwarderIds)
            ->where('is_active', true)
            ->get();
    }

    /**
     * Seluruh Administrator aktif (hanya akan menerima apabila admin tersebut opt-in).
     *
     * @return Collection<int, User>
     */
    protected function activeAdminCandidates(): Collection
    {
        return User::where('role', 'Administrator')
            ->where('is_active', true)
            ->get();
    }

    /**
     * Gabungkan beberapa koleksi kandidat secara unik dan kecualikan pelaku aksi pemicu.
     *
     * @param  array<int, Collection<int, User>>  $collections
     * @return Collection<int, User>
     */
    protected function filterCandidates(array $collections, array $context = []): Collection
    {
        $actorId = $context['actor_id'] ?? ($context['actor']?->id ?? null);

        $merged = collect();
        foreach ($collections as $collection) {
            $merged = $merged->merge($collection);
        }

        return $merged
            ->unique('id')
            ->filter(function (User $user) use ($actorId) {
                if (!$user->is_active) {
                    return false;
                }

                return $actorId === null || $user->id !== (int) $actorId;
            })
            ->values();
    }
}
