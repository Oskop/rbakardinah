<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    $user = auth()->user();
    if ($user) {
        if ($user->role === 'Administrator') return redirect()->route('admin.dashboard');
        if ($user->role === 'Supervisor') return redirect()->route('supervisor.dashboard');
        if ($user->role === 'Operator') return redirect()->route('operator.dashboard');
    }
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'role:Administrator'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::resource('users', \App\Http\Controllers\Admin\UserController::class);
    Route::resource('units', \App\Http\Controllers\UnitController::class);
    Route::get('units/{unit}/sub-units', [\App\Http\Controllers\Admin\SubUnitController::class, 'getByUnit'])->name('units.sub-units');
    Route::resource('sub-units', \App\Http\Controllers\Admin\SubUnitController::class);
    Route::get('org-chart', [\App\Http\Controllers\Admin\OrgChartController::class, 'index'])->name('org-chart.index');
    Route::resource('kelompok-belanja', \App\Http\Controllers\KelompokBelanjaController::class);
    Route::resource('account-codes', \App\Http\Controllers\AccountCodeController::class);
    Route::post('sub-unit-account-codes/copy-year', [\App\Http\Controllers\Admin\SubUnitAccountCodeController::class, 'copyYear'])->name('sub-unit-account-codes.copy-year');
    Route::post('sub-unit-account-codes/bulk-store', [\App\Http\Controllers\Admin\SubUnitAccountCodeController::class, 'bulkStore'])->name('sub-unit-account-codes.bulk-store');
    Route::resource('sub-unit-account-codes', \App\Http\Controllers\Admin\SubUnitAccountCodeController::class)->except(['show', 'create', 'edit']);
    Route::resource('periods', \App\Http\Controllers\RbaPeriodController::class);
    Route::get('headers/{header}/print-preview', [\App\Http\Controllers\RbaHeaderController::class, 'printPreview'])->name('headers.print-preview');
    Route::get('headers/{header}/print-preview-final', [\App\Http\Controllers\RbaHeaderController::class, 'printPreviewFinal'])->name('headers.print-preview-final');
    Route::resource('headers', \App\Http\Controllers\RbaHeaderController::class);
    Route::post('headers/{header}/toggle-status', [\App\Http\Controllers\RbaHeaderController::class, 'toggleStatus'])->name('headers.toggle-status');
    Route::post('headers/{header}/sync-unit-statuses', [\App\Http\Controllers\RbaHeaderController::class, 'syncUnitStatuses'])->name('headers.sync-unit-statuses');
    Route::post('submissions/{submission}/sync-status', [\App\Http\Controllers\RbaHeaderController::class, 'syncSingleSubmissionStatus'])->name('submissions.sync-status');
    Route::get('headers/{header}/pagu', [\App\Http\Controllers\Admin\RbaAccountPaguController::class, 'index'])->name('headers.pagu.index');
    Route::post('headers/{header}/pagu', [\App\Http\Controllers\Admin\RbaAccountPaguController::class, 'store'])->name('headers.pagu.store');
    Route::delete('headers/{header}/pagu/{accountCode}', [\App\Http\Controllers\Admin\RbaAccountPaguController::class, 'destroy'])->name('headers.pagu.destroy');
    Route::resource('logs', \App\Http\Controllers\Admin\ActivityLogController::class)->only(['index', 'show']);
    Route::get('api-logs', [\App\Http\Controllers\Admin\ApiAccessLogController::class, 'index'])->name('api-logs.index');
    Route::get('api-logs/{apiLog}', [\App\Http\Controllers\Admin\ApiAccessLogController::class, 'show'])->name('api-logs.show');
    Route::post('api-logs/prune', [\App\Http\Controllers\Admin\ApiAccessLogController::class, 'prune'])->name('api-logs.prune');

    // Hard Delete Archives (Recycle Bin & Safe Restore)
    Route::get('archives', [\App\Http\Controllers\Admin\HardDeleteArchiveController::class, 'index'])->name('archives.index');
    Route::get('archives/{archive}', [\App\Http\Controllers\Admin\HardDeleteArchiveController::class, 'show'])->name('archives.show');
    Route::post('archives/{archive}/restore', [\App\Http\Controllers\Admin\HardDeleteArchiveController::class, 'restore'])->name('archives.restore');

    // System Settings Routes (Pengaturan Sistem & Kebijakan Keamanan)
    Route::get('settings', [\App\Http\Controllers\Admin\SystemSettingController::class, 'index'])->name('settings.index');
    Route::post('settings', [\App\Http\Controllers\Admin\SystemSettingController::class, 'update'])->name('settings.update');

    // Notification Gateway, Events, User Preferences & Delivery Logs Routes
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'index'])->name('index');
        Route::post('/settings', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'updateSettings'])->name('settings.update');
        Route::post('/test-send', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'sendTest'])->name('test-send');
        Route::post('/events/{event}/toggle', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'toggleEvent'])->name('events.toggle');
        Route::put('/events/{event}', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'updateEventTemplate'])->name('events.update');
        Route::get('/users/{user}', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'editUser'])->name('users.edit');
        Route::put('/users/{user}/preferences', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'updateUserPreferences'])->name('users.preferences.update');
        Route::post('/users/{user}/recipients', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'storeUserRecipient'])->name('users.recipients.store');
        Route::post('/users/{user}/recipients/{recipient}/toggle', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'toggleUserRecipient'])->name('users.recipients.toggle');
        Route::post('/users/{user}/recipients/{recipient}/primary', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'setPrimaryUserRecipient'])->name('users.recipients.primary');
        Route::delete('/users/{user}/recipients/{recipient}', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'destroyUserRecipient'])->name('users.recipients.destroy');
        Route::get('/logs/{notificationLog}', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'showLog'])->name('logs.show');
        Route::post('/logs/{notificationLog}/retry', [\App\Http\Controllers\Admin\NotificationManagementController::class, 'retryLog'])->name('logs.retry');
    });

    // Announcements Management Routes
    Route::post('announcements/{announcement}/toggle-active', [\App\Http\Controllers\Admin\AnnouncementController::class, 'toggleActive'])->name('announcements.toggle-active');
    Route::post('announcements/{announcement}/force-end', [\App\Http\Controllers\Admin\AnnouncementController::class, 'forceEnd'])->name('announcements.force-end');
    Route::post('announcements/{announcement}/reshow', [\App\Http\Controllers\Admin\AnnouncementController::class, 'reshow'])->name('announcements.reshow');
    Route::resource('announcements', \App\Http\Controllers\Admin\AnnouncementController::class);

    // Performance Indicators Routes (Indikator Kinerja)
    Route::post('performance-indicators/{performance_indicator}/toggle-status', [\App\Http\Controllers\Admin\PerformanceIndicatorController::class, 'toggleStatus'])->name('performance-indicators.toggle-status');
    Route::post('performance-indicators/{performance_indicator}/targets/{year}', [\App\Http\Controllers\Admin\PerformanceIndicatorController::class, 'updateTarget'])->name('performance-indicators.targets.update');
    Route::post('performance-indicators/{performance_indicator}/targets-batch', [\App\Http\Controllers\Admin\PerformanceIndicatorController::class, 'batchUpdateTargets'])->name('performance-indicators.targets.batch');
    Route::get('performance-indicators/{performance_indicator}/targets/{year}/history', [\App\Http\Controllers\Admin\PerformanceIndicatorController::class, 'targetHistory'])->name('performance-indicators.targets.history');
    Route::resource('performance-indicators', \App\Http\Controllers\Admin\PerformanceIndicatorController::class);

    // Documentation Management Routes
    Route::get('documentation', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'index'])->name('documentation.index');
    Route::get('documentation/versions/create', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'createVersion'])->name('documentation.versions.create');
    Route::post('documentation/versions', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'storeVersion'])->name('documentation.versions.store');
    Route::get('documentation/versions/{version}/edit', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'editVersion'])->name('documentation.versions.edit');
    Route::put('documentation/versions/{version}', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'updateVersion'])->name('documentation.versions.update');
    Route::delete('documentation/versions/{version}', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'destroyVersion'])->name('documentation.versions.destroy');
    Route::post('documentation/versions/{version}/set-active', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'setActive'])->name('documentation.versions.set-active');
    Route::get('documentation/versions/{version}/articles', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'articles'])->name('documentation.articles.index');
    Route::get('documentation/versions/{version}/articles/create', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'createArticle'])->name('documentation.articles.create');
    Route::post('documentation/versions/{version}/articles', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'storeArticle'])->name('documentation.articles.store');
    Route::get('documentation/articles/{article}/edit', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'editArticle'])->name('documentation.articles.edit');
    Route::put('documentation/articles/{article}', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'updateArticle'])->name('documentation.articles.update');
    Route::delete('documentation/articles/{article}', [\App\Http\Controllers\Admin\DocumentationManagementController::class, 'destroyArticle'])->name('documentation.articles.destroy');
});

