<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Runs on the active tenant DB (no Schema::connection() needed —
     * stancl/tenancy has already switched the connection before migrations run).
     *
     * This table is append-only. Rows are never updated after insertion.
     * No updated_at column.
     *
     * Event codes stored as strings (not enums) so new events can be added
     * without a DB migration:
     *   login, logout, login_failed, register
     *   impersonation_start, impersonation_stop
     *
     * Actor types:
     *   staff_user, customer
     */
    public function up(): void
    {
        Schema::create('auth_audit_logs', function (Blueprint $table): void {
            $table->id();

            // Event type — string rather than enum so adding new events needs no migration.
            $table->string('event');

            // Who performed the action.
            $table->string('actor_type');                          // 'staff_user' | 'customer'
            $table->unsignedBigInteger('actor_id')->nullable();    // null on login_failed (unknown user)
            $table->string('actor_email')->nullable();             // denormalized; readable if user deleted

            // Request context.
            $table->string('ip_address', 45)->nullable();          // IPv4 or IPv6
            $table->text('user_agent')->nullable();

            // Arbitrary extra context per event type.
            // impersonation_start: { impersonator_id, impersonator_type }
            // impersonation_stop:  { token_id }
            $table->json('metadata')->nullable();

            // Immutable — created_at only.
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('auth_audit_logs', function (Blueprint $table): void {
            $table->index('event');
            $table->index(['actor_type', 'actor_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_audit_logs');
    }
};
