<?php

namespace Tests\Feature\Payments;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\AdminActivityLog;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PaymentRefund;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Services\Payments\ReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 7: refund record, receipt generation, payment status and
 * history for administrators, admin reconciliation, permissions.
 */
class RefundReceiptAndAdminTest extends TestCase
{
    use BuildsApplications, CreatesAdmins, FakesRazorpay, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->fakeRazorpay();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->admin = $this->superAdmin();
    }

    /**
     * A member who paid the given registration fee.
     */
    private function paidTransaction(string $fee = '500.00', array $personal = []): PaymentTransaction
    {
        $user = $this->applicant();
        $member = $this->completeDraft($user, MembershipPlan::factory()->create(['registration_fee' => $fee]));
        if ($personal !== []) {
            $member->forceFill($personal)->save();
        }

        $tx = app(PaymentService::class)->startRegistrationPayment($member->fresh(), $user);
        $this->postWebhook($this->paymentEvent('payment.captured',
            $this->gatewayPayment($tx->gateway_order_id, 'captured', (int) round(((float) $fee) * 100))))->assertOk();

        return $tx->fresh();
    }

    public function test_receipts_are_numbered_sequentially_and_rendered_as_pdf(): void
    {
        $first = $this->paidTransaction();
        $second = $this->paidTransaction('150.50');

        $this->assertSame('RCPT-000001', $first->receipt->receipt_number);
        $this->assertSame('RCPT-000002', $second->receipt->receipt_number);
        $this->assertSame('150.50', $second->receipt->amount);
        $this->assertSame('registration_fee', $second->receipt->purpose);

        $pdf = app(ReceiptService::class)->pdf($first->receipt);
        $this->assertStringStartsWith('%PDF-', $pdf);

        // Member: own receipt (web page + PDF); other members: not found.
        $this->actingAs($first->user, 'web')->get("/member/payments/{$first->reference}/receipt")->assertOk()->assertSee('RCPT-000001');
        $download = $this->get("/member/payments/{$first->reference}/receipt.pdf")->assertOk();
        $this->assertSame('application/pdf', $download->headers->get('Content-Type'));
        $this->assertStringContainsString('receipt-RCPT-000001.pdf', (string) $download->headers->get('Content-Disposition'));
        $this->get("/member/payments/{$second->reference}/receipt.pdf")->assertNotFound();

        // Administrator with payments.view.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'admin')->get("/admin/payments/{$second->id}/receipt.pdf")->assertOk();
    }

    public function test_receipt_pdf_never_contains_hindi_text(): void
    {
        $tx = $this->paidTransaction('500.00', ['full_name' => 'आशा कुमारी वर्मा']);
        $this->assertSame('आशा कुमारी वर्मा', $tx->receipt->payer_name);

        $html = view('pdf.receipt', app(ReceiptService::class)->pdfData($tx->receipt))->render();
        $this->assertDoesNotMatchRegularExpression('/\p{Devanagari}/u', $html);
        $this->assertStringContainsString(__('payments.receipt.pdf_name_note', [], 'en'), $html);

        // The online receipt shows the name.
        $this->actingAs($tx->user, 'web')->get("/member/payments/{$tx->reference}/receipt")->assertSee('आशा कुमारी वर्मा');

        $latin = $this->paidTransaction('500.00', ['full_name' => 'Ravi Kumar']);
        $this->assertStringContainsString('Ravi Kumar', view('pdf.receipt', app(ReceiptService::class)->pdfData($latin->receipt))->render());
    }

    public function test_refunds_are_recorded_and_audited(): void
    {
        $tx = $this->paidTransaction('500.00');
        $this->actingAs($this->admin, 'admin');

        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '200', 'reason' => 'Duplicate charge (partial)', 'gateway_refund_id' => 'rfnd_A1'])
            ->assertRedirect(route('admin.payments.show', $tx))
            ->assertSessionHas('status', __('payments.admin.refund_recorded'));
        $this->assertSame(PaymentStatus::PartiallyRefunded, $tx->fresh()->status);

        // More than what is left, zero, or the same gateway refund id again: refused.
        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '300.01', 'reason' => 'Too much'])->assertSessionHas('error', __('payments.errors.refund_amount'));
        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '0', 'reason' => 'Zero'])->assertSessionHas('error', __('payments.errors.refund_amount'));
        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '10', 'reason' => 'Again', 'gateway_refund_id' => 'rfnd_A1'])->assertSessionHas('error', __('payments.errors.refund_duplicate'));
        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '10'])->assertSessionHasErrors('reason');
        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '-5', 'reason' => 'x'])->assertSessionHasErrors('amount');

        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '300.00', 'reason' => 'Rest refunded'])->assertSessionHas('status');
        $tx->refresh();
        $this->assertSame(PaymentStatus::Refunded, $tx->status);
        $this->assertSame(2, PaymentRefund::query()->where('payment_transaction_id', $tx->id)->count());
        $this->assertSame('recorded', PaymentRefund::query()->first()->status);
        $this->assertSame($this->admin->id, PaymentRefund::query()->first()->recorded_by_user_id);

        $logs = AdminActivityLog::query()->where('action', 'refund.recorded')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame('200.00', $logs[0]->new_value['refund_amount']);
        $this->assertSame('partially_refunded', $logs[0]->new_value['status']);
        $this->assertSame('Duplicate charge (partial)', $logs[0]->reason);

        // Fully refunded: nothing more can be recorded; the membership is untouched (BD-11).
        $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '1', 'reason' => 'x'])->assertSessionHas('error', __('payments.errors.not_refundable'));
        $this->assertSame(MembershipStatus::Submitted, Member::query()->whereKey($tx->payable_id)->value('status'));
    }

    public function test_unpaid_payments_cannot_be_refunded(): void
    {
        $user = $this->applicant();
        $member = $this->completeDraft($user, MembershipPlan::factory()->create(['registration_fee' => '100.00']));
        $tx = app(PaymentService::class)->startRegistrationPayment($member->fresh(), $user);

        $this->actingAs($this->admin, 'admin')
            ->post("/admin/payments/{$tx->id}/refunds", ['amount' => '100', 'reason' => 'x'])
            ->assertSessionHas('error', __('payments.errors.not_refundable'));
        $this->assertSame(0, PaymentRefund::query()->count());
    }

    public function test_admin_screens_show_status_history_and_flags(): void
    {
        $paid = $this->paidTransaction('500.00');
        $paid->forceFill(['metadata' => ['review_required' => true, 'flags' => [['reason' => 'duplicate_capture', 'at' => now()->toIso8601String()]]]])->save();
        $this->actingAs($this->admin, 'admin');

        $this->get('/admin/payments')->assertOk()->assertSee($paid->reference)->assertSee(__('payments.admin.review_notice', ['count' => 1]));
        $this->get('/admin/payments?review=1')->assertOk()->assertSee($paid->reference);
        $this->get('/admin/payments?status=failed')->assertOk()->assertDontSee($paid->reference);
        $this->get('/admin/payments?q='.$paid->receipt->receipt_number)->assertOk()->assertSee($paid->reference);
        $this->get('/admin/payments?q='.$paid->gateway_payment_id)->assertOk()->assertSee($paid->reference);

        $this->get("/admin/payments/{$paid->id}")->assertOk()
            ->assertSee($paid->gateway_order_id)
            ->assertSee(__('payments.admin.flag_reasons.duplicate_capture'))
            ->assertSee('payment.captured')
            ->assertSee(__('payments.admin.record_refund'));

        $this->get('/admin/payments/report')->assertOk()->assertSee('₹500.00')->assertSee(__('payments.purposes.registration_fee'));
        $this->get('/admin/payments/report?from=2020-01-02&to=2020-01-01')->assertSessionHasErrors('to');
    }

    public function test_admin_reconcile_button_asks_the_gateway_and_is_audited(): void
    {
        $user = $this->applicant();
        $member = $this->completeDraft($user, MembershipPlan::factory()->create(['registration_fee' => '100.00']));
        $tx = app(PaymentService::class)->startRegistrationPayment($member->fresh(), $user);
        $this->gatewayPayment($tx->gateway_order_id, 'captured', 10000);

        $this->actingAs($this->admin, 'admin')
            ->post("/admin/payments/{$tx->id}/reconcile")
            ->assertSessionHas('status', __('payments.admin.reconcile_updated'));

        $this->assertSame(PaymentStatus::Paid, $tx->fresh()->status);
        $log = AdminActivityLog::query()->where('action', 'payment.reconciled')->sole();
        $this->assertSame('created', $log->old_value['status']);
        $this->assertSame('paid', $log->new_value['status']);
    }

    public function test_officers_and_members_cannot_use_payment_administration(): void
    {
        $tx = $this->paidTransaction();

        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $officer) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($officer, 'admin');
            $this->get('/admin/payments')->assertForbidden();
            $this->get("/admin/payments/{$tx->id}")->assertForbidden();
            $this->post("/admin/payments/{$tx->id}/refunds", ['amount' => '1', 'reason' => 'x'])->assertForbidden();
            $this->post("/admin/payments/{$tx->id}/reconcile")->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($tx->user, 'web')->get('/admin/payments')->assertRedirect(route('admin.login'));
        $this->assertSame(0, PaymentRefund::query()->count());
    }

    public function test_member_history_and_hindi_screens(): void
    {
        $tx = $this->paidTransaction();
        $tx->user->forceFill(['locale' => 'hi'])->save();

        $this->actingAs($tx->user->fresh(), 'web')
            ->get('/member/payments')->assertOk()
            ->assertSee('भुगतान')->assertSee('पंजीकरण शुल्क')->assertSee($tx->receipt->receipt_number);
    }
}
