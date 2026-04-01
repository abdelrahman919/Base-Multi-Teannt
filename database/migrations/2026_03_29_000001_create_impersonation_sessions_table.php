<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Lives on the central DB — impersonation audit is platform-wide,
    // readable by central admins regardless of tenant DB availability.
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('impersonation_sessions', function (Blueprint $table) {
            $table->id();

            // Who initiated the impersonation
            $table->unsignedBigInteger('impersonator_id');
            $table->string('impersonator_type'); // 'central_admin' or 'tenant_user'

            // Which tenant and which user was impersonated
            $table->string('tenant_id');          // stancl UUID, logical FK to tenants.id
            $table->unsignedBigInteger('impersonated_user_id');

            // Denormalized for audit display — must remain readable even after tenant deletion
            $table->string('impersonated_user_name');
            $table->string('impersonated_user_email');

            // Logical FK to the tenant's personal_access_tokens.id — used for session lookup
            // on GET /auth/me and for closing the session record on token revocation.
            // Cross-DB reference: no database-level constraint, enforced in application layer.
            $table->unsignedBigInteger('token_id');

            // Lifecycle
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason')->nullable(); // 'manually_ended', 'token_expired', 'unknown'

            $table->timestamps();

            // Indexes
            $table->index('token_id');                              // GET /auth/me lookup
            $table->index('tenant_id');                            // tenant-scoped queries
            $table->index(['impersonator_id', 'impersonator_type']); // sessions by initiator
            $table->index('ended_at');                              // active sessions filter
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('impersonation_sessions');
    }
};
