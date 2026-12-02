<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference data: dropdown masters, Location Master (address reference only,
 * C-02), membership plans, election levels, positions, support categories,
 * concurrency-safe ID sequences.
 *
 * Values are business decisions — nothing here is seeded with amounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SRS §4.1 dropdowns: gender, education_qualification, profession, designation.
        Schema::create('master_options', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('code', 60);
            $table->string('name_en', 150);
            $table->string('name_hi', 150);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);         // inactive: hidden from forms, kept on old records
            $table->boolean('is_placeholder')->default(false);   // seeded TODO value awaiting the organization
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['type', 'code']);
            $table->index(['type', 'is_active', 'sort_order']);
        });

        // Location Master (SRS §2.1, §18): ADDRESS REFERENCE ONLY (C-02).
        // Never used for permissions, election scope or report hierarchy.
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('locations');
            $table->string('level', 20);                          // state | district | pin_code
            $table->string('code', 20)->nullable();               // e.g. PIN code for level pin_code
            $table->string('name_en', 150);
            $table->string('name_hi', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['level', 'parent_id', 'code']);
            $table->index(['level', 'code']);
        });

        // SRS §7. Fees are entered by an administrator — no defaults, no hardcoded amounts.
        Schema::create('membership_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name_en', 150);
            $table->string('name_hi', 150);
            $table->text('description_en')->nullable();
            $table->text('description_hi')->nullable();
            $table->decimal('registration_fee', 12, 2);
            $table->decimal('renewal_fee', 12, 2);                // "Annual / Renewal Fee"
            $table->char('currency', 3)->default('INR');
            $table->unsignedSmallInteger('validity_months')->nullable(); // C-12: null = not defined / no expiry
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        // SRS §8.2 (C-03): seeded with "National" only.
        Schema::create('election_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_en', 100);
            $table->string('name_hi', 100);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        // Position master (C-25): seeded with the three SRS §8.3 positions.
        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_level_id')->constrained('election_levels');
            $table->string('code', 50)->unique();
            $table->string('name_en', 150);
            $table->string('name_hi', 150);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // SRS §17: Registration, Membership, Payment, Nomination, Voting, Other.
        Schema::create('support_ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_en', 100);
            $table->string('name_hi', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Concurrency-safe counters (row locked with SELECT ... FOR UPDATE) for
        // Membership ID, Registration Reference, Nomination ID, Receipt Number.
        // Formats are business decision BD-04.
        Schema::create('id_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('sequence_key', 80)->unique();
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_sequences');
        Schema::dropIfExists('support_ticket_categories');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('election_levels');
        Schema::dropIfExists('membership_plans');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('master_options');
    }
};
