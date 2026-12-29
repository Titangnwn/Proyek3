<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $authUser = $request->user();
        $isAdminOrOwner = $authUser && ($authUser->isAdmin() || $authUser->id === $this->user_id);
        $images = $this->relationLoaded('images') ? $this->images : collect();
        $firstImage = $images->first();
        $baseUrl = rtrim($request->getBaseUrl(), '/');

        $commentsCount = $this->comments_count
            ?? ($this->relationLoaded('comments') ? $this->comments->count() : 0);

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'reporter_name' => $this->user?->name ?? 'Masyarakat',
            'reporter_verified' => (bool) ($this->user?->is_google_verified ?? false),
            'reporter_auth_provider' => $this->user?->auth_provider ?? 'local',
            'reporter_email' => $this->when($isAdminOrOwner, $this->user?->email),
            'category' => $this->category,
            'title' => $this->title,
            'description' => $this->description,
            'address' => $this->address,
            'area' => $this->area,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'status' => $this->status,
            'is_demo' => (bool) $this->is_demo,
            'photo_url' => $firstImage ? $baseUrl.'/storage/'.ltrim($firstImage->image_path, '/') : null,
            'images' => $images->map(fn ($image) => [
                'id' => $image->id,
                'url' => $baseUrl.'/storage/'.ltrim($image->image_path, '/'),
                'mime_type' => $image->mime_type,
                'file_size' => $image->file_size,
            ])->values(),
            'comments_count' => (int) $commentsCount,
            'comments' => CommentResource::collection($this->whenLoaded('comments')),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
