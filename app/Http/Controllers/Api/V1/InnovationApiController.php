<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Innovation;
use App\Models\InnovationCollaboration;
use App\Models\InnovationDocument;
use App\Models\InnovationMedia;
use App\Services\Innovations\InnovationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InnovationApiController extends Controller
{
    public function __construct(
        protected InnovationService $innovationService
    ) {}

    /**
     * GET /api/v1/innovations
     * Mengembalikan daftar inovasi yang telah DIPUBLIKASIKAN (is_published = true) untuk website publik.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Innovation::query()
            ->published()
            ->with([
                'unit:id,code,name',
                'subUnit:id,code,name',
                'publicMedia',
                'publicDocuments.collaborations:id',
                'collaborations.publicDocuments',
            ]);

        $filtersApplied = [];

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $filtersApplied['q'] = $search;
            $query->where(function ($sub) use ($search) {
                $sub->where('title', 'like', "%{$search}%")
                    ->orWhere('short_name', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('pic_name', 'like', "%{$search}%");
            });
        }

        $type = trim((string) ($request->query('type') ?? $request->query('bentuk') ?? ''));
        if ($type !== '') {
            $filtersApplied['type'] = $type;
            $query->where('innovation_type', $type);
        }

        $year = trim((string) ($request->query('year') ?? $request->query('tahun') ?? ''));
        if ($year !== '') {
            $filtersApplied['year'] = $year;
            $query->byLaunchYear($year);
        }

        $status = trim((string) $request->query('status', ''));
        if ($status !== '') {
            $filtersApplied['status'] = $status;
            $query->where('operational_status', $status);
        }

        if ($request->has('featured')) {
            $featured = filter_var($request->query('featured'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($featured !== null) {
                $filtersApplied['featured'] = $featured;
                $query->where('is_featured', $featured);
            }
        }

        $sortBy = (string) $request->query('sort_by', 'display_order');
        $sortDir = strtolower((string) $request->query('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSorts = ['display_order', 'launch_date', 'title', 'created_at'];

        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortDir);
            if ($sortBy !== 'title') {
                $query->orderBy('title');
            }
        } else {
            $query->orderByDesc('is_featured')
                ->orderBy('display_order')
                ->orderByDesc('launch_date')
                ->orderBy('title');
        }

        $returnAll = filter_var($request->query('all', false), FILTER_VALIDATE_BOOLEAN);
        $availableYears = $this->innovationService->getAvailableLaunchYears(true);

        if ($returnAll) {
            $collection = $query->get();

            return response()->json([
                'success' => true,
                'message' => 'Data ' . config('innovations.feature_name', 'Bank Inovasi') . ' berhasil diambil.',
                'meta' => [
                    'feature_name' => config('innovations.feature_name', 'Bank Inovasi'),
                    'public_title' => config('innovations.public_title', 'Bank Inovasi RSUD Kardinah Kota Tegal'),
                    'total_records' => $collection->count(),
                    'pagination' => null,
                    'filters_applied' => $filtersApplied,
                    'available_years' => $availableYears,
                ],
                'data' => $collection->map(fn(Innovation $item) => $this->transformInnovation($item))->values(),
            ]);
        }

        $perPage = (int) ($request->query('per_page') ?? $request->query('limit') ?? 20);
        $perPage = max(1, min(100, $perPage));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Data ' . config('innovations.feature_name', 'Bank Inovasi') . ' berhasil diambil.',
            'meta' => [
                'feature_name' => config('innovations.feature_name', 'Bank Inovasi'),
                'public_title' => config('innovations.public_title', 'Bank Inovasi RSUD Kardinah Kota Tegal'),
                'total_records' => $paginator->total(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total_pages' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'has_more' => $paginator->hasMorePages(),
                ],
                'filters_applied' => $filtersApplied,
                'available_years' => $availableYears,
            ],
            'data' => collect($paginator->items())->map(fn(Innovation $item) => $this->transformInnovation($item))->values(),
        ]);
    }

    /**
     * GET /api/v1/innovations/{slug}
     * Detail 1 inovasi terpublikasi (404 jika Draft atau tidak ditemukan).
     */
    public function show(string $slug): JsonResponse
    {
        $innovation = Innovation::query()
            ->published()
            ->where('slug', $slug)
            ->with([
                'unit:id,code,name',
                'subUnit:id,code,name',
                'publicMedia',
                'publicDocuments.collaborations:id',
                'collaborations.publicDocuments',
            ])
            ->first();

        if (!$innovation) {
            return response()->json([
                'success' => false,
                'message' => 'Data inovasi tidak ditemukan atau belum dipublikasikan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail inovasi berhasil diambil.',
            'data' => $this->transformInnovation($innovation),
        ]);
    }

    protected function transformInnovation(Innovation $innovation): array
    {
        return [
            'id' => $innovation->id,
            'slug' => $innovation->slug,
            'title' => $innovation->title,
            'short_name' => $innovation->short_name,
            'innovation_type' => $innovation->innovation_type,
            'summary' => $innovation->summary,
            'excerpt' => $innovation->excerpt,
            'description' => $innovation->description,
            'launch_date' => $innovation->launch_date,
            'launch_year' => $innovation->launch_year,
            'launch_precision' => $innovation->launch_precision,
            'launch_date_display' => $innovation->launch_date_display,
            'operational_status' => $innovation->operational_status,
            'operational_status_label' => $innovation->operational_status_label,
            'pic_name' => $innovation->pic_name,
            'unit' => $innovation->unit ? [
                'id' => $innovation->unit->id,
                'code' => $innovation->unit->code,
                'name' => $innovation->unit->name,
            ] : null,
            'sub_unit' => $innovation->subUnit ? [
                'id' => $innovation->subUnit->id,
                'code' => $innovation->subUnit->code,
                'name' => $innovation->subUnit->name,
            ] : null,
            'issues' => $innovation->show_issues_publicly ? $innovation->issues : null,
            'notes' => $innovation->notes,
            'external_url' => $innovation->external_url,
            'is_featured' => (bool) $innovation->is_featured,
            'display_order' => (int) $innovation->display_order,
            'public_url' => route('innovations.public.show', $innovation->slug),
            'media' => [
                'logo_url' => $innovation->logo_url,
                'banner_url' => $innovation->banner_url,
                'gallery' => $innovation->publicMedia->map(fn(InnovationMedia $m) => [
                    'id' => $m->id,
                    'media_role' => $m->media_role,
                    'media_role_label' => $m->media_role_label,
                    'url' => $m->url,
                    'caption' => $m->caption,
                    'alt_text' => $m->alt_text ?: ($m->caption ?: $innovation->title),
                    'sort_order' => $m->sort_order,
                ])->values(),
            ],
            'collaborations' => $innovation->collaborations->map(fn(InnovationCollaboration $c) => [
                'id' => $c->id,
                'collaboration_type' => $c->collaboration_type,
                'collaboration_type_label' => $c->collaboration_type_label,
                'title' => $c->title,
                'partner_name' => $c->partner_name,
                'description' => $c->description,
                'sort_order' => $c->sort_order,
                'documents' => $c->publicDocuments->map(fn(InnovationDocument $d) => $this->transformPublicDocument($innovation, $d))->values(),
            ])->values(),
            'documents' => $innovation->publicDocuments->map(fn(InnovationDocument $d) => array_merge(
                $this->transformPublicDocument($innovation, $d),
                [
                    'collaboration_ids' => $d->collaborations->pluck('id')->values()->all(),
                ]
            ))->values(),
            'updated_at' => $innovation->updated_at?->toIso8601String(),
        ];
    }

    protected function transformPublicDocument(Innovation $innovation, InnovationDocument $doc): array
    {
        return [
            'id' => $doc->id,
            'title' => $doc->title,
            'document_number' => $doc->document_number,
            'document_date' => $doc->document_date?->format('Y-m-d'),
            'original_filename' => $doc->original_filename,
            'file_size' => $doc->file_size,
            'formatted_size' => $doc->formatted_size,
            'download_url' => route('innovations.public.documents.download', [
                'slug' => $innovation->slug,
                'document' => $doc->id,
            ]),
            'preview_url' => route('innovations.public.documents.download', [
                'slug' => $innovation->slug,
                'document' => $doc->id,
                'inline' => 1,
            ]),
        ];
    }
}
