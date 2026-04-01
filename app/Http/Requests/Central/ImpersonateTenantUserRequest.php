<?php

namespace App\Http\Requests\Central;

use Illuminate\Foundation\Http\FormRequest;

class ImpersonateTenantUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // auth:central middleware already guarantees a valid CentralAdmin.
        // Target user + tenant validity is enforced by ImpersonationService.
        return true;
    }

    public function rules(): array
    {
        // Target is identified by route parameters {tenantId} and {userId}.
        // No request body required.
        return [];
    }
}
