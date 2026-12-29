<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $authUser = $request->user();
        $firstImage = $this->images->first();
        $baseUrl = rtrim($request->getBaseUrl(), '/');

        return [
            'id' => $this->id,
            'report_id' => $this->report_id,
            'user_id' => $this->user_id,
            'author_name' => $this->user?->name ?? 'Pengguna',
            'author_verified' => (bool) ($this->user?->is_google_verified ?? false),
            'comment' => $this->comment,
            'image_url' => $firstImage ? $baseUrl.'/storage/'.ltrim($firstImage->image_path, '/') : null,
            'can_delete' => $authUser
                ? ($authUser->id === $this->user_id || $authUser->isAdmin())
                : false,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
