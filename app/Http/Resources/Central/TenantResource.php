<?php

namespace App\Http\Resources\Central;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Central\Tenant */
class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'slug'       => $this->id, // tenant ID is the slug (used as subdomain)
            'status'     => $this->status ?? 'active',
            'domains'    => $this->domains->pluck('domain'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
