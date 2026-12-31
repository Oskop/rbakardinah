<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Innovation;
use App\Models\InnovationDocument;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Services\Innovations\InnovationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InnovationController extends Controller
{
    public function __construct(
        protected InnovationService $innovationService
    ) {}

    public function index(Request $request): View
    {
        $query = Innovation::query()
            ->with(['unit', 'subUnit'])
            ->withCount(['media', 'collaborations', 'documents']);

        if ($request->filled('q')) {
            $keyword = trim((string) $request->input('q'));
            $query->where(function ($sub) use ($keyword) {
                $sub->where('title', 'like', "%{$keyword}%")
                    ->orWhere('short_name', 'like', "%{$keyword}%")
                    ->orWhere('slug', 'like', "%{$keyword}%")
                    ->orWhere('description', 'like', "%{$keyword}%")
                    ->orWhere('pic_name', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('innovation_type', $request->input('type'));
        }

        if ($request->filled('status')) {
            $query->where('operational_status', $request->input('status'));
        }

        if ($request->filled('published') && in_array($request->input('published'), ['0', '1'], true)) {
            $query->where('is_published', $request->input('published') === '1');
        }

        if ($request->filled('featured') && $request->input('featured') === '1') {
            $query->where('is_featured', true);
        }

        if ($request->filled('year')) {
            $query->byLaunchYear($request->input('year'));
        }

        $innovations = $query
            ->orderByDesc('is_published')
            ->orderBy('display_order')
            ->orderByDesc('launch_date')
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => Innovation::count(),
            'published' => Innovation::where('is_published', true)->count(),
            'draft' => Innovation::where('is_published', false)->count(),
            'featured' => Innovation::where('is_featured', true)->count(),
            'documents' => InnovationDocument::count(),
        ];

        $availableYears = $this->innovationService->getAvailableLaunchYears(false);

        return view('admin.innovations.index', [
            'innovations' => $innovations,
            'stats' => $stats,
            'availableYears' => $availableYears,
            'types' => config('innovations.types', []),
            'operationalStatuses' => config('innovations.operational_statuses', []),
            'featureName' => config('innovations.feature_name', 'Bank Inovasi'),
            'menuIcon' => config('innovations.menu_icon', '💡'),
        ]);
    }

    public function create(): View
    {
        return view('admin.innovations.create', array_merge([
            'innovation' => new Innovation([
                'operational_status' => 'aktif',
                'is_published' => false,
                'is_featured' => false,
                'show_issues_publicly' => false,
                'display_order' => ((int) Innovation::max('display_order')) + 1,
            ]),
        ], $this->formReferenceData()));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $innovation = $this->innovationService->create(
            $validated,
            $this->extractUploadedFiles($request),
            $request->user()
        );

        return redirect()
            ->route('admin.innovations.show', $innovation)
            ->with('success', "Data inovasi \"{$innovation->title}\" berhasil ditambahkan.");
    }

    public function show(Innovation $innovation): View
    {
        $innovation->load([
            'unit',
            'subUnit',
            'creator',
            'updater',
            'media',
            'documents.collaborations',
            'documents.uploader',
            'collaborations.documents',
        ]);

        return view('admin.innovations.show', [
            'innovation' => $innovation,
            'featureName' => config('innovations.feature_name', 'Bank Inovasi'),
            'menuIcon' => config('innovations.menu_icon', '💡'),
        ]);
    }

    public function edit(Innovation $innovation): View
    {
        $innovation->load([
            'unit',
            'subUnit',
            'media',
            'documents.collaborations',
            'collaborations.documents',
        ]);

        return view('admin.innovations.edit', array_merge([
            'innovation' => $innovation,
        ], $this->formReferenceData()));
    }

    public function update(Request $request, Innovation $innovation): RedirectResponse
    {
        $validated = $this->validatePayload($request, $innovation);

        $updated = $this->innovationService->update(
            $innovation,
            $validated,
            $this->extractUploadedFiles($request),
            $request->user()
        );

        return redirect()
            ->route('admin.innovations.show', $updated)
            ->with('success', "Data inovasi \"{$updated->title}\" berhasil diperbarui.");
    }

    public function destroy(Innovation $innovation): RedirectResponse
    {
        $title = $innovation->title;
        $this->innovationService->delete($innovation);

        return redirect()
            ->route('admin.innovations.index')
            ->with('success', "Data inovasi \"{$title}\" beserta seluruh berkas terkait berhasil dihapus.");
    }

    public function togglePublish(Request $request, Innovation $innovation): RedirectResponse
    {
        $innovation->update([
            'is_published' => !$innovation->is_published,
            'updated_by' => $request->user()->id,
        ]);

        $message = $innovation->is_published
            ? "Inovasi \"{$innovation->title}\" kini DIPUBLIKASIKAN ke halaman katalog publik dan REST API."
            : "Inovasi \"{$innovation->title}\" dikembalikan ke status DRAFT (disembunyikan dari publik).";

        return redirect()->back()->with('success', $message);
    }

    public function toggleFeatured(Request $request, Innovation $innovation): RedirectResponse
    {
        $innovation->update([
            'is_featured' => !$innovation->is_featured,
            'updated_by' => $request->user()->id,
        ]);

        $message = $innovation->is_featured
            ? "Inovasi \"{$innovation->title}\" ditandai sebagai Inovasi Unggulan."
            : "Status Unggulan untuk inovasi \"{$innovation->title}\" telah dilepas.";

        return redirect()->back()->with('success', $message);
    }

    public function downloadDocument(Request $request, Innovation $innovation, InnovationDocument $document): StreamedResponse
    {
        if ($document->innovation_id !== $innovation->id) {
            abort(404, 'Dokumen tidak ditemukan pada inovasi ini.');
        }

        if (!Storage::disk('local')->exists($document->file_path)) {
            abort(404, 'Berkas PDF tidak ditemukan di penyimpanan server.');
        }

        $filename = $document->original_filename ?: ('dokumen-' . $document->id . '.pdf');
        $headers = [
            'Content-Type' => $document->mime_type ?: 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('inline')) {
            return Storage::disk('local')->response($document->file_path, $filename, $headers);
        }

        return Storage::disk('local')->download($document->file_path, $filename, $headers);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $query = Innovation::query()
            ->with(['collaborations', 'documents'])
            ->orderBy('display_order')
            ->orderBy('title');

        if ($request->filled('type')) {
            $query->where('innovation_type', $request->input('type'));
        }
        if ($request->filled('status')) {
            $query->where('operational_status', $request->input('status'));
        }
        if ($request->filled('published') && in_array($request->input('published'), ['0', '1'], true)) {
            $query->where('is_published', $request->input('published') === '1');
        }
        if ($request->filled('year')) {
            $query->byLaunchYear($request->input('year'));
        }

        $rows = $query->get();
        $filename = 'bank-inovasi-rsud-kardinah-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM agar karakter Indonesia terbaca rapi di Microsoft Excel
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'No',
                'Judul Inovasi',
                'Nama Singkat',
                'Bentuk Inovasi',
                'Penjelasan Inovasi',
                'Tgl Launching',
                'Status Operasional',
                'PIC',
                'Permasalahan',
                'Catatan',
                'Kerjasama / Integrasi',
                'Jumlah PDF',
                'Status Publikasi',
                'Unggulan',
            ]);

            foreach ($rows as $index => $item) {
                $collabText = $item->collaborations
                    ->values()
                    ->map(fn($c, $i) => ($i + 1) . '. ' . $c->title)
                    ->implode("\n");

                fputcsv($handle, [
                    $index + 1,
                    $item->title,
                    $item->short_name ?? '',
                    $item->innovation_type ?? '',
                    $item->description ?? '',
                    $item->launch_date_display,
                    $item->operational_status_label,
                    $item->pic_name ?? '',
                    $item->issues ?? '',
                    $item->notes ?? '',
                    $collabText,
                    $item->documents->count(),
                    $item->is_published ? 'Terpublikasi' : 'Draft',
                    $item->is_featured ? 'Ya' : 'Tidak',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function formReferenceData(): array
    {
        return [
            'units' => Unit::where('is_active', true)->orderBy('name')->get(),
            'subUnits' => SubUnit::where('is_active', true)->orderBy('name')->get(),
            'types' => config('innovations.types', []),
            'operationalStatuses' => config('innovations.operational_statuses', []),
            'collaborationTypes' => config('innovations.collaboration_types', []),
            'mediaRoles' => config('innovations.media_roles', []),
            'featureName' => config('innovations.feature_name', 'Bank Inovasi'),
            'menuIcon' => config('innovations.menu_icon', '💡'),
        ];
    }

    protected function validatePayload(Request $request, ?Innovation $innovation = null): array
    {
        $maxImageKb = (int) config('innovations.max_image_size_kb', 4096);
        $maxPdfKb = (int) config('innovations.max_pdf_size_kb', 10240);

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('innovations', 'slug')->ignore($innovation?->id),
            ],
            'short_name' => ['nullable', 'string', 'max:150'],
            'innovation_type' => ['nullable', 'string', 'max:50'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string'],
            'launch_date' => [
                'nullable',
                'string',
                'max:10',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value !== null && trim((string) $value) !== '' && !Innovation::isValidPartialLaunchDate((string) $value)) {
                        $fail('Tanggal launching harus berformat valid: YYYY (mis. 2022), YYYY-MM (mis. 2026-04), atau YYYY-MM-DD (mis. 2026-04-30).');
                    }
                },
            ],
            'issues' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'pic_name' => ['nullable', 'string', 'max:255'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'sub_unit_id' => ['nullable', 'integer', 'exists:sub_units,id'],
            'operational_status' => ['required', 'string', Rule::in(array_keys(config('innovations.operational_statuses', ['aktif' => 'Aktif'])))],
            'external_url' => ['nullable', 'url', 'max:500'],
            'is_published' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'show_issues_publicly' => ['nullable', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_banner' => ['nullable', 'boolean'],

            // Logo & Banner
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', "max:{$maxImageKb}"],
            'banner' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', "max:{$maxImageKb}"],

            // Galeri eksisting & baru
            'delete_media_ids' => ['nullable', 'array'],
            'delete_media_ids.*' => ['integer'],
            'existing_media' => ['nullable', 'array'],
            'existing_media.*.media_role' => ['nullable', 'string', 'max:30'],
            'existing_media.*.caption' => ['nullable', 'string', 'max:255'],
            'existing_media.*.alt_text' => ['nullable', 'string', 'max:255'],
            'existing_media.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'existing_media.*.is_public' => ['nullable', 'boolean'],
            'existing_media.*._delete' => ['nullable', 'boolean'],

            'new_gallery' => ['nullable', 'array'],
            'new_gallery.*.file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', "max:{$maxImageKb}"],
            'new_gallery.*.media_role' => ['nullable', 'string', 'max:30'],
            'new_gallery.*.caption' => ['nullable', 'string', 'max:255'],
            'new_gallery.*.alt_text' => ['nullable', 'string', 'max:255'],
            'new_gallery.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'new_gallery.*.is_public' => ['nullable', 'boolean'],

            // Pustaka Dokumen PDF eksisting & baru
            'delete_document_ids' => ['nullable', 'array'],
            'delete_document_ids.*' => ['integer'],
            'existing_documents' => ['nullable', 'array'],
            'existing_documents.*.title' => ['nullable', 'string', 'max:255'],
            'existing_documents.*.document_number' => ['nullable', 'string', 'max:150'],
            'existing_documents.*.document_date' => ['nullable', 'date'],
            'existing_documents.*.is_public' => ['nullable', 'boolean'],
            'existing_documents.*._delete' => ['nullable', 'boolean'],

            'new_documents' => ['nullable', 'array'],
            'new_documents.*.temp_key' => ['nullable', 'string', 'max:64'],
            'new_documents.*.file' => ['nullable', 'file', 'mimes:pdf', "max:{$maxPdfKb}"],
            'new_documents.*.title' => ['nullable', 'string', 'max:255'],
            'new_documents.*.document_number' => ['nullable', 'string', 'max:150'],
            'new_documents.*.document_date' => ['nullable', 'date'],
            'new_documents.*.is_public' => ['nullable', 'boolean'],

            // Baris Kerjasama / Integrasi (relasi M:N ke PDF)
            'collaborations_synced' => ['nullable', 'boolean'],
            'collaborations' => ['nullable', 'array'],
            'collaborations.*.id' => ['nullable', 'integer'],
            'collaborations.*.collaboration_type' => ['nullable', 'string', 'max:30'],
            'collaborations.*.title' => ['nullable', 'string', 'max:255'],
            'collaborations.*.partner_name' => ['nullable', 'string', 'max:255'],
            'collaborations.*.description' => ['nullable', 'string'],
            'collaborations.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'collaborations.*.document_ids' => ['nullable', 'array'],
            'collaborations.*.document_ids.*' => ['integer'],
            'collaborations.*.new_document_indices' => ['nullable', 'array'],
            'collaborations.*.new_document_indices.*' => ['string', 'max:64'],
        ];

        $validated = $request->validate($rules);

        // Normalisasi checkbox boolean saat form HTML tidak mengirim field yang tidak dicentang
        $validated['is_published'] = $request->boolean('is_published');
        $validated['is_featured'] = $request->boolean('is_featured');
        $validated['show_issues_publicly'] = $request->boolean('show_issues_publicly');
        $validated['remove_logo'] = $request->boolean('remove_logo');
        $validated['remove_banner'] = $request->boolean('remove_banner');
        $validated['collaborations_synced'] = $request->boolean('collaborations_synced');

        return $validated;
    }

    protected function extractUploadedFiles(Request $request): array
    {
        return [
            'logo' => $request->file('logo'),
            'banner' => $request->file('banner'),
            'new_gallery' => $request->file('new_gallery', []),
            'new_documents' => $request->file('new_documents', []),
        ];
    }
}
