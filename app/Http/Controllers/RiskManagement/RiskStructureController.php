<?php

namespace App\Http\Controllers\RiskManagement;

use App\Http\Controllers\Controller;
use App\Models\RiskItem;
use App\Models\RiskJob;
use App\Models\RiskStage;
use App\Models\RiskWorksheet;
use App\Services\RiskManagement\RiskAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RiskStructureController extends Controller
{
    public function storeJob(Request $request, RiskWorksheet $worksheet, RiskAccessService $access): RedirectResponse
    {
        $user = Auth::user();
        if (!$access->canEditWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menambah Pekerjaan pada Kertas Kerja ini.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);

        $nextOrder = (int) ($worksheet->jobs()->max('order') ?? 0) + 1;

        RiskJob::create([
            'risk_worksheet_id' => $worksheet->id,
            'order' => $nextOrder,
            'name' => trim((string) $request->name),
            'description' => $request->description,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', 'Pekerjaan baru berhasil ditambahkan ke Kertas Kerja.');
    }

    public function updateJob(Request $request, RiskJob $job, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $job->worksheet;
        $user = Auth::user();

        if (!$worksheet || !$access->canEditWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak memiliki izin mengubah Pekerjaan ini.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);

        $job->update([
            'name' => trim((string) $request->name),
            'description' => $request->description,
            'updated_by' => $user->id,
        ]);

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', "Pekerjaan \"{$job->name}\" berhasil diperbarui.");
    }

    public function destroyJob(RiskJob $job, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $job->worksheet;
        if (!$worksheet || !$access->canEditWorksheet(Auth::user(), $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menghapus Pekerjaan ini.');
        }

        $job->delete();

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', 'Pekerjaan berhasil dihapus.');
    }

    public function storeStage(Request $request, RiskJob $job, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $job->worksheet;
        $user = Auth::user();

        if (!$worksheet || !$access->canEditWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menambah Tahap pada Pekerjaan ini.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'initial_risks' => 'nullable|array',
            'initial_risks.*.risk_statement' => 'nullable|string|max:2000',
            'initial_risks.*.is_controllable' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($request, $job, $user) {
            $nextStageOrder = (int) ($job->stages()->max('order') ?? 0) + 1;

            $stage = RiskStage::create([
                'risk_job_id' => $job->id,
                'order' => $nextStageOrder,
                'name' => trim((string) $request->name),
                'description' => $request->description,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $riskOrder = 1;
            foreach ($request->input('initial_risks', []) as $row) {
                $statement = trim((string) ($row['risk_statement'] ?? ''));
                if ($statement === '') {
                    continue;
                }

                RiskItem::create([
                    'risk_stage_id' => $stage->id,
                    'order' => $riskOrder++,
                    'risk_statement' => $statement,
                    'is_controllable' => array_key_exists('is_controllable', $row)
                        ? filter_var($row['is_controllable'], FILTER_VALIDATE_BOOLEAN)
                        : true,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
            }
        });

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', 'Tahap baru berhasil ditambahkan.');
    }

    public function updateStage(Request $request, RiskStage $stage, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $stage->job?->worksheet;
        $user = Auth::user();

        if (!$worksheet || !$access->canEditWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak memiliki izin mengubah Tahap ini.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);

        $stage->update([
            'name' => trim((string) $request->name),
            'description' => $request->description,
            'updated_by' => $user->id,
        ]);

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', "Tahap \"{$stage->name}\" berhasil diperbarui.");
    }

    public function destroyStage(RiskStage $stage, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $stage->job?->worksheet;
        if (!$worksheet || !$access->canEditWorksheet(Auth::user(), $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menghapus Tahap ini.');
        }

        $stage->delete();

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', 'Tahap berhasil dihapus.');
    }

    public function storeRiskItem(Request $request, RiskStage $stage, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $stage->job?->worksheet;
        $user = Auth::user();

        if (!$worksheet || !$access->canEditWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menambahkan Risiko pada Tahap ini.');
        }

        $request->validate([
            'risk_statement' => 'required|string|max:2000',
            'is_controllable' => 'nullable|boolean',
        ]);

        $nextOrder = (int) ($stage->riskItems()->max('order') ?? 0) + 1;

        $riskItem = RiskItem::create([
            'risk_stage_id' => $stage->id,
            'order' => $nextOrder,
            'risk_statement' => trim((string) $request->risk_statement),
            'is_controllable' => $request->has('is_controllable') ? $request->boolean('is_controllable') : true,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        if ($request->boolean('open_detail')) {
            return redirect()
                ->route('risk-management.risks.show', $riskItem)
                ->with('success', 'Risiko baru berhasil ditambahkan. Silakan lengkapi detail analisisnya.');
        }

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', "Risiko baru berhasil ditambahkan pada Tahap \"{$stage->name}\".");
    }

    public function updateRiskItem(Request $request, RiskItem $riskItem, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $riskItem->stage?->job?->worksheet;
        $user = Auth::user();

        if (!$worksheet || !$access->canEditWorksheet($user, $worksheet)) {
            abort(403, 'Anda tidak memiliki izin mengubah item Risiko ini.');
        }

        $request->validate([
            'risk_statement' => 'required|string|max:2000',
            'is_controllable' => 'nullable|boolean',
        ]);

        $riskItem->update([
            'risk_statement' => trim((string) $request->risk_statement),
            'is_controllable' => $request->boolean('is_controllable'),
            'updated_by' => $user->id,
        ]);

        $redirectTo = $request->input('redirect_to') === 'detail'
            ? route('risk-management.risks.show', $riskItem)
            : route('risk-management.worksheets.show', $worksheet);

        return redirect($redirectTo)
            ->with('success', 'Pernyataan Risiko dan status kendali berhasil diperbarui.');
    }

    public function destroyRiskItem(RiskItem $riskItem, RiskAccessService $access): RedirectResponse
    {
        $worksheet = $riskItem->stage?->job?->worksheet;
        if (!$worksheet || !$access->canEditWorksheet(Auth::user(), $worksheet)) {
            abort(403, 'Anda tidak memiliki izin menghapus item Risiko ini.');
        }

        $riskItem->delete();

        return redirect()
            ->route('risk-management.worksheets.show', $worksheet)
            ->with('success', 'Item Risiko berhasil dihapus.');
    }
}
