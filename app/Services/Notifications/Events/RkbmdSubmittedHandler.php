<?php

namespace App\Services\Notifications\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class RkbmdSubmittedHandler extends AbstractRkbmdEventHandler
{
    public function eventKey(): string
    {
        return 'rkbmd.submitted';
    }

    public function resolveCandidateUsers(Model $subject, array $context = []): Collection
    {
        $rkbmd = $this->resolveRkbmdSubject($subject);

        return $this->filterCandidates([
            $this->targetSubUnitCandidates($rkbmd),
            $this->activeAdminCandidates(),
        ], $context);
    }

    public function buildVariables(Model $subject, array $context = []): array
    {
        $rkbmd = $this->resolveRkbmdSubject($subject);

        return $this->baseVariables($rkbmd);
    }
}
