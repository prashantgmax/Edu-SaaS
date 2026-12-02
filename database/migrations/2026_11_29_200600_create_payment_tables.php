<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments (SRS §7). payment_transactions is the gateway-level ledger; domain
 * tables (membership_payments, nomination_payments) link a payable to it.
 * Money is DECIMAL(12,2). Payment rows are never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();            // internal, non-guessable
            $table->string('payable_type', 60);                   // membership application / renewal / nomination
            $table->unsignedBigInteger('payable_id');
            $table->string('purpose', 30);                        // registration_fee | renewal_fee | nomination_fee
            $table->foreignId('user_id')->constrained('users');   // payer
            $table->decimal('amount', 12, 2);                     // calculated on the server, never from the client
            $table->char('currency', 3)->default('INR');
            $table->string('status', 30);                         // PaymentStatus
            $table->string('gateway', 30);                        // razorpay | other approved provider
            $table->string('gateway_order_id', 100)->nullable()->unique();
            $table->string('gateway_payment_id', 100)->nullable()->unique();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('signature_verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            // At most ONE open (created/pending) order per payable + purpose, enforced by MySQL
            // even under concurrent requests. NULL for closed orders, so history is unlimited.
            $table->string('active_payable_key', 140)->nullable()
                ->storedAs("CASE WHEN `status` IN ('created', 'pending') THEN CONCAT(`payable_type`, ':', `payable_id`, ':', `purpose`) ELSE NULL END");
            $table->unique('active_payable_key', 'payment_transactions_one_open_order');

            $table->index(['payable_type', 'payable_id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('membership_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');
            $table->foreignId('member_membership_id')->nullable()->constrained('member_memberships');
            $table->foreignId('payment_transaction_id')->unique()->constrained('payment_transactions');
            $table->string('purpose', 30);                        // registration_fee | renewal_fee
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('INR');
            $table->timestamps();
        });

        // Raw gateway events; gateway_event_id makes webhook processing idempotent.
        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 30);
            $table->string('gateway_event_id', 150)->nullable()->unique();
            $table->string('event_type', 100);
            $table->boolean('signature_valid');
            $table->json('payload');
            $table->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions');
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->text('processing_error')->nullable();
            $table->timestamps();
            $table->index(['gateway', 'event_type']);
        });

        // SRS §7 refund RECORDS. Whether refunds are executed through the gateway is BD-11.
        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_transaction_id')->constrained('payment_transactions');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('INR');
            $table->text('reason');
            $table->string('status', 20);                         // recorded | processed
            $table->string('gateway_refund_id', 100)->nullable()->unique();
            $table->foreignId('recorded_by_user_id')->constrained('users');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_transaction_id')->unique()->constrained('payment_transactions');
            $table->string('receipt_number', 40)->unique();       // format BD-04
            $table->timestamp('issued_at');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('INR');
            $table->string('payer_name', 150);
            $table->string('purpose', 30);
            $table->foreignId('file_upload_id')->nullable()->constrained('file_uploads');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_receipts');
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('membership_payments');
        Schema::dropIfExists('payment_transactions');
    }
};
