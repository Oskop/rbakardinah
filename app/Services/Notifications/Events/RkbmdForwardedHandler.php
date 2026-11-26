<?php

namespace App\Services\Notifications\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class RkbmdForwardedHandler extends AbstractRkbmdEventHandler
{
    public function eventKey(): string
    {
        return 'rkbmd.forwarded';
    }

    public function resolveCandidateUsers(Model $subject, array $context = []): Collection
    {
        $rkbmd = $this->resolveRkbmdSubject($subject);

        return $this->filterCandidates([
            $this->targetSubUnitCandidates($rkbmd),
            $this->applicantSideCandidates($rkbmd),
            $this->activeAdminCandidates(),
        ], $context);
    }

    public function buildVariables(Model $subject, array $context = []): array
    {
        $rkbmd = $this->resolveRkbmdSubject($subject);
        $base = $this->baseVariables($rkbmd);

        $latestForward = $rkbmd->histories->where('action', 'Pengalihan')->last();
        $pengalihName = $context['actor']?->name
            ?? $latestForward?->actor?->name
            ?? 'Operator';
        $forwardReason = $context['forward_reason']
            ?? $latestForward?->notes
            ?? '-';

        return array_merge($base, [
            'pengalih' => $pengalihName,
            'alasan_pengalihan' => $forwardReason,
        ]);
    }
}