// Menu Delegasi: Master Barang BMD (Dapat diakses Administrator atau User yang didelegasikan izin 'master_barangs')
Route::middleware(['auth', 'menu_permission:master_barangs'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('master-barangs/api/level6', [\App\Http\Controllers\Admin\MasterBarangController::class, 'getLevel6'])->name('master-barangs.level6');
    Route::resource('master-barangs', \App\Http\Controllers\Admin\MasterBarangController::class);
});

// Menu Delegasi: Bank Inovasi (Dapat diakses Administrator atau User yang didelegasikan izin 'innovations_manage')
Route::middleware(['auth', 'menu_permission:innovations_manage'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('innovations/export-csv', [\App\Http\Controllers\Admin\InnovationController::class, 'exportCsv'])->name('innovations.export-csv');
    Route::post('innovations/{innovation}/toggle-publish', [\App\Http\Controllers\Admin\InnovationController::class, 'togglePublish'])->name('innovations.toggle-publish');
    Route::post('innovations/{innovation}/toggle-featured', [\App\Http\Controllers\Admin\InnovationController::class, 'toggleFeatured'])->name('innovations.toggle-featured');
    Route::get('innovations/{innovation}/documents/{document}/download', [\App\Http\Controllers\Admin\InnovationController::class, 'downloadDocument'])->name('innovations.documents.download');
    Route::resource('innovations', \App\Http\Controllers\Admin\InnovationController::class);
});

