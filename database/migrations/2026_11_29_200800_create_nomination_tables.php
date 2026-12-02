<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §9 Candidate nomination.
 *
 * The SIX nomination form fields map to:
 *   1 Election Name ........... nominations.election_id
 *   2 Applying For Post ....... nominations.election_position_id
 *   3 Manifesto ............... nominations.manifesto (allow-list sanitized HTML)
 *   4 Candidate Introduction .. nominations.candidate_introduction
 *   5 Supporting Documents .... nomination_documents
 *   6 Nomination Fee .......... nomination_payments (+ fee_amount snapshot)
 *
 * snapshot_* columns hold the SRS §9.1 auto-fetched member details, frozen at
 * submission — they are NOT form fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nominations', function (Blueprint $table) {
            $table->id();
            $table->string('nomination_id', 30)->nullable()->unique(); // "Unique Nomination ID" (format BD-04)
            $table->foreignId('election_id')->constrained('elections');
            $table->unsignedBigInteger('election_position_id');
            $table->foreignId('member_id')->constrained('members');
            $table->longText('manifesto')->nullable();
            $table->text('candidate_introduction')->nullable();
            $table->decimal('fee_amount', 12, 2)->nullable();          // snapshot of the applicable fee
            $table->char('currency', 3)->default('INR');
            $table->string('status', 30)->index();                     // NominationStatus (SRS §9.3)
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users');
            $table->text('rejection_reason')->nullable();              // mandatory on rejection (SRS §9.3)
            $table->timestamp('withdrawn_at')->nullable();
            $table->text('withdrawal_reason')->nullable();
            $table->string('snapshot_member_name', 150)->nullable();
            $table->string('snapshot_membership_id', 30)->nullable();
            $table->string('snapshot_mobile', 16)->nullable();
            $table->string('snapshot_email', 255)->nullable();
            $table->foreignId('snapshot_photo_file_upload_id')->nullable()->constrained('file_uploads');
            $table->text('snapshot_address')->nullable();
            $table->string('snapshot_institution_name', 200)->nullable();
            $table->string('snapshot_designation', 150)->nullable();
            $table->timestamps();

            $table->foreign(['election_id', 'election_position_id'], 'nominations_election_position_fk')
                ->references(['election_id', 'id'])->on('election_positions');
            // One nomination per member per post per election (SRS §9.3).
            $table->unique(['election_id', 'election_position_id', 'member_id'], 'nominations_unique_member_post');
        });

        Schema::create('nomination_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nomination_id')->constrained('nominations');
            $table->foreignId('file_upload_id')->constrained('file_uploads');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Append-only.
        Schema::create('nomination_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nomination_id')->constrained('nominations');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('changed_at')->useCurrent();
            $table->json('metadata')->nullable();
            $table->index(['nomination_id', 'changed_at']);
        });

        Schema::create('nomination_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nomination_id')->constrained('nominations');
            $table->foreignId('payment_transaction_id')->unique()->constrained('payment_transactions');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('INR');
            $table->timestamps();
        });

        // Approved nominations → candidates (SRS §9.2 step 7).
        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('elections');
            $table->unsignedBigInteger('election_position_id');
            $table->foreignId('member_id')->constrained('members');
            $table->foreignId('nomination_id')->unique()->constrained('nominations');
            $table->string('status', 20);                              // approved | withdrawn
            $table->timestamp('published_at')->nullable();             // final candidate list publication
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->foreign(['election_id', 'election_position_id'], 'candidates_election_position_fk')
                ->references(['election_id', 'id'])->on('election_positions');
            $table->unique(['election_id', 'election_position_id', 'member_id'], 'candidates_unique_member_post');
            // Target of the ballot_options composite FK (candidate must belong to the post).
            $table->unique(['election_position_id', 'id'], 'candidates_position_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('nomination_payments');
        Schema::dropIfExists('nomination_status_history');
        Schema::dropIfExists('nomination_documents');
        Schema::dropIfExists('nominations');
    }
};
