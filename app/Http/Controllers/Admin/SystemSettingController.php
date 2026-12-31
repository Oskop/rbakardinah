<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\ActivityLog;
use Illuminate\Http\Request;

class SystemSettingController extends Controller
{
    /**
     * Tampilkan halaman pengelolaan pengaturan sistem.
     */
    public function index()
    {
        $settings = SystemSetting::with('updatedBy')->get()->keyBy('key');
        $allowRbaDeletion = SystemSetting::isRbaDeletionAllowed();
        $allowPaguWithoutValidation = SystemSetting::isPaguWithoutSupervisorValidationAllowed();

        $recentLogs = ActivityLog::where('model_type', SystemSetting::class)
            ->latest()
            ->take(10)
            ->get();

        return view('admin.settings.index', compact(
            'settings',
            'allowRbaDeletion',
            'allowPaguWithoutValidation',
            'recentLogs'
        ));
    }

    /**
     * Perbarui pengaturan sistem.
     */
    public function update(Request $request)
    {
        $request->validate([
            'allow_rba_deletion' => 'sometimes|boolean',
            'allow_pagu_without_supervisor_validation' => 'sometimes|boolean',
            'redirect_to' => 'nullable|string|max:500',
        ]);

        if (
            !$request->has('allow_rba_deletion')
            && !$request->has('allow_pagu_without_supervisor_validation')
        ) {
            return redirect()
                ->route('admin.settings.index')
                ->with('error', 'Tidak ada pengaturan sistem yang dipilih untuk diperbarui.');
        }

        $messages = [];

        if ($request->has('allow_rba_deletion')) {
            $oldValue = SystemSetting::isRbaDeletionAllowed();
            $newValue = $request->boolean('allow_rba_deletion');

            $setting = SystemSetting::set('allow_rba_deletion', $newValue, auth()->id());

            // Catat ke Activity Log untuk kepatuhan audit BPK
            ActivityLog::create([
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name,
                'user_role' => auth()->user()->role,
                'action' => 'updated',
                'model_type' => SystemSetting::class,
                'model_id' => $setting->id,
                'description' => $newValue
                    ? 'Mengaktifkan izin dan tombol Hapus RBA Header (Mode Pembersihan Aktif)'
                    : 'Menonaktifkan dan mengunci izin/tombol Hapus RBA Header (Mode Aman Terkunci)',
                'old_values' => ['allow_rba_deletion' => $oldValue],
                'new_values' => ['allow_rba_deletion' => $newValue],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $messages[] = $newValue
                ? 'Fitur Hapus RBA diaktifkan! Tombol Hapus RBA kini muncul di halaman daftar RBA Header.'
                : 'Fitur Hapus RBA dikunci! Tombol Hapus RBA kini disembunyikan dan dilindungi.';
        }

        if ($request->has('allow_pagu_without_supervisor_validation')) {
            $oldValue = SystemSetting::isPaguWithoutSupervisorValidationAllowed();
            $newValue = $request->boolean('allow_pagu_without_supervisor_validation');

            $setting = SystemSetting::set('allow_pagu_without_supervisor_validation', $newValue, auth()->id());

            ActivityLog::create([
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name,
                'user_role' => auth()->user()->role,
                'action' => 'updated',
                'model_type' => SystemSetting::class,
                'model_id' => $setting->id,
                'description' => $newValue
                    ? 'Mengaktifkan Mode Fleksibel Penetapan Pagu (Administrator diizinkan menetapkan Pagu tanpa menunggu validasi Supervisor)'
                    : 'Mengembalikan ke Mode Ketat Penetapan Pagu (Wajib validasi Supervisor sebelum Pagu dapat ditetapkan)',
                'old_values' => ['allow_pagu_without_supervisor_validation' => $oldValue],
                'new_values' => ['allow_pagu_without_supervisor_validation' => $newValue],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $messages[] = $newValue
                ? 'Mode Fleksibel Penetapan Pagu diaktifkan! Administrator kini dapat menetapkan Pagu meskipun masih ada usulan yang belum divalidasi Supervisor.'
                : 'Mode Ketat Penetapan Pagu diaktifkan kembali! Seluruh usulan Operator wajib divalidasi Supervisor sebelum Pagu dapat ditetapkan.';
        }

        $redirectTo = $this->resolveSafeRedirectUrl($request->input('redirect_to'));

        return redirect($redirectTo)->with('success', implode(' ', $messages));
    }

    /**
     * Validasi URL redirect agar hanya mengarah ke path internal aplikasi (cegah open redirect).
     */
    protected function resolveSafeRedirectUrl(?string $redirectTo): string
    {
        if (is_string($redirectTo)) {
            $trimmed = trim($redirectTo);
            if ($trimmed !== '' && str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
                return $trimmed;
            }
        }

        return route('admin.settings.index');
    }
}