// Katalog Publik Bank Inovasi (Tanpa Login — Hanya data dengan is_published = true)
Route::prefix('inovasi')->name('innovations.public.')->group(function () {
    Route::get('/', [\App\Http\Controllers\General\PublicInnovationController::class, 'index'])->name('index');
    Route::get('/{slug}', [\App\Http\Controllers\General\PublicInnovationController::class, 'show'])->name('show');
    Route::get('/{slug}/documents/{document}', [\App\Http\Controllers\General\PublicInnovationController::class, 'downloadDocument'])->name('documents.download');
});

// Public Documentation Reader Routes (No Login Required)
Route::get('documentation', [\App\Http\Controllers\General\DocumentationController::class, 'index'])->name('documentation.index');
Route::get('documentation/pdf/preview/{version}', [\App\Http\Controllers\General\DocumentationController::class, 'previewPdf'])->name('documentation.pdf.preview');
Route::get('documentation/pdf/download/{version}', [\App\Http\Controllers\General\DocumentationController::class, 'downloadPdf'])->name('documentation.pdf.download');
Route::get('documentation/{version}/{slug}', [\App\Http\Controllers\General\DocumentationController::class, 'article'])->name('documentation.article');

// Public REST API Documentation & OpenAPI Specification (No Login Required)
Route::get('api/documentation', [\App\Http\Controllers\Api\ApiDocumentationController::class, 'index'])->name('api.documentation');
Route::get('api/v1/openapi.json', [\App\Http\Controllers\Api\ApiDocumentationController::class, 'openapi'])->name('api.openapi.json');
Route::get('documentation/api', function () {
    return redirect()->route('api.documentation');
});

Route::middleware(['auth', 'role:Supervisor'])->prefix('supervisor')->name('supervisor.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Supervisor\DashboardController::class, 'index'])->name('dashboard');

    Route::resource('users', \App\Http\Controllers\Supervisor\UserController::class);
    Route::get('submissions', [\App\Http\Controllers\Supervisor\ReviewController::class, 'index'])->name('submissions.index');
    Route::get('submissions/{submission}/print-preview', [\App\Http\Controllers\Supervisor\ReviewController::class, 'printPreview'])->name('submissions.print-preview');
    Route::get('submissions/{submission}/print-preview-final', [\App\Http\Controllers\Supervisor\ReviewController::class, 'printPreviewFinal'])->name('submissions.print-preview-final');
    Route::get('submissions/{submission}', [\App\Http\Controllers\Supervisor\ReviewController::class, 'show'])->name('submissions.show');
    Route::post('submissions/{submission}/validate', [\App\Http\Controllers\Supervisor\ReviewController::class, 'validate'])->name('submissions.validate');
    Route::post('details/{detail}/toggle-validation', [\App\Http\Controllers\Supervisor\ReviewController::class, 'toggleDetailValidation'])->name('details.toggle-validation');
    Route::post('details/{detail}/reject', [\App\Http\Controllers\Supervisor\ReviewController::class, 'rejectDetail'])->name('details.reject');
});

Route::get('history/{detail}', [\App\Http\Controllers\General\HistoryController::class, 'show'])
    ->middleware(['auth'])
    ->name('history.show');

Route::get('submissions/{submission}/documents/{type}/history', [\App\Http\Controllers\Operator\DocumentController::class, 'history'])
    ->middleware(['auth'])
    ->name('submissions.documents.history');

