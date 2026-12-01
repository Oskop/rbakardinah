<?php

namespace App\Services\RiskManagement;

use App\Models\RiskCause;
use App\Models\RiskCommunicationParticipant;
use App\Models\RiskControlGap;
use App\Models\RiskExistingControl;
use App\Models\RiskImpact;
use App\Models\RiskImpactParty;
use App\Models\RiskItem;
use App\Models\RiskJob;
use App\Models\RiskMonitoring;
use App\Models\RiskStage;
use App\Models\RiskTreatmentCommunication;
use App\Models\RiskTreatmentPlan;
use App\Models\RiskWorksheet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RiskWorksheetService
{
    /**
     * Hitung distribusi sel Matriks 5x5 dari kumpulan RiskImpact milik item yang terlihat.
     *
     * @param  Collection<int, RiskItem>  $riskItems
     * @return array<string, int> Key format "{impact_scale}-{likelihood_scale}" => jumlah dampak/risiko unik
     */
    public function buildMatrixCellCounts(Collection $riskItems): array
    {
        $counts = [];

        foreach ($riskItems as $item) {
            $seenCellsForItem = [];
            foreach ($item->impacts as $impact) {
                $key = "{$impact->impact_scale}-{$impact->likelihood_scale}";
                if (isset($seenCellsForItem[$key])) {
                    continue;
                }
                $seenCellsForItem[$key] = true;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Salin struktur Pekerjaan -> Tahap -> Risiko beserta komponen Rencana & Analisis dari tahun sebelumnya
     * (tidak menyalin riwayat kejadian aktual / RiskIncident).
     */
    public function cloneFromWorksheet(RiskWorksheet $targetWorksheet, RiskWorksheet $sourceWorksheet, ?int $actorId = null): int
    {
        $sourceWorksheet->loadMissing([
            'jobs.stages.riskItems.causes',
            'jobs.stages.riskItems.impacts.affectedParties',
            'jobs.stages.riskItems.existingControls',
            'jobs.stages.riskItems.controlGaps',
            'jobs.stages.riskItems.treatmentPlans.communications.participants',
            'jobs.stages.riskItems.monitorings',
        ]);

        return DB::transaction(function () use ($targetWorksheet, $sourceWorksheet, $actorId) {
            $nextJobOrder = (int) ($targetWorksheet->jobs()->max('order') ?? 0) + 1;
            $copiedRisksCount = 0;

            foreach ($sourceWorksheet->jobs as $sourceJob) {
                $newJob = RiskJob::create([
                    'risk_worksheet_id' => $targetWorksheet->id,
                    'order' => $nextJobOrder++,
                    'name' => $sourceJob->name,
                    'description' => $sourceJob->description,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);

                foreach ($sourceJob->stages as $sourceStage) {
                    $newStage = RiskStage::create([
                        'risk_job_id' => $newJob->id,
                        'order' => $sourceStage->order,
                        'name' => $sourceStage->name,
                        'description' => $sourceStage->description,
                        'created_by' => $actorId,
                        'updated_by' => $actorId,
                    ]);

                    foreach ($sourceStage->riskItems as $sourceRisk) {
                        $newRisk = RiskItem::create([
                            'risk_stage_id' => $newStage->id,
                            'order' => $sourceRisk->order,
                            'risk_statement' => $sourceRisk->risk_statement,
                            'is_controllable' => $sourceRisk->is_controllable,
                            'highest_risk_score' => $sourceRisk->highest_risk_score,
                            'highest_risk_level' => $sourceRisk->highest_risk_level,
                            'created_by' => $actorId,
                            'updated_by' => $actorId,
                        ]);
                        $copiedRisksCount++;

                        foreach ($sourceRisk->causes as $cause) {
                            RiskCause::create([
                                'risk_item_id' => $newRisk->id,
                                'order' => $cause->order,
                                'cause_description' => $cause->cause_description,
                                'source' => $cause->source,
                            ]);
                        }

                        foreach ($sourceRisk->impacts as $impact) {
                            $newImpact = RiskImpact::create([
                                'risk_item_id' => $newRisk->id,
                                'order' => $impact->order,
                                'impact_description' => $impact->impact_description,
                                'impact_scale' => $impact->impact_scale,
                                'likelihood_scale' => $impact->likelihood_scale,
                            ]);

                            foreach ($impact->affectedParties as $party) {
                                RiskImpactParty::create([
                                    'risk_impact_id' => $newImpact->id,
                                    'order' => $party->order,
                                    'party_name' => $party->party_name,
                                ]);
                            }
                        }

                        foreach ($sourceRisk->existingControls as $control) {
                            RiskExistingControl::create([
                                'risk_item_id' => $newRisk->id,
                                'order' => $control->order,
                                'description' => $control->description,
                            ]);
                        }

                        foreach ($sourceRisk->controlGaps as $gap) {
                            RiskControlGap::create([
                                'risk_item_id' => $newRisk->id,
                                'order' => $gap->order,
                                'description' => $gap->description,
                            ]);
                        }

                        foreach ($sourceRisk->treatmentPlans as $plan) {
                            $newPlan = RiskTreatmentPlan::create([
                                'risk_item_id' => $newRisk->id,
                                'order' => $plan->order,
                                'action_plan' => $plan->action_plan,
                                'execution_time_label' => $plan->execution_time_label,
                                'execution_start_date' => $plan->execution_start_date,
                                'execution_end_date' => $plan->execution_end_date,
                                'progress_status' => 'planned',
                            ]);

                            foreach ($plan->communications as $comm) {
                                $newComm = RiskTreatmentCommunication::create([
                                    'risk_treatment_plan_id' => $newPlan->id,
                                    'order' => $comm->order,
                                    'communication_media' => $comm->communication_media,
                                    'execution_type' => $comm->execution_type,
                                    'execution_time_label' => $comm->execution_time_label,
                                    'execution_date' => $comm->execution_date,
                                    'execution_end_date' => $comm->execution_end_date,
                                ]);

                                foreach ($comm->participants as $participant) {
                                    RiskCommunicationParticipant::create([
                                        'risk_treatment_communication_id' => $newComm->id,
                                        'order' => $participant->order,
                                        'role_type' => $participant->role_type,
                                        'participant_name' => $participant->participant_name,
                                        'user_id' => $participant->user_id,
                                        'sub_unit_id' => $participant->sub_unit_id,
                                    ]);
                                }
                            }
                        }

                        foreach ($sourceRisk->monitorings as $monitoring) {
                            RiskMonitoring::create([
                                'risk_item_id' => $newRisk->id,
                                'order' => $monitoring->order,
                                'monitoring_method' => $monitoring->monitoring_method,
                                'responsible_name' => $monitoring->responsible_name,
                                'responsible_user_id' => $monitoring->responsible_user_id,
                                'execution_time_label' => $monitoring->execution_time_label,
                                'execution_start_date' => $monitoring->execution_start_date,
                                'execution_end_date' => $monitoring->execution_end_date,
                            ]);
                        }
                    }
                }
            }

            return $copiedRisksCount;
        });
    }
}
