<?php

namespace App\Http\Controllers\RiskManagement;

use App\Http\Controllers\Controller;
use App\Models\RiskItem;
use App\Models\RiskWorksheet;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Services\RiskManagement\RiskAccessService;
use App\Services\RiskManagement\RiskWorksheetService;
use App\Support\RiskMatrix;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RiskWorksheetController extends Controller
{
    public function index(
        Request $request,
        RiskAccessService $access,
        RiskWorksheetService $worksheetService
    ): View {
        $user = Auth::user();
        $selectedYear = $request->filled('year') ? (int) $request->year : null;
        $selectedUnitId = $request->filled('unit_id') ? (int) $request->unit_id : null;
        $selectedSubUnitId = $request->filled('sub_unit_id') ? (int) $request->sub_unit_id : null;
        $selectedLevel = $request->input('risk_level');
        $selectedControllable = $request->input('controllable');
        $matrixImpact = $request->filled('matrix_impact') ? (int) $request->matrix_impact : null;
        $matrixLikelihood = $request->filled('matrix_likelihood') ? (int) $request->matrix_likelihood : null;
        $search = trim((string) $request->input('search', ''));

        $worksheetQuery = RiskWorksheet::query()
            ->with(['unit', 'subUnit', 'creator'])
            ->withCount(['jobs']);

        $access->scopeWorksheetsForUser($worksheetQuery, $user);

        if ($selectedYear) {
            $worksheetQuery->where('year', $selectedYear);
        }
        if ($selectedUnitId) {
            $worksheetQuery->where('unit_id', $selectedUnitId);
        }
        if ($selectedSubUnitId) {
            $worksheetQuery->where('sub_unit_id', $selectedSubUnitId);
        }
        if ($search !== '') {
            $worksheetQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('subUnit', fn($sq) => $sq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('jobs', fn($jq) => $jq->where('name', 'like', "%{$search}%"));
            });
        }

        $worksheets = $worksheetQuery
            ->with([
                'jobs.stages.riskItems' => fn($q) => $q->withCount([
                    'causes',
                    'impacts',
                    'treatmentPlans',
                    'monitorings',
                    'incidents',
                ]),
            ])
            ->orderByDesc('year')
            ->orderBy('unit_id')
            ->orderBy('sub_unit_id')
            ->get();

        // Daftar seluruh item risiko yang terlihat pada lingkup filter untuk Matriks 5x5 & Register
        $riskItemQuery = RiskItem::query()
            ->with([
                'stage.job.worksheet.unit',
                'stage.job.worksheet.subUnit',
                'impacts',
            ])
            ->withCount(['causes', 'impacts', 'treatmentPlans', 'monitorings', 'incidents']);

        $access->scopeRiskItemsForUser($riskItemQuery, $user);

        $riskItemQuery->whereHas('stage.job.worksheet', function ($wsQ) use ($selectedYear, $selectedUnitId, $selectedSubUnitId) {
            if ($selectedYear) {
                $wsQ->where('year', $selectedYear);
            }
            if ($selectedUnitId) {
                $wsQ->where('unit_id', $selectedUnitId);
            }
            if ($selectedSubUnitId) {
                $wsQ->where('sub_unit_id', $selectedSubUnitId);
            }
        });

        $allScopedItems = $riskItemQuery->get();
        $matrixCellCounts = $worksheetService->buildMatrixCellCounts($allScopedItems);

        $filteredRiskItems = $allScopedItems->filter(function (RiskItem $item) use (
            $selectedLevel,
            $selectedControllable,
            $matrixImpact,
            $matrixLikelihood,
            $search
        ) {
            if ($selectedLevel && $item->highest_risk_level !== $selectedLevel) {
                return false;
            }

            if ($selectedControllable === '1' && !$item->is_controllable) {
                return false;
            }
            if ($selectedControllable === '0' && $item->is_controllable) {
                return false;
            }

            if ($matrixImpact && $matrixLikelihood) {
                $hasMatchingImpact = $item->impacts->contains(
                    fn($imp) => (int) $imp->impact_scale === $matrixImpact && (int) $imp->likelihood_scale === $matrixLikelihood
                );
                if (!$hasMatchingImpact) {
                    return false;
                }
            }

            if ($search !== '') {
                $haystack = strtolower(
                    ($item->risk_statement ?? '') . ' ' .
                    ($item->stage?->name ?? '') . ' ' .
                    ($item->stage?->job?->name ?? '') . ' ' .
                    ($item->stage?->job?->worksheet?->subUnit?->name ?? '')
                );
                if (!str_contains($haystack, strtolower($search))) {
                    return false;
                }
            }

            return true;
        })->sortByDesc('highest_risk_score')->values();

        // Daftar pilihan filter & opsi buat kertas kerja baru
        $units = $access->canViewAllUnits($user)
            ? Unit::where('is_active', true)->orderBy('name')->get()
            : ($user->unit_id ? Unit::where('id', $user->unit_id)->get() : collect());

        $subUnitsQuery = SubUnit::where('is_active', true)->with('unit')->orderBy('name');
        if (!$access->canViewAllUnits($user)) {
            if ($user->role === 'Supervisor' && $user->unit_id) {
                $subUnitsQuery->where('unit_id', $user->unit_id);
            } elseif ($user->role === 'Operator' && $user->sub_unit_id) {
                $subUnitsQuery->where('id', $user->sub_unit_id);
            } elseif ($user->unit_id) {
                $subUnitsQuery->where('unit_id', $user->unit_id);
            }
        }
        $subUnits = $subUnitsQuery->get();

        $availableYears = RiskWorksheet::query()
            ->tap(fn($q) => $access->scopeWorksheetsForUser($q, $user))
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->push((int) now()->format('Y'))
            ->unique()
            ->sortDesc()
            ->values();

        $metrics = [
            'worksheets' => $worksheets->count(),
            'total_risks' => $allScopedItems->count(),
            'high_risks' => $allScopedItems->whereIn('highest_risk_level', ['Tinggi', 'Sangat Tinggi'])->count(),
            'total_incidents' => $allScopedItems->sum('incidents_count'),
        ];

        $matrixRows = RiskMatrix::gridRows();
        $canCreate = $user->canManageRisk();

        return view('risk-management.index', compact(
            'worksheets',
            'filteredRiskItems',
            'matrixCellCounts',
            'matrixRows',
            'metrics',
            'units',
            'subUnits',
            'availableYears',
            'selectedYear',
            'selectedUnitId',
            'selectedSubUnitId',
            'selectedLevel',
            'selectedControllable',
            'matrixImpact',
            'matrixLikelihood',
            'search',
            'canCreate'
        ));
    }

    public function store(Request $request, RiskAccessService $access): RedirectResponse
    {
        $user = Auth::user();

        $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'sub_unit_id' => 'nullable|exists:sub_units,id',
            'title' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ]);

        if ($user->role === 'Administrator') {
            $subUnit = $request->filled('sub_unit_id')
                ? SubUnit::with('unit')->findOrFail($request->sub_unit_id)
                : null;
            $unitId = $subUnit?->unit_id ?? ($request->filled('unit_id') ? (int) $request->unit_id : $user->unit_id);
            $subUnitId = $subUnit?->id;
        } else {
            $subUnitId = $user->sub_unit_id;
            $unitId = $user->unit_id;
            $subUnit = $subUnitId ? SubUnit::with('unit')->find($subUnitId) : null;
        }

        if (!$access->canCreateForOrganization($user, $unitId, $subUnitId)) {
            abort(403, 'Anda tidak memiliki izin khusus untuk membuat Kertas Kerja Manajemen Risiko pada Sub-Unit ini.');
        }

        $year = (int) $request->year;

        // Periksa jika sudah ada (aktif atau soft-deleted) untuk (sub_unit_id, year)
        $existing = RiskWorksheet::withTrashed()
            ->where('sub_unit_id', $subUnitId)
            ->when($subUnitId === null, fn($q) => $q->where('unit_id', $unitId))
            ->where('year', $year)
            ->first();

        $defaultTitle = $request->filled('title')
            ? trim((string) $request->title)
            : 'Kertas Kerja Manajemen Risiko ' . ($subUnit?->name ?? $user->unit?->name ?? 'Sub Unit') . " Tahun {$year}";

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
                $existing->update([
                    'unit_id' => $unitId,
                    'title' => $defaultTitle,
                    'notes' => $request->notes,
                    'is_active' => true,
                    'updated_by' => $user->id,
                ]);

                return redirect()
                    ->route('risk-management.worksheets.show', $existing)
                    ->with('success', "Kertas Kerja Manajemen Risiko Tahun {$year} berhasil dipulihkan.");
            }

            return redirect()
                ->route('risk-management.worksheets.show', $existing)
                ->with('success', "Kertas Kerja Tahun {$year} sudah tersedia dan dibuka.");
        }

        $worksheet = RiskWorksheet::create([
            'unit_id' => $unitId,
            'sub_unit_id' => $subUnitId,
            'year' => $year,
            'title' => $defaultTitle,
            'notes' => $request->notes,
            'is_active' => true,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', 'Kertas Kerja Manajemen Risiko berhasil dibuat. Silakan tambahkan Pekerjaan, Tahap, dan Risiko.');
    }

    public function show(RiskWorksheet $worksheet, RiskAccessService $access): View
    {
        $user = Auth::user();
        if (!$access->canViewWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak berwenang melihat Kertas Kerja Manajemen Risiko ini.');
        }

        $worksheet->load([
            'unit',
            'subUnit',
            'creator',
            'jobs.stages.riskItems' => fn($q) => $q->withCount([
                'causes',
                'impacts',
                'existingControls',
                'controlGaps',
                'treatmentPlans',
                'monitorings',
                'incidents',
            ]),
        ]);

        $canEdit = $access->canEditWorksheet($user, $worksheet);

        $cloneSources = $canEdit
            ? RiskWorksheet::where('id', '!=', $worksheet->id)
                ->where('sub_unit_id', $worksheet->sub_unit_id)
                ->when($worksheet->sub_unit_id === null, fn($q) => $q->where('unit_id', $worksheet->unit_id))
                ->orderByDesc('year')
                ->get()
            : collect();

        return view('risk-management.worksheets.show', compact('worksheet', 'canEdit', 'cloneSources'));
    }

    public function update(Request $request, RiskWorksheet $worksheet, RiskAccessService $access): RedirectResponse
    {
        if (!$access->canEditWorksheet(Auth::user(), $worksheet)) {
            abort(403, 'Anda tidak memiliki izin mengubah Kertas Kerja Manajemen Risiko ini.');
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ]);

        $worksheet->update([
            'title' => trim((string) $request->title),
            'notes' => $request->notes,
            'updated_by' => Auth::id(),
        ]);

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', 'Informasi Kertas Kerja Manajemen Risiko berhasil diperbarui.');
    }

    public function cloneFromPrevious(
        Request $request,
        RiskWorksheet $worksheet,
        RiskAccessService $access,
        RiskWorksheetService $worksheetService
    ): RedirectResponse {
        $user = Auth::user();
        if (!$access->canEditWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menyalin struktur ke Kertas Kerja ini.');
        }

        $request->validate([
            'source_worksheet_id' => 'required|exists:risk_worksheets,id',
        ]);

        $source = RiskWorksheet::findOrFail($request->source_worksheet_id);

        $sameSubUnit = $worksheet->sub_unit_id !== null
            ? $source->sub_unit_id === $worksheet->sub_unit_id
            : ($source->sub_unit_id === null && $source->unit_id === $worksheet->unit_id);

        if (!$sameSubUnit && $user->role !== 'Administrator') {
            abort(403, 'Hanya dapat menyalin struktur dari Kertas Kerja milik Sub-Unit yang sama.');
        }

        $copiedRisks = $worksheetService->cloneFromWorksheet($worksheet, $source, $user->id);

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', "Berhasil menyalin struktur beserta {$copiedRisks} item risiko dari Tahun {$source->year} (tanpa menyalin log kejadian aktual).");
    }

    public function destroy(RiskWorksheet $worksheet, RiskAccessService $access): RedirectResponse
    {
        if (!$access->canEditWorksheet(Auth::user(), $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menghapus Kertas Kerja ini.');
        }

        $worksheet->delete();

        return redirect()
            ->route('risk-management.index')
            ->with('success', 'Kertas Kerja Manajemen Risiko berhasil dihapus.');
    }

    public function exportPdf(Request $request, RiskWorksheet $worksheet, RiskAccessService $access): View|Response
    {
        if (!$access->canViewWorksheet(Auth::user(), $worksheet)) {
            abort(403, 'Anda tidak berwenang mencetak Kertas Kerja ini.');
        }

        $worksheet->load([
            'unit',
            'subUnit',
            'jobs.stages.riskItems' => function ($q) {
                $q->with([
                    'causes',
                    'impacts.affectedParties',
                    'existingControls',
                    'controlGaps',
                    'treatmentPlans.communications.providers',
                    'treatmentPlans.communications.receivers',
                    'monitorings',
                    'incidents.causes',
                    'incidents.impacts',
                    'incidents.evidences',
                ]);
            },
        ]);

        if ($request->get('format') === 'html') {
            return view('risk-management.worksheets.print', [
                'worksheet' => $worksheet,
                'isPdfRender' => false,
            ]);
        }

        $html = view('risk-management.worksheets.print', [
            'worksheet' => $worksheet,
            'isPdfRender' => true,
        ])->render();

        $tempDir = storage_path('app/mpdf-temp');
        if (!File::isDirectory($tempDir)) {
            File::makeDirectory($tempDir, 0755, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 10,
            'margin_right' => 10,
            'tempDir' => $tempDir,
        ]);

        $mpdf->SetTitle("Kertas Kerja Manajemen Risiko {$worksheet->year}");
        $mpdf->WriteHTML($html);

        $safeSlug = preg_replace('/[^A-Za-z0-9_-]/', '_', $worksheet->subUnit?->name ?? $worksheet->unit?->name ?? 'SubUnit');
        $filename = "Kertas_Kerja_Manajemen_Risiko_{$safeSlug}_{$worksheet->year}.pdf";

        return response($mpdf->Output($filename, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }

    public function exportCsv(RiskWorksheet $worksheet, RiskAccessService $access): StreamedResponse
    {
        if (!$access->canViewWorksheet(Auth::user(), $worksheet)) {
            abort(403, 'Anda tidak berwenang mengekspor Kertas Kerja ini.');
        }

        $worksheet->load([
            'unit',
            'subUnit',
            'jobs.stages.riskItems' => function ($q) {
                $q->with([
                    'causes',
                    'impacts.affectedParties',
                    'existingControls',
                    'controlGaps',
                    'treatmentPlans.communications.providers',
                    'treatmentPlans.communications.receivers',
                    'monitorings',
                    'incidents.causes',
                    'incidents.impacts',
                    'incidents.evidences',
                ]);
            },
        ]);

        $safeSlug = preg_replace('/[^A-Za-z0-9_-]/', '_', $worksheet->subUnit?->name ?? $worksheet->unit?->name ?? 'SubUnit');
        $filename = "Manajemen_Risiko_{$safeSlug}_{$worksheet->year}.csv";

        return response()->streamDownload(function () use ($worksheet) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM agar karakter rapi ketika dibuka langsung di Microsoft Excel
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Tahun',
                'Unit',
                'Sub Unit',
                'Pekerjaan',
                'Tahap',
                'Pernyataan Risiko',
                'Status Kendali',
                'Skor Tertinggi',
                'Tingkat Risiko',
                'Sebab & Sumber',
                'Dampak, Skala, Kemungkinan, Skoring & Pihak Terdampak',
                'Pengendalian Yang Sudah Ada',
                'Celah Pengendalian',
                'Rencana Tindak Pengendalian & Sarana Komunikasi',
                'Pemantauan (Metode, PJ, Waktu)',
                'Kejadian Aktual (Waktu, Sebab/Dampak Aktual, Link Data Dukung, Tindak Lanjut)',
            ], ';');

            foreach ($worksheet->jobs as $job) {
                foreach ($job->stages as $stage) {
                    if ($stage->riskItems->isEmpty()) {
                        fputcsv($handle, [
                            $worksheet->year,
                            $worksheet->unit?->name ?? '-',
                            $worksheet->subUnit?->name ?? '-',
                            $job->name,
                            $stage->name,
                            '-',
                            '-',
                            0,
                            '-',
                            '-',
                            '-',
                            '-',
                            '-',
                            '-',
                            '-',
                            '-',
                        ], ';');
                        continue;
                    }

                    foreach ($stage->riskItems as $risk) {
                        $causesText = $risk->causes->map(
                            fn($c, $i) => ($i + 1) . ". [{$c->source}] {$c->cause_description}"
                        )->implode("\n");

                        $impactsText = $risk->impacts->map(function ($imp, $i) {
                            $parties = $imp->affectedParties->pluck('party_name')->implode(', ');
                            return ($i + 1) . ". {$imp->impact_description} (Dampak: {$imp->impact_scale}, Kemungkinan: {$imp->likelihood_scale}, Skor: {$imp->risk_score} - {$imp->risk_level}" . ($parties ? ", Pihak Terdampak: {$parties}" : '') . ')';
                        })->implode("\n");

                        $controlsText = $risk->existingControls->map(fn($c, $i) => ($i + 1) . ". {$c->description}")->implode("\n");
                        $gapsText = $risk->controlGaps->map(fn($g, $i) => ($i + 1) . ". {$g->description}")->implode("\n");

                        $rtpText = $risk->treatmentPlans->map(function ($rtp, $i) {
                            $comms = $rtp->communications->map(function ($cm, $j) use ($i) {
                                $prov = $cm->providers->pluck('participant_name')->implode(', ');
                                $recv = $cm->receivers->pluck('participant_name')->implode(', ');
                                return "   " . ($i + 1) . '.' . ($j + 1) . " Media: {$cm->communication_media} ({$cm->formatted_execution_time}) | Penyedia: {$prov} | Penerima: {$recv}";
                            })->implode("\n");

                            return ($i + 1) . ". {$rtp->action_plan} [{$rtp->execution_time_label}]" . ($comms ? "\n{$comms}" : '');
                        })->implode("\n");

                        $monText = $risk->monitorings->map(
                            fn($m, $i) => ($i + 1) . ". {$m->monitoring_method} (PJ: {$m->responsible_name}, Waktu: {$m->execution_time_label})"
                        )->implode("\n");

                        $incText = $risk->incidents->map(function ($inc, $i) {
                            $ic = $inc->causes->pluck('description')->implode('; ');
                            $ii = $inc->impacts->pluck('description')->implode('; ');
                            $links = $inc->evidences->map(fn($ev) => $ev->displayUrl())->filter()->implode(', ');
                            return ($i + 1) . ". {$inc->occurred_display} | Sebab: {$ic} | Dampak: {$ii} | Bukti: {$links} | Tindak Lanjut: {$inc->follow_up_description}";
                        })->implode("\n");

                        fputcsv($handle, [
                            $worksheet->year,
                            $worksheet->unit?->name ?? '-',
                            $worksheet->subUnit?->name ?? '-',
                            $job->name,
                            $stage->name,
                            $risk->risk_statement,
                            $risk->is_controllable ? 'Controllable' : 'Uncontrollable',
                            $risk->highest_risk_score,
                            $risk->highest_risk_level ?? '-',
                            $causesText ?: '-',
                            $impactsText ?: '-',
                            $controlsText ?: '-',
                            $gapsText ?: '-',
                            $rtpText ?: '-',
                            $monText ?: '-',
                            $incText ?: '-',
                        ], ';');
                    }
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
