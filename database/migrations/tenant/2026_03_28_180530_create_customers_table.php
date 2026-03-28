<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Booking customers. May authenticate via phone OTP or email+password — their choice.
    // Phone is nullable (email-only registration) and email is nullable (OTP-only registration).
    // At least one of phone or email will always be present — enforced at the application layer.
    // Completely separate from staff users. No spatie roles.
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();                    // may be unknown at OTP request stage
            $table->string('phone')->nullable()->unique();         // E.164: +20XXXXXXXXXX — null for email-only registrations
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('email')->nullable()->unique();         // null for OTP-only users; placeholder pattern for system-generated
            $table->string('password')->nullable();                // null for OTP-only users; hashed for email+password registrations
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('customers');
    }
};