Route::middleware(['auth', 'role:Operator'])->prefix('operator')->name('operator.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Operator\DashboardController::class, 'index'])->name('dashboard');

    Route::get('submissions/{submission}/print-preview', [\App\Http\Controllers\Operator\SubmissionController::class, 'printPreview'])->name('submissions.print-preview');
    Route::get('submissions/{submission}/print-preview-final', [\App\Http\Controllers\Operator\SubmissionController::class, 'printPreviewFinal'])->name('submissions.print-preview-final');
    Route::get('submissions/{submission}/export-pdf', [\App\Http\Controllers\Operator\SubmissionController::class, 'exportPdf'])->name('submissions.export-pdf');
    Route::resource('submissions', \App\Http\Controllers\Operator\SubmissionController::class);
    Route::post('submissions/{submission}/submit', [\App\Http\Controllers\Operator\SubmissionController::class, 'submit'])->name('submissions.submit');
    Route::put('submissions/{submission}/background', [\App\Http\Controllers\Operator\SubmissionController::class, 'updateBackground'])->name('submissions.update-background');
    Route::post('submissions/{submission}/documents/upload', [\App\Http\Controllers\Operator\DocumentController::class, 'uploadDocument'])->name('submissions.documents.upload');

    // Berita Acara Asistensi / Desk RBA Routes
    Route::post('submissions/{submission}/berita-acara', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'storeOrUpdate'])->name('submissions.berita-acara.save');
    Route::get('submissions/{submission}/berita-acara/print', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'print'])->name('submissions.berita-acara.print');
    Route::post('submissions/{submission}/berita-acara/upload', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'uploadSignedDocument'])->name('submissions.berita-acara.upload');
    Route::get('submissions/{submission}/berita-acara/history', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'history'])->name('submissions.berita-acara.history');

    Route::resource('details', \App\Http\Controllers\Operator\DetailController::class);
    Route::post('details/{detail}/submit-item', [\App\Http\Controllers\Operator\DetailController::class, 'submitItem'])->name('details.submit-item');
    Route::post('details/{detail}/upload-version', [\App\Http\Controllers\Operator\DetailController::class, 'uploadVersion'])->name('details.upload-version');

    // RKBMD Mutation Routes (Khusus Operator)
    Route::get('rkbmd/api/master-barangs', [\App\Http\Controllers\Operator\RkbmdController::class, 'searchMasterBarangs'])->name('rkbmd.api.master-barangs');
    Route::get('rkbmd/create', [\App\Http\Controllers\Operator\RkbmdController::class, 'create'])->name('rkbmd.create');
    Route::post('rkbmd', [\App\Http\Controllers\Operator\RkbmdController::class, 'store'])->name('rkbmd.store');
    Route::get('rkbmd/{rkbmd}/edit', [\App\Http\Controllers\Operator\RkbmdController::class, 'edit'])->name('rkbmd.edit');
    Route::put('rkbmd/{rkbmd}', [\App\Http\Controllers\Operator\RkbmdController::class, 'update'])->name('rkbmd.update');
    Route::delete('rkbmd/{rkbmd}', [\App\Http\Controllers\Operator\RkbmdController::class, 'destroy'])->name('rkbmd.destroy');
    Route::post('rkbmd/{rkbmd}/reply', [\App\Http\Controllers\Operator\RkbmdController::class, 'reply'])->name('rkbmd.reply');
    Route::put('rkbmd/{rkbmd}/reply', [\App\Http\Controllers\Operator\RkbmdController::class, 'updateReply'])->name('rkbmd.reply.update');
    Route::post('rkbmd/{rkbmd}/forward', [\App\Http\Controllers\Operator\RkbmdController::class, 'forward'])->name('rkbmd.forward');
});

