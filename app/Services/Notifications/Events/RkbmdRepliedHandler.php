<?php

namespace App\Services\Notifications\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class RkbmdRepliedHandler extends AbstractRkbmdEventHandler
{
    public function eventKey(): string
    {
        return 'rkbmd.replied';
    }

    public function resolveCandidateUsers(Model $subject, array $context = []): Collection
    {
        $rkbmd = $this->resolveRkbmdSubject($subject);

        return $this->filterCandidates([
            $this->applicantSideCandidates($rkbmd),
            $this->forwardingActorsCandidates($rkbmd),
            $this->targetSubUnitCandidates($rkbmd),
            $this->activeAdminCandidates(),
        ], $context);
    }

    public function buildVariables(Model $subject, array $context = []): array
    {
        $rkbmd = $this->resolveRkbmdSubject($subject);
        $base = $this->baseVariables($rkbmd);

        return array_merge($base, [
            'penanggap' => $context['actor']?->name ?? $rkbmd->repliedBy?->name ?? 'PIC Tujuan',
            'catatan_balasan' => $context['reply_notes'] ?? $rkbmd->reply_notes ?? '-',
        ]);
    }
}
