<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'auth_provider' => $this->auth_provider ?? 'local',
            'is_google_verified' => (bool) $this->is_google_verified,
            'avatar_url' => $this->avatar_url,
            'has_password' => $this->hasPassword(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
