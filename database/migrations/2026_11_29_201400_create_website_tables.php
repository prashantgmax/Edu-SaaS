<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §15 public website CMS. Content is supplied by the organization.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Key/value settings (logo, organization name, contact details, social links).
        Schema::create('website_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('group', 40)->index();
            $table->json('value')->nullable();                    // bilingual values as {"en": "...", "hi": "..."}
            $table->boolean('is_public')->default(false);         // exposed by the public API
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('website_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title_en', 200);
            $table->string('title_hi', 200);
            $table->longText('content_en')->nullable();
            $table->longText('content_hi')->nullable();
            $table->string('meta_description_en', 300)->nullable();
            $table->string('meta_description_hi', 300)->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 250);
            $table->string('title_hi', 250);
            $table->longText('body_en')->nullable();
            $table->longText('body_hi')->nullable();
            $table->foreignId('attachment_file_upload_id')->nullable()->constrained('file_uploads');
            $table->dateTime('publish_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_published', 'publish_at']);
        });

        Schema::create('gallery_albums', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 200);
            $table->string('title_hi', 200);
            $table->text('description_en')->nullable();
            $table->text('description_hi')->nullable();
            $table->foreignId('cover_file_upload_id')->nullable()->constrained('file_uploads');
            $table->boolean('is_published')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('gallery_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gallery_album_id')->constrained('gallery_albums');
            $table->foreignId('file_upload_id')->constrained('file_uploads');
            $table->string('caption_en', 300)->nullable();
            $table->string('caption_hi', 300)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leadership_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 150);
            $table->string('name_hi', 150);
            $table->string('designation_en', 150);
            $table->string('designation_hi', 150);
            $table->text('bio_en')->nullable();
            $table->text('bio_hi')->nullable();
            $table->foreignId('photo_file_upload_id')->nullable()->constrained('file_uploads');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leadership_profiles');
        Schema::dropIfExists('gallery_images');
        Schema::dropIfExists('gallery_albums');
        Schema::dropIfExists('notices');
        Schema::dropIfExists('website_pages');
        Schema::dropIfExists('website_settings');
    }
};
