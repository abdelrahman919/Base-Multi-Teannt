<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class ImpersonateStaffUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Belt-and-suspenders: role:tenant_admin middleware on the route group
        // is the primary enforcement. This is a secondary check.
        return $this->user('staff')?->hasRole('tenant_admin') ?? false;
    }

    public function rules(): array
    {
        // Target is identified by route parameter {userId}.
        // No request body required.
        return [];
    }
}
