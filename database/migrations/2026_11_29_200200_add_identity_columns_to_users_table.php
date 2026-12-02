<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extends the Phase 1 `users` table (already applied to `eams`, so it is
 * altered here rather than edited).
 *
 * - mobile: E.164, unique; verified by OTP (SRS §4.1, C-01).
 * - role_id: admin-panel role (Super Admin / Election Officer / Verification
 *   Officer). Members have no role_id — membership comes from `members`.
 * - account_status: login account state (active / inactive), independent of
 *   the SRS membership status on `members`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mobile', 16)->nullable()->unique()->after('email');
            $table->timestamp('mobile_verified_at')->nullable()->after('mobile');
            $table->foreignId('role_id')->nullable()->after('password')->constrained('roles');
            $table->string('account_status', 20)->default('active')->after('role_id')->index();
            $table->timestamp('last_login_at')->nullable()->after('account_status');
            $table->timestamp('deactivated_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropUnique(['mobile']);
            $table->dropIndex(['account_status']);
            $table->dropColumn(['mobile', 'mobile_verified_at', 'account_status', 'last_login_at', 'deactivated_at']);
        });
    }
};
