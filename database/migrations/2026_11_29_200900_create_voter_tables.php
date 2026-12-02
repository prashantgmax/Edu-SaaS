<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VOTER SIDE (identity known) — SRS §10, §11.2 "Voter Eligibility Ledger".
 *
 * Nothing in these tables refers to ballot_records, and ballot_records refers
 * to nothing here. See 2026_11_29_201000_create_ballot_tables.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Every (re)generation or amendment is a new, never-deleted version.
        Schema::create('voter_list_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->unsignedInteger('version_number');
            $table->foreignId('parent_version_id')->nullable()->constrained('voter_list_versions'); // amendment source
            $table->string('status', 20);                         // draft | approved | published | frozen | superseded
            $table->text('reason')->nullable();                   // required for amendments after freeze
            $table->json('rules_snapshot')->nullable();           // eligibility rules used to generate it
            $table->unsignedInteger('eligible_count')->default(0);
            $table->unsignedInteger('excluded_count')->default(0);
            $table->char('content_hash', 64)->nullable();         // digest of the list (tamper evidence)
            $table->timestamp('generated_at')->nullable();
            $table->foreignId('generated_by_user_id')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by_user_id')->nullable()->constrained('users');
            $table->timestamp('frozen_at')->nullable();
            $table->foreignId('frozen_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['election_id', 'version_number']);

            // At most ONE frozen version per election, enforced by MySQL.
            $table->unsignedBigInteger('frozen_election_key')->nullable()
                ->storedAs("CASE WHEN `status` = 'frozen' THEN `election_id` ELSE NULL END");
            $table->unique('frozen_election_key', 'voter_list_versions_one_frozen');
        });

        Schema::create('voter_eligibility', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voter_list_version_id')->constrained('voter_list_versions');
            $table->foreignId('member_id')->constrained('members');
            $table->boolean('is_eligible');
            $table->string('exclusion_reason', 60)->nullable();   // code, e.g. membership_expired
            $table->string('snapshot_membership_id', 30)->nullable();
            $table->string('snapshot_member_name', 150)->nullable();
            $table->timestamps();
            $table->unique(['voter_list_version_id', 'member_id']);
        });

        // Short-lived, step-up-verified voting session (SRS §11.1 step 1).
        Schema::create('voting_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->foreignId('member_id')->constrained('members');
            $table->foreignId('user_id')->constrained('users');
            $table->char('session_token_hash', 64)->unique();
            $table->timestamp('step_up_verified_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();
            $table->index(['member_id', 'election_id']);
            $table->index('expires_at');
        });

        // WHO voted in WHICH contest — never WHAT they chose. One row per voter per contest.
        Schema::create('voter_participations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->unsignedBigInteger('election_position_id');
            $table->foreignId('member_id')->constrained('members');
            $table->foreignId('voter_eligibility_id')->constrained('voter_eligibility');
            $table->boolean('has_voted')->default(false);
            $table->timestamp('voted_at')->nullable();
            $table->char('confirmation_reference_hash', 64)->nullable()->unique(); // C-14: voter side only
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['election_id', 'election_position_id'], 'voter_participations_election_position_fk')
                ->references(['election_id', 'id'])->on('election_positions');
            // One eligible voter = one vote per contest (SRS §11.2).
            $table->unique(['election_id', 'election_position_id', 'member_id'], 'voter_participations_unique_voter_contest');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voter_participations');
        Schema::dropIfExists('voting_sessions');
        Schema::dropIfExists('voter_eligibility');
        Schema::dropIfExists('voter_list_versions');
    }
};
