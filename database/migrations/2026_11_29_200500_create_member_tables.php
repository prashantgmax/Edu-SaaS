<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §18 User & Membership tables.
 *
 * The 15 registration fields (SRS §4.1) map to:
 *   1 Full Name ............... members.full_name
 *   2 Father's/Husband Name ... members.father_or_husband_name
 *   3 Date of Birth ........... members.date_of_birth
 *   4 Gender .................. members.gender_option_id → master_options
 *   5 Mobile Number ........... users.mobile (+ users.mobile_verified_at)
 *   6 Email ................... users.email
 *   7 Address ................. member_addresses.address
 *   8 PIN Code ................ member_addresses.pin_code
 *   9 Education Qualification . members.education_qualification_option_id
 *  10 Profession .............. members.profession_option_id
 *  11 Institution Name ........ members.institution_name
 *  12 Designation ............. members.designation_option_id / designation_other (C-24)
 *  13 Experience .............. members.experience_years (C-24)
 *  14 Profile Photo ........... member_documents (profile_photo)
 *  15 Identity Proof .......... member_documents (identity_proof)
 *
 * Profile columns are nullable because a Draft (SRS §4.3) may be incomplete;
 * required-ness is enforced on submission (C-17). No extra profile fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users');
            $table->string('registration_reference', 30)->nullable()->unique(); // on submission (format BD-04)
            $table->string('membership_id', 30)->nullable()->unique();          // on approval (format BD-04)
            $table->string('full_name', 150)->nullable();
            $table->string('father_or_husband_name', 150)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->foreignId('gender_option_id')->nullable()->constrained('master_options');
            $table->foreignId('education_qualification_option_id')->nullable()->constrained('master_options');
            $table->foreignId('profession_option_id')->nullable()->constrained('master_options');
            $table->string('institution_name', 200)->nullable();
            $table->foreignId('designation_option_id')->nullable()->constrained('master_options');
            $table->string('designation_other', 150)->nullable();
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->foreignId('membership_plan_id')->nullable()->constrained('membership_plans');
            $table->string('status', 30)->default('draft')->index();            // MembershipStatus (SRS §4.3)
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index('full_name');                                         // general search (C-05)
        });

        Schema::create('member_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');
            $table->string('type', 20)->default('primary');
            $table->text('address')->nullable();
            $table->char('pin_code', 6)->nullable()->index();
            $table->foreignId('location_id')->nullable()->constrained('locations'); // PIN resolved against Location Master
            $table->timestamps();
            $table->unique(['member_id', 'type']);
        });

        Schema::create('member_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');
            $table->string('document_type', 30);                 // profile_photo | identity_proof
            $table->foreignId('file_upload_id')->constrained('file_uploads');
            $table->string('review_status', 20)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->boolean('is_current')->default(true);        // replaced documents keep their history
            $table->timestamps();
            $table->index(['member_id', 'document_type', 'is_current']);
        });

        // Membership periods. Plan and fee are SNAPSHOTTED so later plan edits never change history.
        Schema::create('member_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');
            $table->foreignId('membership_plan_id')->constrained('membership_plans');
            $table->string('period_type', 20);                   // initial | renewal
            $table->date('starts_on');
            $table->date('expires_on')->nullable();              // null when the plan has no validity (C-12)
            $table->string('status', 20);                        // active | expired | superseded
            $table->string('plan_code', 40);
            $table->string('plan_name_en', 150);
            $table->string('plan_name_hi', 150);
            $table->decimal('registration_fee', 12, 2);
            $table->decimal('renewal_fee', 12, 2);
            $table->char('currency', 3)->default('INR');
            $table->unsignedSmallInteger('validity_months')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['member_id', 'status']);
            $table->index('expires_on');
        });

        // Append-only: every membership status transition.
        Schema::create('membership_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('changed_at')->useCurrent();
            $table->json('metadata')->nullable();
            $table->index(['member_id', 'changed_at']);
        });

        // SRS §5.1 Digital ID card. verification_token = random QR token (never the membership number).
        Schema::create('membership_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');
            $table->foreignId('member_membership_id')->nullable()->constrained('member_memberships');
            $table->string('verification_token', 64)->unique();
            $table->string('status', 20);                        // active | superseded | revoked
            $table->date('valid_until')->nullable();
            $table->foreignId('file_upload_id')->nullable()->constrained('file_uploads');
            $table->timestamp('generated_at')->nullable();
            $table->foreignId('generated_by_user_id')->nullable()->constrained('users');
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();
            $table->index(['member_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_cards');
        Schema::dropIfExists('membership_status_history');
        Schema::dropIfExists('member_memberships');
        Schema::dropIfExists('member_documents');
        Schema::dropIfExists('member_addresses');
        Schema::dropIfExists('members');
    }
};
