<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §8 Election management + admin assignments (SRS §3).
 *
 * Schedule columns are DATETIME stored in UTC (C-26) and nullable while the
 * election is a Draft; ordering rules are validated on publish (Phase 13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elections', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();                 // "Election Name / Code" — unique identifier
            $table->string('name_en', 200);
            $table->string('name_hi', 200);
            $table->foreignId('election_level_id')->constrained('election_levels'); // National (C-03)
            $table->string('geographical_scope', 20)->default('national');           // fixed to National (C-02)
            $table->text('description_en')->nullable();
            $table->text('description_hi')->nullable();
            $table->longText('rules_en')->nullable();
            $table->longText('rules_hi')->nullable();
            $table->dateTime('nomination_starts_at')->nullable();
            $table->dateTime('nomination_ends_at')->nullable();
            $table->dateTime('scrutiny_at')->nullable();
            $table->dateTime('withdrawal_ends_at')->nullable();
            $table->dateTime('final_candidates_at')->nullable();
            $table->dateTime('voting_starts_at')->nullable();
            $table->dateTime('voting_ends_at')->nullable();
            $table->dateTime('result_at')->nullable();
            $table->decimal('nomination_fee', 12, 2)->nullable(); // per-election fee (SRS §9.3); null = none set
            $table->char('currency', 3)->default('INR');
            $table->string('status', 40)->default('draft')->index(); // ElectionStatus
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['voting_starts_at', 'voting_ends_at']);
        });

        // A contest = one position in one election.
        Schema::create('election_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->foreignId('position_id')->constrained('positions');
            $table->unsignedTinyInteger('seats');                 // set per election (SRS §8.3) — no default
            $table->unsignedTinyInteger('max_selections')->default(1); // C-10 proposed default
            $table->decimal('nomination_fee', 12, 2)->nullable(); // per-post fee overrides the election fee
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['election_id', 'position_id']);
            // Target of composite foreign keys that guarantee a post belongs to its election.
            $table->unique(['election_id', 'id'], 'election_positions_election_id_id_unique');
        });

        // Per-election (or per-post) rules: voter eligibility, candidate eligibility,
        // tie-breaking, ballot order, ... Values are business decisions.
        Schema::create('election_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->foreignId('election_position_id')->nullable()->constrained('election_positions');
            $table->string('rule_key', 80);
            $table->json('value');
            $table->text('notes')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            // NULL-safe uniqueness: one value per rule per election (or per post).
            $table->unsignedBigInteger('position_scope')->storedAs('COALESCE(`election_position_id`, 0)');
            $table->unique(['election_id', 'position_scope', 'rule_key'], 'election_rules_scope_unique');
        });

        // Append-only.
        Schema::create('election_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users'); // null = scheduler
            $table->timestamp('changed_at')->useCurrent();
            $table->json('metadata')->nullable();
            $table->index(['election_id', 'changed_at']);
        });

        // SRS §3: Election Officer → assigned elections; Verification Officer → assigned tasks.
        Schema::create('admin_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('assignment_type', 40);                // election_officer | member_verification | nomination_review
            $table->foreignId('election_id')->nullable()->constrained('elections');
            $table->string('subject_type', 60)->nullable();       // a specific task (e.g. one application)
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users');
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'assignment_type', 'revoked_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_assignments');
        Schema::dropIfExists('election_status_history');
        Schema::dropIfExists('election_rules');
        Schema::dropIfExists('election_positions');
        Schema::dropIfExists('elections');
    }
};
