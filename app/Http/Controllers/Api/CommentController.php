<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Comment\StoreCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Report;
use App\Services\CommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function __construct(
        private readonly CommentService $commentService
    ) {
    }

    public function index(Request $request, Report $report): JsonResponse
    {
        $user = $request->user();
        $isPubliclyVisible = in_array($report->status, [Report::STATUS_CONFIRMED, Report::STATUS_RESOLVED], true);

        if (! $isPubliclyVisible && (! $user || (! $user->isAdmin() && $user->id !== $report->user_id))) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke komentar laporan ini.',
            ], 403);
        }

        $comments = $report->comments()->with(['user', 'images'])->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar komentar berhasil diambil.',
            'data' => CommentResource::collection($comments)->resolve($request),
        ]);
    }

    public function store(StoreCommentRequest $request, Report $report): JsonResponse
    {
        if ($report->status === Report::STATUS_REJECTED) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menambahkan komentar pada laporan yang ditolak.',
            ], 422);
        }

        $comment = $this->commentService->addComment(
            $report,
            $request->user(),
            $request->validated('comment'),
            $request->file('photo'),
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Komentar berhasil ditambahkan.',
            'data' => (new CommentResource($comment))->resolve($request),
        ], 201);
    }

    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $user->id !== $comment->user_id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda hanya dapat menghapus komentar milik sendiri.',
            ], 403);
        }

        $this->commentService->deleteComment($comment, $user, $request);

        return response()->json([
            'success' => true,
            'message' => 'Komentar berhasil dihapus.',
        ]);
    }
}
