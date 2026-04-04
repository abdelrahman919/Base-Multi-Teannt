<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\StoreTenantRequest;
use App\Http\Resources\Central\TenantResource;
use App\Models\Central\Tenant;
use App\Services\Central\TenantProvisioningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class TenantController extends Controller
{
    /**
     * Create a new tenant (with DB, migrations, seeds, and optional admin user).
     *
     * POST /central/tenants
     *
     * Request body:
     *   name           string  required  Human-readable display name
     *   slug           string  required  Used as tenant ID + subdomain (alpha-dash, unique)
     *   status         string  optional  'active' (default) | 'suspended'
     *   admin_name     string  optional  Initial admin display name
     *   admin_email    string  required-with:admin_password
     *   admin_password string  required-with:admin_email  min:8
     *
     * Responds 409 if a tenant with the given slug already exists.
     */
    public function store(StoreTenantRequest $request, TenantProvisioningService $service): JsonResponse
    {
        try {
            $tenant = $service->provision(
                slug:        $request->input('slug'),
                name:        $request->input('name'),
                adminCreds:  $request->adminCredentials(),
                status:      $request->input('status', 'active'),
            );
        } catch (RuntimeException $e) {
            // Slug already exists — caught separately from unexpected provisioning failures.
            return ApiResponse::error($e->getMessage(), 409);
        }

        return ApiResponse::success(
            new TenantResource($tenant),
            __('app.tenants.provisioned'),
            201,
        );
    }


    public function delete(Tenant $tenant): JsonResponse
    {
        $tenant->delete();

        return ApiResponse::success(
            null,
            __('app.tenants.deleted'),
        );
    }
}
