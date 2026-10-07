<?php

namespace App\Http\Resources;

use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Site */
class SiteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'site_key' => $this->site_key,
            'allowed_origins' => $this->allowed_origins ?? [],
            'conversations_count' => $this->whenCounted('conversations'),
            'created_at' => $this->created_at,
        ];
    }
}
