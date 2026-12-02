<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OTP store (Phase 3), notification templates / delivery logs and WhatsApp
 * consent (SRS §13, C-15). The `notifications` table (Website channel)
 * already exists from Phase 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        // OTPs are stored HASHED, bound to a purpose, single use, with attempt limits.
        // Never logged and never returned by any API.
        Schema::create('otp_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users'); // null before the account exists (C-13)
            $table->string('purpose', 30);                         // registration | login | password_reset | voting_step_up | admin_mfa
            $table->string('channel', 20);                         // whatsapp | email (no SMS)
            $table->char('identifier_hash', 64);                   // HMAC of the destination
            $table->string('destination_masked', 100);
            $table->char('code_hash', 64);                         // HMAC of the code, never the code
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts');
            $table->unsignedTinyInteger('send_count')->default(1);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->json('context')->nullable();                   // e.g. election_id for voting step-up
            $table->timestamps();
            $table->index(['identifier_hash', 'purpose', 'created_at']);
            $table->index('expires_at');
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 60);
            $table->string('channel', 20);                         // email | whatsapp | website
            $table->string('locale', 5);                           // en | hi
            $table->string('subject', 255)->nullable();
            $table->text('body');
            $table->string('whatsapp_template_name', 100)->nullable();
            $table->string('whatsapp_language', 10)->nullable();
            $table->string('whatsapp_approval_status', 20)->nullable();
            $table->json('variables')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['event_key', 'channel', 'locale']);
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->char('notification_uuid', 36)->nullable()->index();
            $table->string('event_key', 60);
            $table->string('channel', 20);
            $table->string('notifiable_type', 60)->nullable();
            $table->unsignedBigInteger('notifiable_id')->nullable();
            $table->string('recipient_masked', 100)->nullable();
            $table->string('provider', 30)->nullable();
            $table->string('provider_message_id', 150)->nullable()->index();
            $table->string('status', 20)->index();                 // queued | sent | failed | delivered | read
            $table->text('error')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id']);
        });

        // Append-only consent history; the latest row per (user, channel) is current.
        Schema::create('communication_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('channel', 20);                         // whatsapp
            $table->string('status', 20);                          // opted_in | opted_out
            $table->string('source', 40);                          // registration_form | profile | api
            $table->timestamp('consented_at')->useCurrent();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'channel', 'consented_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_consents');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('otp_verifications');
    }
};
