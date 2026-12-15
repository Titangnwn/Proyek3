<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CommentService
{
    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {
    }

    public function addComment(
        Report $report,
        User $user,
        string $commentText,
        ?UploadedFile $photo = null,
        ?Request $request = null
    ): Comment {
        return DB::transaction(function () use ($report, $user, $commentText, $photo, $request) {
            $comment = $report->comments()->create([
                'user_id' => $user->id,
                'comment' => $commentText,
            ]);

            if ($photo) {
                $path = $photo->store('comments', 'public');
                $comment->images()->create([
                    'image_path' => $path,
                    'mime_type' => $photo->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $photo->getSize() ?: 0,
                ]);
            }

            $report->update([
                'last_activity_at' => now(),
            ]);

            $this->activityLogService->record(
                $user,
                'comment.created',
                'comment',
                $comment->id,
                ['report_id' => $report->id],
                $request
            );

            return $comment->load(['user', 'images']);
        });
    }

    public function deleteComment(Comment $comment, User $actor, ?Request $request = null): void
    {
        $comment->loadMissing('images');
        $imagePaths = $comment->images->pluck('image_path')->all();
        $commentId = $comment->id;
        $reportId = $comment->report_id;

        DB::transaction(function () use ($comment, $actor, $commentId, $reportId, $request) {
            $comment->delete();

            $this->activityLogService->record(
                $actor,
                'comment.deleted',
                'comment',
                $commentId,
                ['report_id' => $reportId],
                $request
            );
        });

        foreach ($imagePaths as $path) {
            Storage::disk('public')->delete($path);
        }
    }
}
