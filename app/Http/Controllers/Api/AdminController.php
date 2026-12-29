<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Http\Requests\Report\UpdateReportStatusRequest;
use App\Http\Resources\ReportResource;
use App\Http\Resources\UserResource;
use App\Models\Report;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly ActivityLogService $activityLogService
    ) {
    }

    public function dashboard(): JsonResponse
    {
        $stats = $this->reportService->getStatistics();
        $stats['total_users'] = User::query()->count();
        $stats['total_admins'] = User::query()->where('role', 'admin')->count();
        $stats['verified_google_users'] = User::query()->where('is_google_verified', true)->count();
        $stats['local_users'] = User::query()->where('is_google_verified', false)->count();

        return response()->json([
            'success' => true,
            'message' => 'Statistik dashboard admin berhasil diambil.',
            'data' => $stats,
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $query = Report::query()
            ->with(['user', 'images', 'comments.user', 'comments.images'])
            ->withCount('comments');

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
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

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 50), 1), 100);
        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Seluruh laporan admin berhasil diambil.',
            'data' => ReportResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $users = User::query()->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengguna berhasil diambil.',
            'data' => UserResource::collection($users)->resolve($request),
        ]);
    }

    public function updateUserRole(UpdateUserRoleRequest $request, User $user): JsonResponse
    {
        $nextRole = $request->validated('role');
        $previousRole = $user->role;

        if ($previousRole === $nextRole) {
            return response()->json([
                'success' => true,
                'message' => 'Role pengguna tidak berubah.',
                'data' => [
                    'user' => new UserResource($user),
                ],
            ]);
        }

        if ($previousRole === 'admin' && $nextRole === 'user') {
            $adminCount = User::query()->where('role', 'admin')->count();
            if ($adminCount <= 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Minimal satu akun admin harus tetap ada.',
                ], 422);
            }
        }

        $user->update(['role' => $nextRole]);

        $this->activityLogService->record(
            $request->user(),
            'user.role_updated',
            'user',
            $user->id,
            ['from' => $previousRole, 'to' => $nextRole],
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Role pengguna berhasil diperbarui.',
            'data' => [
                'user' => new UserResource($user->fresh()),
            ],
        ]);
    }

    public function updateReportStatus(UpdateReportStatusRequest $request, Report $report): JsonResponse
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

    public function destroyReport(Request $request, Report $report): JsonResponse
    {
        $this->reportService->deleteReport($report, $request->user(), $request);

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dihapus.',
        ]);
    }
}
