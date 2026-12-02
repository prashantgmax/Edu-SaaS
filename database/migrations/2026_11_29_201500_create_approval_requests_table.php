<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Maker-checker / two-person approval (SRS §14, Phase 12).
 *
 * subject_fingerprint = hash of the target's state when the request was made,
 * so a request becomes stale if the target changed afterwards. Which actions
 * need approval is business decision BD-27.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('action_key', 80);
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('election_id')->nullable()->constrained('elections');
            $table->json('payload');                              // snapshot of the proposed change
            $table->char('subject_fingerprint', 64);
            $table->text('reason');
            $table->string('status', 20);                         // pending | approved | rejected | expired | executed | stale
            $table->foreignId('requested_by_user_id')->constrained('users');
            $table->timestamp('requested_at')->useCurrent();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_comment')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'action_key']);
            $table->index(['subject_type', 'subject_id']);
        });

        // Maker ≠ checker, enforced by MySQL as well as by the application.
        DB::statement('ALTER TABLE `approval_requests` ADD CONSTRAINT `approval_requests_maker_is_not_checker` '
            .'CHECK (`decided_by_user_id` IS NULL OR `decided_by_user_id` <> `requested_by_user_id`)');
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
