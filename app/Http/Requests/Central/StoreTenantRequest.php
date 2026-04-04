<?php

namespace App\Http\Requests\Central;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the payload for creating a new tenant.
 *
 * admin_name / admin_email / admin_password are optional.
 * When provided, an initial super_tenant user is created in the tenant DB.
 * When omitted, the DB is seeded with roles/permissions only — the caller
 * must create the admin user through a separate flow.
 */
class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is already behind auth:central middleware
    }

    public function rules(): array
    {
        return [
            // ── Tenant identity ─────────────────────────────────────────────
            'name'   => ['required', 'string', 'max:100'],
            'slug'   => ['required', 'string', 'max:63', 'alpha_dash', 'unique:central.tenants,id'],
            'status' => ['sometimes', 'string', 'in:active,suspended'],

            // ── Initial admin user (all-or-nothing) ─────────────────────────
            // All three must be present together or all omitted.
            'admin_name'     => ['sometimes', 'nullable', 'string', 'max:100'],
            'admin_email'    => ['required_with:admin_password', 'nullable', 'email', 'max:191'],
            'admin_password' => ['required_with:admin_email', 'nullable', 'string', 'min:8'],
        ];
    }

    /**
     * Return only the admin credential fields, or null when none were provided.
     *
     * @return array{name: string, email: string, password: string}|null
     */
    public function adminCredentials(): ?array
    {
        $email    = $this->input('admin_email');
        $password = $this->input('admin_password');

        if (! $email || ! $password) {
            return null;
        }

        return [
            'name'     => $this->input('admin_name') ?? $email,
            'email'    => $email,
            'password' => $password,
        ];
    }
}
