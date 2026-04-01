<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Separate token table for central admins on the central DB.
    // Structurally identical to Sanctum's default personal_access_tokens
    // but on a different connection and table name — so central admin tokens
    // never touch any tenant DB.
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('central_admin_personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
            $table->index(['tokenable_type', 'tokenable_id'], 'ca_pat_tokenable_index');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('central_admin_personal_access_tokens');
    }
};
