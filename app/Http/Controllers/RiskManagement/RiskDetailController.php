<?php

namespace App\Http\Controllers\RiskManagement;

use App\Http\Controllers\Controller;
use App\Models\RiskCause;
use App\Models\RiskCommunicationParticipant;
use App\Models\RiskControlGap;
use App\Models\RiskExistingControl;
use App\Models\RiskImpact;
use App\Models\RiskImpactParty;
use App\Models\RiskIncident;
use App\Models\RiskIncidentCause;
use App\Models\RiskIncidentImpact;
use App\Models\RiskItem;
use App\Models\RiskMonitoring;
use App\Models\RiskTreatmentCommunication;
use App\Models\RiskTreatmentPlan;
use App\Models\SubUnit;
use App\Models\User;
use App\Services\RiskManagement\RiskAccessService;
use App\Services\RiskManagement\RiskEvidenceService;
use App\Support\RiskMatrix;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RiskDetailController extends Controller
{
    public function show(Request $request, RiskItem $riskItem, RiskAccessService $access): View
    {
        $user = Auth::user();
        if (!$access->canViewRiskItem($user, $riskItem)) {
            abort(403, 'Anda tidak berwenang mengakses detail Risiko ini.');
        }

        $riskItem->load([
            'stage.job.worksheet.unit',
            'stage.job.worksheet.subUnit',
            'causes',
            'impacts.affectedParties',
            'existingControls',
            'controlGaps',
            'treatmentPlans.communications.providers',
            'treatmentPlans.communications.receivers',
            'monitorings.responsibleUser',
            'incidents.causes',
            'incidents.impacts',
            'incidents.evidences',
            'incidents.creator',
        ]);

        $worksheet = $riskItem->stage->job->worksheet;
        $canEdit = $access->canEditRiskItem($user, $riskItem);
        $activeTab = $request->input('tab', 'analysis');
        $matrixConfig = RiskMatrix::forFrontend();

        $unitUsers = User::where('is_active', true)
            ->when($worksheet->unit_id, fn($q) => $q->where('unit_id', $worksheet->unit_id))
            ->orderBy('name')
            ->get(['id', 'name', 'jabatan', 'sub_unit_id']);

        $allSubUnits = SubUnit::where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit_id']);

        return view('risk-management.risks.show', compact(
            'riskItem',
            'worksheet',
            'canEdit',
            'activeTab',
            'matrixConfig',
            'unitUsers',
            'allSubUnits'
        ));
    }

    public function syncAnalysis(Request $request, RiskItem $riskItem, RiskAccessService $access): RedirectResponse
    {
        if (!$access->canEditRiskItem(Auth::user(), $riskItem)) {
            abort(403, 'Anda tidak memiliki izin mengubah analisis risiko ini.');
        }

        $request->validate([
            'causes' => 'nullable|array',
            'causes.*.cause_description' => 'required_with:causes|string|max:2000',
            'causes.*.source' => 'required_with:causes|in:' . implode(',', RiskMatrix::CAUSE_SOURCES),
            'impacts' => 'nullable|array',
            'impacts.*.impact_description' => 'required_with:impacts|string|max:2000',
            'impacts.*.impact_scale' => 'required_with:impacts|integer|min:1|max:5',
            'impacts.*.likelihood_scale' => 'required_with:impacts|integer|min:1|max:5',
            'impacts.*.affected_parties' => 'nullable|array',
            'impacts.*.affected_parties.*' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($request, $riskItem) {
            $riskItem->causes()->delete();
            $causeOrder = 1;
            foreach ($request->input('causes', []) as $causeData) {
                $desc = trim((string) ($causeData['cause_description'] ?? ''));
                if ($desc === '') {
                    continue;
                }
                RiskCause::create([
                    'risk_item_id' => $riskItem->id,
                    'order' => $causeOrder++,
                    'cause_description' => $desc,
                    'source' => $causeData['source'] ?? 'Internal',
                ]);
            }

            // Hapus dampak lama lalu buat ulang (risk_score & level dihitung otomatis di hook saving RiskImpact)
            $riskItem->impacts()->delete();
            $impactOrder = 1;
            foreach ($request->input('impacts', []) as $impactData) {
                $desc = trim((string) ($impactData['impact_description'] ?? ''));
                if ($desc === '') {
                    continue;
                }

                $impact = RiskImpact::create([
                    'risk_item_id' => $riskItem->id,
                    'order' => $impactOrder++,
                    'impact_description' => $desc,
                    'impact_scale' => (int) $impactData['impact_scale'],
                    'likelihood_scale' => (int) $impactData['likelihood_scale'],
                ]);

                $partyOrder = 1;
                foreach ($impactData['affected_parties'] ?? [] as $partyRaw) {
                    $partyName = trim((string) $partyRaw);
                    if ($partyName === '') {
                        continue;
                    }
                    RiskImpactParty::create([
                        'risk_impact_id' => $impact->id,
                        'order' => $partyOrder++,
                        'party_name' => $partyName,
                    ]);
                }
            }

            $riskItem->syncHighestRiskScore();
            $riskItem->update(['updated_by' => Auth::id()]);
        });

        return redirect()
            ->route('risk-management.risks.show', ['riskItem' => $riskItem, 'tab' => 'analysis'])
            ->with('success', 'Sebab, Dampak, Skoring (Tabel 9), dan Pihak Terdampak berhasil disimpan.');
    }

    public function syncControls(Request $request, RiskItem $riskItem, RiskAccessService $access): RedirectResponse
    {
        if (!$access->canEditRiskItem(Auth::user(), $riskItem)) {
            abort(403, 'Anda tidak memiliki izin mengubah pengendalian dan celah risiko ini.');
        }

        $request->validate([
            'existing_controls' => 'nullable|array',
            'existing_controls.*' => 'nullable|string|max:2000',
            'control_gaps' => 'nullable|array',
            'control_gaps.*' => 'nullable|string|max:2000',
        ]);

        DB::transaction(function () use ($request, $riskItem) {
            $riskItem->existingControls()->delete();
            $cOrder = 1;
            foreach ($request->input('existing_controls', []) as $row) {
                $text = is_array($row) ? trim((string) ($row['description'] ?? '')) : trim((string) $row);
                if ($text === '') {
                    continue;
                }
                RiskExistingControl::create([
                    'risk_item_id' => $riskItem->id,
                    'order' => $cOrder++,
                    'description' => $text,
                ]);
            }

            $riskItem->controlGaps()->delete();
            $gOrder = 1;
            foreach ($request->input('control_gaps', []) as $row) {
                $text = is_array($row) ? trim((string) ($row['description'] ?? '')) : trim((string) $row);
                if ($text === '') {
                    continue;
                }
                RiskControlGap::create([
                    'risk_item_id' => $riskItem->id,
                    'order' => $gOrder++,
                    'description' => $text,
                ]);
            }

            $riskItem->update(['updated_by' => Auth::id()]);
        });

        return redirect()
            ->route('risk-management.risks.show', ['riskItem' => $riskItem, 'tab' => 'controls'])
            ->with('success', 'Pengendalian Yang Sudah Ada dan Celah Pengendalian berhasil disimpan.');
    }

    public function syncTreatments(Request $request, RiskItem $riskItem, RiskAccessService $access): RedirectResponse
    {
        if (!$access->canEditRiskItem(Auth::user(), $riskItem)) {
            abort(403, 'Anda tidak memiliki izin mengubah Rencana Tindak Pengendalian ini.');
        }

        $request->validate([
            'treatment_plans' => 'nullable|array',
            'treatment_plans.*.action_plan' => 'required_with:treatment_plans|string|max:2000',
            'treatment_plans.*.execution_time_label' => 'required_with:treatment_plans|string|max:255',
            'treatment_plans.*.execution_start_date' => 'nullable|date',
            'treatment_plans.*.execution_end_date' => 'nullable|date|after_or_equal:treatment_plans.*.execution_start_date',
            'treatment_plans.*.progress_status' => 'nullable|in:planned,in_progress,completed',
            'treatment_plans.*.communications' => 'nullable|array',
            'treatment_plans.*.communications.*.communication_media' => 'required_with:treatment_plans.*.communications|string|max:255',
            'treatment_plans.*.communications.*.execution_type' => 'nullable|in:date,date_range,period',
            'treatment_plans.*.communications.*.execution_time_label' => 'nullable|string|max:255',
            'treatment_plans.*.communications.*.execution_date' => 'nullable|date',
            'treatment_plans.*.communications.*.execution_end_date' => 'nullable|date|after_or_equal:treatment_plans.*.communications.*.execution_date',
            'treatment_plans.*.communications.*.providers' => 'nullable|array',
            'treatment_plans.*.communications.*.providers.*' => 'nullable|string|max:255',
            'treatment_plans.*.communications.*.receivers' => 'nullable|array',
            'treatment_plans.*.communications.*.receivers.*' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($request, $riskItem) {
            $riskItem->treatmentPlans()->delete();
            $planOrder = 1;

            foreach ($request->input('treatment_plans', []) as $planData) {
                $actionPlan = trim((string) ($planData['action_plan'] ?? ''));
                if ($actionPlan === '') {
                    continue;
                }

                $plan = RiskTreatmentPlan::create([
                    'risk_item_id' => $riskItem->id,
                    'order' => $planOrder++,
                    'action_plan' => $actionPlan,
                    'execution_time_label' => trim((string) ($planData['execution_time_label'] ?? '-')),
                    'execution_start_date' => !empty($planData['execution_start_date']) ? $planData['execution_start_date'] : null,
                    'execution_end_date' => !empty($planData['execution_end_date']) ? $planData['execution_end_date'] : null,
                    'progress_status' => $planData['progress_status'] ?? 'planned',
                ]);

                $commOrder = 1;
                foreach ($planData['communications'] ?? [] as $commData) {
                    $media = trim((string) ($commData['communication_media'] ?? ''));
                    if ($media === '') {
                        continue;
                    }

                    $execType = $commData['execution_type'] ?? 'period';
                    $execLabel = trim((string) ($commData['execution_time_label'] ?? ''));
                    if ($execLabel === '' && !empty($commData['execution_date'])) {
                        $execLabel = $commData['execution_date']
                            . (!empty($commData['execution_end_date']) ? ' s.d. ' . $commData['execution_end_date'] : '');
                    }

                    $comm = RiskTreatmentCommunication::create([
                        'risk_treatment_plan_id' => $plan->id,
                        'order' => $commOrder++,
                        'communication_media' => $media,
                        'execution_type' => $execType,
                        'execution_time_label' => $execLabel !== '' ? $execLabel : '-',
                        'execution_date' => !empty($commData['execution_date']) ? $commData['execution_date'] : null,
                        'execution_end_date' => !empty($commData['execution_end_date']) ? $commData['execution_end_date'] : null,
                    ]);

                    $provOrder = 1;
                    foreach ($commData['providers'] ?? [] as $provNameRaw) {
                        $provName = trim((string) $provNameRaw);
                        if ($provName === '') {
                            continue;
                        }
                        RiskCommunicationParticipant::create([
                            'risk_treatment_communication_id' => $comm->id,
                            'order' => $provOrder++,
                            'role_type' => RiskCommunicationParticipant::ROLE_PROVIDER,
                            'participant_name' => $provName,
                        ]);
                    }

                    $recvOrder = 1;
                    foreach ($commData['receivers'] ?? [] as $recvNameRaw) {
                        $recvName = trim((string) $recvNameRaw);
                        if ($recvName === '') {
                            continue;
                        }
                        RiskCommunicationParticipant::create([
                            'risk_treatment_communication_id' => $comm->id,
                            'order' => $recvOrder++,
                            'role_type' => RiskCommunicationParticipant::ROLE_RECEIVER,
                            'participant_name' => $recvName,
                        ]);
                    }
                }
            }

            $riskItem->update(['updated_by' => Auth::id()]);
        });

        return redirect()
            ->route('risk-management.risks.show', ['riskItem' => $riskItem, 'tab' => 'treatments'])
            ->with('success', 'Rencana Tindak Pengendalian dan Sarana Komunikasi berhasil disimpan.');
    }

    public function syncMonitorings(Request $request, RiskItem $riskItem, RiskAccessService $access): RedirectResponse
    {
        if (!$access->canEditRiskItem(Auth::user(), $riskItem)) {
            abort(403, 'Anda tidak memiliki izin mengubah metode pemantauan risiko ini.');
        }

        $request->validate([
            'monitorings' => 'nullable|array',
            'monitorings.*.monitoring_method' => 'required_with:monitorings|string|max:2000',
            'monitorings.*.responsible_name' => 'required_with:monitorings|string|max:255',
            'monitorings.*.responsible_user_id' => 'nullable|exists:users,id',
            'monitorings.*.execution_time_label' => 'required_with:monitorings|string|max:255',
            'monitorings.*.execution_start_date' => 'nullable|date',
            'monitorings.*.execution_end_date' => 'nullable|date|after_or_equal:monitorings.*.execution_start_date',
        ]);

        DB::transaction(function () use ($request, $riskItem) {
            $riskItem->monitorings()->delete();
            $order = 1;

            foreach ($request->input('monitorings', []) as $row) {
                $method = trim((string) ($row['monitoring_method'] ?? ''));
                if ($method === '') {
                    continue;
                }

                RiskMonitoring::create([
                    'risk_item_id' => $riskItem->id,
                    'order' => $order++,
                    'monitoring_method' => $method,
                    'responsible_name' => trim((string) $row['responsible_name']),
                    'responsible_user_id' => !empty($row['responsible_user_id']) ? (int) $row['responsible_user_id'] : null,
                    'execution_time_label' => trim((string) $row['execution_time_label']),
                    'execution_start_date' => !empty($row['execution_start_date']) ? $row['execution_start_date'] : null,
                    'execution_end_date' => !empty($row['execution_end_date']) ? $row['execution_end_date'] : null,
                ]);
            }

            $riskItem->update(['updated_by' => Auth::id()]);
        });

        return redirect()
            ->route('risk-management.risks.show', ['riskItem' => $riskItem, 'tab' => 'monitorings'])
            ->with('success', 'Metode Pemantauan, Penanggung Jawab, dan Waktu Pelaksanaan berhasil disimpan.');
    }

    public function storeIncident(
        Request $request,
        RiskItem $riskItem,
        RiskAccessService $access,
        RiskEvidenceService $evidenceService
    ): RedirectResponse {
        $user = Auth::user();
        if (!$access->canEditRiskItem($user, $riskItem)) {
            abort(403, 'Anda tidak memiliki izin mencatat kejadian risiko ini.');
        }

        $this->validateIncidentRequest($request);

        DB::transaction(function () use ($request, $riskItem, $user, $evidenceService) {
            $nextOrder = (int) ($riskItem->incidents()->max('order') ?? 0) + 1;

            $incident = RiskIncident::create([
                'risk_item_id' => $riskItem->id,
                'order' => $nextOrder,
                'occurred_at' => $request->input('occurred_at') ?: null,
                'occurred_time_label' => $request->input('occurred_time_label') ?: null,
                'follow_up_description' => $request->input('follow_up_description'),
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $this->syncIncidentDetails($incident, $request, $evidenceService, $user->id);
        });

        return redirect()
            ->route('risk-management.risks.show', ['riskItem' => $riskItem, 'tab' => 'incidents'])
            ->with('success', 'Catatan Kejadian Aktual (Waktu Kejadian) berhasil ditambahkan.');
    }

    public function updateIncident(
        Request $request,
        RiskIncident $incident,
        RiskAccessService $access,
        RiskEvidenceService $evidenceService
    ): RedirectResponse {
        $riskItem = $incident->riskItem;
        $user = Auth::user();

        if (!$riskItem || !$access->canEditRiskItem($user, $riskItem)) {
            abort(403, 'Anda tidak memiliki izin mengubah catatan kejadian risiko ini.');
        }

        $this->validateIncidentRequest($request);

        DB::transaction(function () use ($request, $incident, $user, $evidenceService) {
            $incident->update([
                'occurred_at' => $request->input('occurred_at') ?: null,
                'occurred_time_label' => $request->input('occurred_time_label') ?: null,
                'follow_up_description' => $request->input('follow_up_description'),
                'updated_by' => $user->id,
            ]);

            $this->syncIncidentDetails($incident, $request, $evidenceService, $user->id);
        });

        return redirect()
            ->route('risk-management.risks.show', ['riskItem' => $riskItem, 'tab' => 'incidents'])
            ->with('success', 'Catatan Kejadian Aktual berhasil diperbarui.');
    }

    public function destroyIncident(RiskIncident $incident, RiskAccessService $access): RedirectResponse
    {
        $riskItem = $incident->riskItem;
        if (!$riskItem || !$access->canEditRiskItem(Auth::user(), $riskItem)) {
            abort(403, 'Anda tidak memiliki izin menghapus catatan kejadian risiko ini.');
        }

        $incident->delete();

        return redirect()
            ->route('risk-management.risks.show', ['riskItem' => $riskItem, 'tab' => 'incidents'])
            ->with('success', 'Catatan Kejadian Aktual berhasil dihapus.');
    }

    protected function validateIncidentRequest(Request $request): void
    {
        $request->validate([
            'occurred_at' => 'nullable|date|required_without:occurred_time_label',
            'occurred_time_label' => 'nullable|string|max:255|required_without:occurred_at',
            'follow_up_description' => 'nullable|string|max:3000',
            'incident_causes' => 'nullable|array',
            'incident_causes.*.description' => 'nullable|string|max:2000',
            'incident_causes.*.risk_cause_id' => 'nullable|exists:risk_causes,id',
            'incident_impacts' => 'nullable|array',
            'incident_impacts.*.description' => 'nullable|string|max:2000',
            'incident_impacts.*.risk_impact_id' => 'nullable|exists:risk_impacts,id',
            'evidence_links' => 'nullable|array',
            'evidence_links.*.title' => 'nullable|string|max:255',
            'evidence_links.*.url' => 'nullable|url|max:2000',
        ]);
    }

    protected function syncIncidentDetails(
        RiskIncident $incident,
        Request $request,
        RiskEvidenceService $evidenceService,
        int $actorId
    ): void {
        $incident->causes()->delete();
        $cOrder = 1;
        foreach ($request->input('incident_causes', []) as $row) {
            $desc = is_array($row) ? trim((string) ($row['description'] ?? '')) : trim((string) $row);
            if ($desc === '') {
                continue;
            }
            RiskIncidentCause::create([
                'risk_incident_id' => $incident->id,
                'risk_cause_id' => is_array($row) && !empty($row['risk_cause_id']) ? (int) $row['risk_cause_id'] : null,
                'order' => $cOrder++,
                'description' => $desc,
            ]);
        }

        $incident->impacts()->delete();
        $iOrder = 1;
        foreach ($request->input('incident_impacts', []) as $row) {
            $desc = is_array($row) ? trim((string) ($row['description'] ?? '')) : trim((string) $row);
            if ($desc === '') {
                continue;
            }
            RiskIncidentImpact::create([
                'risk_incident_id' => $incident->id,
                'risk_impact_id' => is_array($row) && !empty($row['risk_impact_id']) ? (int) $row['risk_impact_id'] : null,
                'order' => $iOrder++,
                'description' => $desc,
            ]);
        }

        $evidenceService->syncLinkEvidences($incident, $request->input('evidence_links', []), $actorId);
    }
}
