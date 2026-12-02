<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §18 file_uploads: registry of every stored file (private documents,
 * receipts, ID cards, website assets). Files on the `private` disk are only
 * streamed through authorized controllers, addressed by the random `uuid`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_uploads', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();                   // random v4, used in download URLs
            $table->string('disk', 20);                           // private | public
            $table->string('path', 500);                          // random file name, never the original
            $table->string('original_name', 255);
            $table->string('mime_type', 100);                     // sniffed, not trusted from extension
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('purpose', 40)->index();               // profile_photo, identity_proof, nomination_document, ...
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users');
            $table->json('metadata')->nullable();                 // e.g. image dimensions
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['disk', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_uploads');
    }
};
