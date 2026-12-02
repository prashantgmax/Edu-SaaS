<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BALLOT SIDE (identity unknown) — SRS §11.2 "Anonymous Ballot Store", §18.
 *
 * ballot_records MUST NOT contain user_id, member_id, voting_session_id,
 * voter_eligibility_id, IP address, user agent, device id, confirmation
 * reference, timestamps, or any value that links a ballot to a member, and
 * has NO foreign key to any voter-side or identity table.
 *
 * Its primary key is a random UUIDv4 from a CSPRNG (App\Support\Ballot\BallotId)
 * — never auto-increment, never HasUuids (UUIDv7) or HasVersion4Uuids (ordered).
 *
 * The only foreign keys point at other BALLOT-SIDE / election structure tables
 * and exist to guarantee integrity (the option belongs to the post, the post
 * belongs to the election). Guarded by tests/Feature/Database/BallotSchemaTest.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Generated from the final candidate list (Phase 15). Public information.
        Schema::create('ballot_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->unsignedBigInteger('election_position_id');
            $table->unsignedBigInteger('candidate_id');
            $table->unsignedSmallInteger('display_order');         // ballot order rule = BD-18
            $table->timestamps();

            $table->foreign(['election_id', 'election_position_id'], 'ballot_options_election_position_fk')
                ->references(['election_id', 'id'])->on('election_positions');
            $table->foreign(['election_position_id', 'candidate_id'], 'ballot_options_position_candidate_fk')
                ->references(['election_position_id', 'id'])->on('candidates');
            $table->unique(['election_position_id', 'candidate_id'], 'ballot_options_unique_candidate');
            $table->unique(['election_position_id', 'display_order'], 'ballot_options_unique_order');
            // Target of the ballot_records composite FK (the option must belong to the post).
            $table->unique(['election_position_id', 'id'], 'ballot_options_position_id_unique');
        });

        Schema::create('ballot_records', function (Blueprint $table) {
            $table->char('id', 36)->primary();                     // random UUIDv4
            $table->unsignedBigInteger('election_id');
            $table->unsignedBigInteger('election_position_id');
            $table->unsignedBigInteger('ballot_option_id');
            $table->char('integrity_hash', 64);
            // Deliberately NO timestamps and NO other columns.

            $table->foreign(['election_id', 'election_position_id'], 'ballot_records_election_position_fk')
                ->references(['election_id', 'id'])->on('election_positions');
            $table->foreign(['election_position_id', 'ballot_option_id'], 'ballot_records_position_option_fk')
                ->references(['election_position_id', 'id'])->on('ballot_options');
        });

        // Sealed digest per contest at voting close (Phase 17), computed over
        // ballots sorted by their random id — never an insertion-order chain.
        Schema::create('ballot_box_seals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->foreignId('election_position_id')->unique()->constrained('election_positions');
            $table->unsignedInteger('ballot_count');
            $table->char('digest', 64);
            $table->string('algorithm', 40);
            $table->timestamp('sealed_at');
            $table->foreignId('sealed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ballot_box_seals');
        Schema::dropIfExists('ballot_records');
        Schema::dropIfExists('ballot_options');
    }
};
