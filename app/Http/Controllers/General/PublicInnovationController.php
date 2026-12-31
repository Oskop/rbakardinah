<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use App\Models\Innovation;
use App\Models\InnovationDocument;
use App\Services\Innovations\InnovationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicInnovationController extends Controller
{
    public function __construct(
        protected InnovationService $innovationService
    ) {}

    /**
     * Halaman katalog publik Bank Inovasi (hanya inovasi is_published = true).
     */
    public function index(Request $request): View
    {
        $query = Innovation::query()
            ->published()
            ->with(['unit', 'subUnit'])
            ->withCount([
                'publicMedia as public_media_count',
                'collaborations',
                'publicDocuments as public_documents_count',
            ]);

        if ($request->filled('q')) {
            $keyword = trim((string) $request->input('q'));
            $query->where(function ($sub) use ($keyword) {
                $sub->where('title', 'like', "%{$keyword}%")
                    ->orWhere('short_name', 'like', "%{$keyword}%")
                    ->orWhere('summary', 'like', "%{$keyword}%")
                    ->orWhere('description', 'like', "%{$keyword}%")
                    ->orWhere('pic_name', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('innovation_type', $request->input('type'));
        }

        if ($request->filled('year')) {
            $query->byLaunchYear($request->input('year'));
        }

        if ($request->boolean('featured')) {
            $query->featured();
        }

        $innovations = $query
            ->orderByDesc('is_featured')
            ->orderBy('display_order')
            ->orderByDesc('launch_date')
            ->orderBy('title')
            ->paginate(12)
            ->withQueryString();

        $availableYears = $this->innovationService->getAvailableLaunchYears(true);

        $stats = [
            'total_published' => Innovation::published()->count(),
            'aplikasi' => Innovation::published()->where('innovation_type', 'Aplikasi')->count(),
            'tata_kelola' => Innovation::published()->where('innovation_type', 'Tata Kelola')->count(),
            'featured' => Innovation::published()->featured()->count(),
        ];

        return view('public.innovations.index', [
            'innovations' => $innovations,
            'availableYears' => $availableYears,
            'types' => config('innovations.types', []),
            'stats' => $stats,
            'featureName' => config('innovations.feature_name', 'Bank Inovasi'),
            'publicTitle' => config('innovations.public_title', 'Bank Inovasi RSUD Kardinah Kota Tegal'),
            'publicSubtitle' => config('innovations.public_subtitle', ''),
            'menuIcon' => config('innovations.menu_icon', '💡'),
        ]);
    }

    /**
     * Halaman detail publik inovasi (strict 404 untuk status Draft).
     */
    public function show(string $slug): View
    {
        $innovation = Innovation::query()
            ->published()
            ->where('slug', $slug)
            ->with([
                'unit',
                'subUnit',
                'publicMedia',
                'publicDocuments.collaborations',
                'collaborations.publicDocuments',
            ])
            ->firstOrFail();

        $related = Innovation::query()
            ->published()
            ->where('id', '!=', $innovation->id)
            ->when($innovation->innovation_type, fn($q) => $q->where('innovation_type', $innovation->innovation_type))
            ->orderByDesc('is_featured')
            ->orderBy('display_order')
            ->limit(3)
            ->get();

        return view('public.innovations.show', [
            'innovation' => $innovation,
            'related' => $related,
            'featureName' => config('innovations.feature_name', 'Bank Inovasi'),
            'publicTitle' => config('innovations.public_title', 'Bank Inovasi RSUD Kardinah Kota Tegal'),
            'menuIcon' => config('innovations.menu_icon', '💡'),
        ]);
    }

    /**
     * Unduh / pratinjau dokumen PDF publik secara terkontrol (strict: inovasi published + PDF is_public).
     */
    public function downloadDocument(Request $request, string $slug, InnovationDocument $document): StreamedResponse
    {
        $innovation = Innovation::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        if ($document->innovation_id !== $innovation->id || !$document->is_public) {
            abort(404, 'Dokumen tidak tersedia untuk publik.');
        }

        if (!Storage::disk('local')->exists($document->file_path)) {
            abort(404, 'Berkas dokumen tidak ditemukan.');
        }

        $filename = $document->original_filename ?: ('dokumen-inovasi-' . $document->id . '.pdf');
        $headers = [
            'Content-Type' => $document->mime_type ?: 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('inline')) {
            return Storage::disk('local')->response($document->file_path, $filename, $headers);
        }

        return Storage::disk('local')->download($document->file_path, $filename, $headers);
    }
}
