<?php

namespace App\Http\Resources\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Tenant\User */
class StaffUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'email'       => $this->email,
            'is_active'   => $this->is_active,
            'roles'       => $this->getRoleNames(),
            'permissions' => $this->getAllPermissions()->pluck('name')->values(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),

            // Passive impersonation setup — always false now.
            // When impersonation is implemented, this will read from
            // $this->currentAccessToken()->name === 'staff-impersonation'
            // and expose impersonator details from token abilities.
            'impersonating' => false,
        ];
    }
}
