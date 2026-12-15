<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\StoreReportRequest;
use App\Http\Requests\Report\UpdateReportRequest;
use App\Http\Requests\Report\UpdateReportStatusRequest;
use App\Http\Resources\ReportResource;
use App\Models\Report;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Report::query()
            ->with(['user', 'images'])
            ->withCount('comments');

        $status = $request->query('status');
        if ($user && $user->isAdmin()) {
            if ($status && $status !== 'all') {
                $query->where('status', $status);
            }
        } else {
            if ($status && in_array($status, [Report::STATUS_CONFIRMED, Report::STATUS_RESOLVED], true)) {
                $query->where('status', $status);
            } else {
                $query->whereIn('status', [Report::STATUS_CONFIRMED, Report::STATUS_RESOLVED]);
            }
        }

        if ($category = $request->query('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        if ($area = $request->query('area')) {
            if ($area !== 'all') {
                $query->where('area', $area);
            }
        }

        if ($dateFrom = $request->query('date_from')) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->query('date_to')) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('active_only')) {
            $cutoff = now()->subHours(24);
            $query->whereRaw('COALESCE(last_activity_at, approved_at, created_at) >= ?', [$cutoff]);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar laporan berhasil diambil.',
            'data' => ReportResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function map(Request $request): JsonResponse
    {
        $cutoff = now()->subHours(24);

        $query = Report::query()
            ->with(['user', 'images', 'comments.user', 'comments.images'])
            ->withCount('comments')
            ->where('status', Report::STATUS_CONFIRMED)
            ->whereRaw('COALESCE(last_activity_at, approved_at, created_at) >= ?', [$cutoff]);

        if ($category = $request->query('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        if ($area = $request->query('area')) {
            if ($area !== 'all') {
                $query->where('area', $area);
            }
        }

        $reports = $query->orderByDesc('created_at')->limit(200)->get();

        return response()->json([
            'success' => true,
            'message' => 'Laporan aktif terverifikasi untuk peta berhasil diambil.',
            'data' => ReportResource::collection($reports)->resolve($request),
            'meta' => [
                'server_time' => now()->toIso8601String(),
                'expiry_hours' => 24,
                'count' => $reports->count(),
            ],
        ]);
    }

    public function store(StoreReportRequest $request): JsonResponse
    {
        $report = $this->reportService->createReport(
            $request->user(),
            $request->validated(),
            $request->file('photo'),
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dikirim dan menunggu verifikasi admin.',
            'data' => (new ReportResource($report))->resolve($request),
        ], 201);
    }

    public function show(Request $request, Report $report): JsonResponse
    {
        $user = $request->user();
        $isPubliclyVisible = in_array($report->status, [Report::STATUS_CONFIRMED, Report::STATUS_RESOLVED], true);

        if (! $isPubliclyVisible && (! $user || (! $user->isAdmin() && $user->id !== $report->user_id))) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk melihat laporan ini.',
            ], 403);
        }

        $report->load(['user', 'images', 'comments.user', 'comments.images'])->loadCount('comments');

        return response()->json([
            'success' => true,
            'message' => 'Detail laporan berhasil diambil.',
            'data' => (new ReportResource($report))->resolve($request),
        ]);
    }

    public function update(UpdateReportRequest $request, Report $report): JsonResponse
    {
        $user = $request->user();
        $canEdit = $user->isAdmin()
            || ($user->id === $report->user_id && $report->status === Report::STATUS_PENDING);

        if (! $canEdit) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak berwenang memperbarui laporan ini.',
            ], 403);
        }

        $updated = $this->reportService->updateReport(
            $report,
            $request->validated(),
            $request->file('photo')
        );

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil diperbarui.',
            'data' => (new ReportResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, Report $report): JsonResponse
    {
        $user = $request->user();
        $canDelete = $user->isAdmin()
            || ($user->id === $report->user_id && $report->status === Report::STATUS_PENDING);

        if (! $canDelete) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak berwenang menghapus laporan ini.',
            ], 403);
        }

        $this->reportService->deleteReport($report, $user, $request);

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dihapus.',
        ]);
    }

    public function updateStatus(UpdateReportStatusRequest $request, Report $report): JsonResponse
    {
        $updated = $this->reportService->changeStatus(
            $report,
            $request->validated('status'),
            $request->user(),
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Status laporan berhasil diperbarui.',
            'data' => (new ReportResource($updated))->resolve($request),
        ]);
    }

    public function statistics(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Statistik laporan berhasil diambil.',
            'data' => $this->reportService->getStatistics(),
        ]);
    }
}
