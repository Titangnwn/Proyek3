<?php

namespace App\Services;

use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReportService
{
    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {
    }

    public function createReport(User $user, array $validated, ?UploadedFile $photo = null, ?Request $request = null): Report
    {
        return DB::transaction(function () use ($user, $validated, $photo, $request) {
            $report = Report::query()->create([
                'user_id' => $user->id,
                'category' => $validated['category'],
                'title' => $validated['title'],
                'description' => $validated['description'],
                'address' => $validated['address'],
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'area' => $validated['area'],
                'status' => Report::STATUS_PENDING,
                'is_demo' => false,
            ]);

            if ($photo) {
                $path = $photo->store('reports', 'public');
                $report->images()->create([
                    'image_path' => $path,
                    'original_name' => $photo->getClientOriginalName(),
                    'mime_type' => $photo->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $photo->getSize() ?: 0,
                ]);
            }

            $this->activityLogService->record(
                $user,
                'report.created',
                'report',
                $report->id,
                ['category' => $report->category, 'area' => $report->area],
                $request
            );

            return $report->load(['user', 'images', 'comments.user', 'comments.images']);
        });
    }

    public function updateReport(Report $report, array $validated, ?UploadedFile $photo = null): Report
    {
        return DB::transaction(function () use ($report, $validated, $photo) {
            $report->fill([
                'category' => $validated['category'] ?? $report->category,
                'title' => $validated['title'] ?? $report->title,
                'description' => $validated['description'] ?? $report->description,
                'address' => $validated['address'] ?? $report->address,
                'latitude' => $validated['latitude'] ?? $report->latitude,
                'longitude' => $validated['longitude'] ?? $report->longitude,
                'area' => $validated['area'] ?? $report->area,
            ]);
            $report->save();

            if ($photo) {
                $oldPaths = $report->images()->pluck('image_path')->all();
                $report->images()->delete();
                foreach ($oldPaths as $oldPath) {
                    Storage::disk('public')->delete($oldPath);
                }

                $path = $photo->store('reports', 'public');
                $report->images()->create([
                    'image_path' => $path,
                    'original_name' => $photo->getClientOriginalName(),
                    'mime_type' => $photo->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $photo->getSize() ?: 0,
                ]);
            }

            return $report->load(['user', 'images', 'comments.user', 'comments.images']);
        });
    }

    public function changeStatus(Report $report, string $nextStatus, User $actor, ?Request $request = null): Report
    {
        $previousStatus = $report->status;
        $now = now();

        $updates = ['status' => $nextStatus];

        if ($nextStatus === Report::STATUS_CONFIRMED) {
            $updates['approved_at'] = $now;
            $updates['last_activity_at'] = $now;
            $updates['resolved_at'] = null;
        } elseif ($nextStatus === Report::STATUS_RESOLVED) {
            $updates['resolved_at'] = $now;
            $updates['last_activity_at'] = $now;
        } else {
            $updates['resolved_at'] = null;
        }

        $report->update($updates);

        $this->activityLogService->record(
            $actor,
            'report.status_updated',
            'report',
            $report->id,
            ['from' => $previousStatus, 'to' => $nextStatus],
            $request
        );

        return $report->fresh(['user', 'images', 'comments.user', 'comments.images']);
    }

    public function deleteReport(Report $report, User $actor, ?Request $request = null): void
    {
        $report->loadMissing(['images', 'comments.images']);

        $mediaPaths = $report->images->pluck('image_path')->all();
        foreach ($report->comments as $comment) {
            foreach ($comment->images as $commentImage) {
                $mediaPaths[] = $commentImage->image_path;
            }
        }

        $reportId = $report->id;
        $reportTitle = $report->title;

        DB::transaction(function () use ($report, $actor, $reportId, $reportTitle, $request) {
            $report->forceDelete();

            $this->activityLogService->record(
                $actor,
                'report.deleted',
                'report',
                $reportId,
                ['title' => $reportTitle],
                $request
            );
        });

        foreach (array_unique($mediaPaths) as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    public function getStatistics(): array
    {
        $counts = Report::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $pending = (int) ($counts[Report::STATUS_PENDING] ?? 0);
        $confirmed = (int) ($counts[Report::STATUS_CONFIRMED] ?? 0);
        $rejected = (int) ($counts[Report::STATUS_REJECTED] ?? 0);
        $resolved = (int) ($counts[Report::STATUS_RESOLVED] ?? 0);

        return [
            'total' => $pending + $confirmed + $rejected + $resolved,
            'pending' => $pending,
            'confirmed' => $confirmed,
            'rejected' => $rejected,
            'resolved' => $resolved,
        ];
    }
}