// RKBMD Read-Only Shared Routes (Dapat diakses oleh Operator, Supervisor, dan Administrator)
Route::middleware(['auth', 'role:Operator,Supervisor,Administrator'])->group(function () {
    Route::get('rkbmd', [\App\Http\Controllers\Operator\RkbmdController::class, 'index'])->name('rkbmd.index');
    Route::get('rkbmd/{rkbmd}', [\App\Http\Controllers\Operator\RkbmdController::class, 'show'])->name('rkbmd.show');

    // Alias backward compatibility untuk operator.rkbmd.index dan operator.rkbmd.show
    Route::get('operator/rkbmd', [\App\Http\Controllers\Operator\RkbmdController::class, 'index'])->name('operator.rkbmd.index');
    Route::get('operator/rkbmd/{rkbmd}', [\App\Http\Controllers\Operator\RkbmdController::class, 'show'])->name('operator.rkbmd.show');

    // Manajemen Risiko Sub Unit (Operator berizin khusus input; Operator non-izin & Supervisor pantau; Administrator penuh)
    Route::prefix('manajemen-risiko')->name('risk-management.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'index'])->name('index');
        Route::post('/worksheets', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'store'])->name('worksheets.store');
        Route::get('/worksheets/{worksheet}', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'show'])->name('worksheets.show');
        Route::put('/worksheets/{worksheet}', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'update'])->name('worksheets.update');
        Route::delete('/worksheets/{worksheet}', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'destroy'])->name('worksheets.destroy');
        Route::post('/worksheets/{worksheet}/clone', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'cloneFromPrevious'])->name('worksheets.clone');
        Route::get('/worksheets/{worksheet}/pdf', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'exportPdf'])->name('worksheets.pdf');
        Route::get('/worksheets/{worksheet}/csv', [\App\Http\Controllers\RiskManagement\RiskWorksheetController::class, 'exportCsv'])->name('worksheets.csv');

        Route::post('/worksheets/{worksheet}/jobs', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'storeJob'])->name('jobs.store');
        Route::put('/jobs/{job}', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'updateJob'])->name('jobs.update');
        Route::delete('/jobs/{job}', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'destroyJob'])->name('jobs.destroy');

        Route::post('/jobs/{job}/stages', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'storeStage'])->name('stages.store');
        Route::put('/stages/{stage}', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'updateStage'])->name('stages.update');
        Route::delete('/stages/{stage}', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'destroyStage'])->name('stages.destroy');

        Route::post('/stages/{stage}/risks', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'storeRiskItem'])->name('risks.store');
        Route::put('/risks/{riskItem}', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'updateRiskItem'])->name('risks.update');
        Route::delete('/risks/{riskItem}', [\App\Http\Controllers\RiskManagement\RiskStructureController::class, 'destroyRiskItem'])->name('risks.destroy');

        Route::get('/risks/{riskItem}', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'show'])->name('risks.show');
        Route::put('/risks/{riskItem}/analysis', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'syncAnalysis'])->name('risks.analysis.sync');
        Route::put('/risks/{riskItem}/controls', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'syncControls'])->name('risks.controls.sync');
        Route::put('/risks/{riskItem}/treatments', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'syncTreatments'])->name('risks.treatments.sync');
        Route::put('/risks/{riskItem}/monitorings', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'syncMonitorings'])->name('risks.monitorings.sync');

        Route::post('/risks/{riskItem}/incidents', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'storeIncident'])->name('incidents.store');
        Route::put('/incidents/{incident}', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'updateIncident'])->name('incidents.update');
        Route::delete('/incidents/{incident}', [\App\Http\Controllers\RiskManagement\RiskDetailController::class, 'destroyIncident'])->name('incidents.destroy');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('submissions/{submission}/berita-acara/print', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'print'])->name('submissions.berita-acara.print');
    Route::get('submissions/{submission}/berita-acara/print-alias', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'print'])->name('berita-acara.print');
    Route::get('submissions/{submission}/berita-acara/history', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'history'])->name('submissions.berita-acara.history');
    Route::get('submissions/{submission}/berita-acara/history-alias', [\App\Http\Controllers\Operator\DeskVerificationController::class, 'history'])->name('berita-acara.history');
    Route::get('/reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Preferensi Notifikasi Pribadi (Self-Service per User)
    Route::prefix('profile/notifications')->name('profile.notifications.')->group(function () {
        Route::put('/preferences', [\App\Http\Controllers\NotificationPreferenceController::class, 'updatePreferences'])->name('preferences.update');
        Route::post('/recipients', [\App\Http\Controllers\NotificationPreferenceController::class, 'storeRecipient'])->name('recipients.store');
        Route::post('/recipients/{recipient}/toggle', [\App\Http\Controllers\NotificationPreferenceController::class, 'toggleRecipient'])->name('recipients.toggle');
        Route::post('/recipients/{recipient}/primary', [\App\Http\Controllers\NotificationPreferenceController::class, 'setPrimaryRecipient'])->name('recipients.primary');
        Route::delete('/recipients/{recipient}', [\App\Http\Controllers\NotificationPreferenceController::class, 'destroyRecipient'])->name('recipients.destroy');
    });
});

Route::get('/storage/{path}', function (string $path) {
    $filePath = storage_path('app/public/' . $path);
    if (!file_exists($filePath)) {
        abort(404, 'Dokumen file tidak ditemukan di server.');
    }
    return response()->file($filePath);
})->where('path', '.*')->name('storage.file');

require __DIR__ . '/auth.php';
