<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §17 Support & helpdesk. Statuses are proposed (BD-35).
 * Attachments live on the private disk (file_uploads).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 30)->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('member_id')->nullable()->constrained('members');
            $table->foreignId('support_ticket_category_id')->constrained('support_ticket_categories');
            $table->string('subject', 200);
            $table->text('description');
            $table->string('status', 20);                         // TicketStatus
            $table->foreignId('attachment_file_upload_id')->nullable()->constrained('file_uploads');
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index('status');
        });

        Schema::create('support_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets');
            $table->foreignId('user_id')->constrained('users');
            $table->boolean('is_staff')->default(false);
            $table->text('message');
            $table->foreignId('attachment_file_upload_id')->nullable()->constrained('file_uploads');
            $table->timestamps();
            $table->index(['support_ticket_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_replies');
        Schema::dropIfExists('support_tickets');
    }
};
