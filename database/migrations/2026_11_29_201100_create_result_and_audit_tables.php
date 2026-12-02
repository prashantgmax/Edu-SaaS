<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §12 results and §18 Results & Audit / Administration logs.
 *
 * Audit tables are APPEND-ONLY and deliberately have NO foreign keys: an audit
 * record must never block, or be cascaded by, changes elsewhere. prev_hash /
 * hash are filled by the tamper-evident hash chain in Phase 26. Audit values
 * must never contain OTPs, passwords, tokens, ballot choices or identity
 * document numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->foreignId('election_position_id')->constrained('election_positions');
            $table->foreignId('candidate_id')->constrained('candidates');
            $table->foreignId('ballot_option_id')->constrained('ballot_options');
            $table->unsignedInteger('votes');
            $table->unsignedSmallInteger('rank');
            $table->boolean('is_winner')->default(false);
            $table->string('tie_status', 30)->nullable();          // null | resolved | pending_authorized_decision
            $table->char('count_digest', 64)->nullable();
            $table->timestamp('computed_at');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['election_position_id', 'candidate_id']);
        });

        Schema::create('election_result_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('election_id')->index();
            $table->unsignedBigInteger('election_position_id')->nullable();
            $table->string('action', 40);                           // count_run | verification | approval | publication | tie_resolution
            $table->char('result_digest', 64)->nullable();
            $table->json('details')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->timestamp('created_at')->useCurrent();
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64)->nullable();
        });

        Schema::create('election_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('election_id')->index();
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->string('actor_role', 50)->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64)->nullable();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->string('actor_role', 50)->nullable();
            $table->string('action', 100);
            $table->string('module', 50);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('election_id')->nullable()->index();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64)->nullable();
            $table->index(['module', 'action']);
            $table->index(['subject_type', 'subject_id']);
        });

        // Successful / failed logins, lockouts, logouts, MFA events.
        // identifier_hash = HMAC of the attempted mobile/email (no raw PII for unknown accounts).
        Schema::create('login_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->char('identifier_hash', 64)->nullable()->index();
            $table->string('guard', 20);                             // web | admin | api
            $table->string('event', 30);                             // success | failure | lockout | logout | mfa_success | mfa_failure
            $table->string('reason', 100)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64)->nullable();
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('election_audit_logs');
        Schema::dropIfExists('election_result_logs');
        Schema::dropIfExists('election_results');
    }
};
