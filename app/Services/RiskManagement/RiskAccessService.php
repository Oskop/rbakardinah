<?php

namespace App\Services\RiskManagement;

use App\Models\RiskItem;
use App\Models\RiskWorksheet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class RiskAccessService
{
    public function canViewAllUnits(User $user): bool
    {
        if (!$user->is_active) {
            return false;
        }

        return $user->role === 'Administrator'
            || $user->hasMenuPermission('risk_management_monitor');
    }

    public function canViewWorksheet(User $user, RiskWorksheet $worksheet): bool
    {
        if ($this->canViewAllUnits($user)) {
            return true;
        }

        if ($user->role === 'Supervisor') {
            return $user->unit_id !== null && $worksheet->unit_id === $user->unit_id;
        }

        if ($user->role === 'Operator') {
            if ($worksheet->sub_unit_id !== null) {
                return $user->sub_unit_id === $worksheet->sub_unit_id;
            }

            return $user->unit_id !== null && $worksheet->unit_id === $user->unit_id;
        }

        return false;
    }

    public function canCreateForOrganization(User $user, ?int $unitId, ?int $subUnitId): bool
    {
        if (!$user->is_active) {
            return false;
        }

        if ($user->role === 'Administrator') {
            return true;
        }

        if (!$user->canManageRisk()) {
            return false;
        }

        if ($subUnitId !== null) {
            return $user->sub_unit_id === $subUnitId;
        }

        return $user->sub_unit_id === null && $user->unit_id !== null && $user->unit_id === $unitId;
    }

    public function canEditWorksheet(User $user, RiskWorksheet $worksheet): bool
    {
        if (!$user->is_active) {
            return false;
        }

        if ($user->role === 'Administrator') {
            return true;
        }

        if (!$user->canManageRisk()) {
            return false;
        }

        if ($worksheet->sub_unit_id !== null) {
            return $user->sub_unit_id === $worksheet->sub_unit_id;
        }

        return $user->unit_id !== null && $worksheet->unit_id === $user->unit_id;
    }

    public function canViewRiskItem(User $user, RiskItem $riskItem): bool
    {
        $worksheet = $riskItem->stage?->job?->worksheet;

        return $worksheet ? $this->canViewWorksheet($user, $worksheet) : false;
    }

    public function canEditRiskItem(User $user, RiskItem $riskItem): bool
    {
        $worksheet = $riskItem->stage?->job?->worksheet;

        return $worksheet ? $this->canEditWorksheet($user, $worksheet) : false;
    }

    public function scopeWorksheetsForUser(Builder $query, User $user): Builder
    {
        if ($this->canViewAllUnits($user)) {
            return $query;
        }

        if ($user->role === 'Supervisor') {
            return $user->unit_id
                ? $query->where('unit_id', $user->unit_id)
                : $query->whereRaw('1 = 0');
        }

        if ($user->role === 'Operator') {
            if ($user->sub_unit_id) {
                return $query->where('sub_unit_id', $user->sub_unit_id);
            }

            if ($user->unit_id) {
                return $query->where('unit_id', $user->unit_id)->whereNull('sub_unit_id');
            }
        }

        return $query->whereRaw('1 = 0');
    }

    public function scopeRiskItemsForUser(Builder $query, User $user): Builder
    {
        return $query->whereHas('stage.job.worksheet', function (Builder $wsQuery) use ($user) {
            $this->scopeWorksheetsForUser($wsQuery, $user);
        });
    }
}
