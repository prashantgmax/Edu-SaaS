<?php

namespace App\Services\Payments;

use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\Nomination;
use App\Models\PaymentReceipt;
use App\Models\PaymentTransaction;
use App\Support\DateTimeDisplay;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfText;
use App\Support\Sequence;

/**
 * Automatic receipts (SRS §7). A receipt row is issued once, the moment a
 * payment becomes Paid, and never changes; the PDF is rendered from that row
 * on demand, so it is always identical and can move to another PDF engine
 * after the C-08 decision.
 *
 * Receipt number: PREFIX-000001, sequential (id_sequences) — interim format
 * until BD-04 is decided. No tax lines (BD-10).
 *
 * The PDF is English only (CLAUDE.md: no Hindi text in PDFs until C-08):
 * a payer name in another script is not printed there; the online receipt
 * page shows it.
 */
final class ReceiptService
{
    public const SEQUENCE_KEY = 'payment_receipt';

    public function __construct(private readonly PdfRenderer $pdf) {}

    /**
     * Must run inside the transaction that marks the payment Paid.
     */
    public function issue(PaymentTransaction $transaction): PaymentReceipt
    {
        $existing = PaymentReceipt::query()->where('payment_transaction_id', $transaction->getKey())->first();
        if ($existing !== null) {
            return $existing;
        }

        $prefix = strtoupper((string) config('payments.receipt_prefix', 'RCPT'));
        $digits = max(1, (int) config('payments.receipt_number_digits', 6));
        $number = str_pad((string) Sequence::next(self::SEQUENCE_KEY), $digits, '0', STR_PAD_LEFT);

        $receipt = (new PaymentReceipt)->forceFill([
            'payment_transaction_id' => $transaction->getKey(),
            'receipt_number' => $prefix === '' ? $number : $prefix.'-'.$number,
            'issued_at' => now(),
            'amount' => $transaction->amount,
            'currency' => $transaction->currency,
            'payer_name' => mb_substr(self::payerName($transaction), 0, 150),
            'purpose' => $transaction->purpose,
        ]);
        $receipt->save();

        return $receipt;
    }

    public static function payerName(PaymentTransaction $transaction): string
    {
        $memberId = match ($transaction->payable_type) {
            (new Member)->getMorphClass() => $transaction->payable_id,
            (new MemberMembership)->getMorphClass() => MemberMembership::query()->whereKey($transaction->payable_id)->value('member_id'),
            (new Nomination)->getMorphClass() => Nomination::query()->whereKey($transaction->payable_id)->value('member_id'),
            default => null,
        };
        if ($memberId !== null) {
            $name = Member::query()->whereKey($memberId)->value('full_name');
            if (filled($name)) {
                return (string) $name;
            }
        }

        return (string) $transaction->user?->name;
    }

    /**
     * True when the text can be printed by the current PDF engine (Latin
     * script plus common punctuation / digits).
     */
    public static function printableInPdf(?string $text): bool
    {
        return PdfText::printable($text);
    }

    public function pdf(PaymentReceipt $receipt): string
    {
        return $this->pdf->render('pdf.receipt', $this->pdfData($receipt));
    }

    /**
     * Everything the PDF shows — English only (C-08).
     *
     * @return array<string, mixed>
     */
    public function pdfData(PaymentReceipt $receipt): array
    {
        return [
            'receipt' => $receipt,
            'transaction' => $receipt->paymentTransaction()->firstOrFail(),
            'organization' => (string) config('eams.organization.name_en'),
            'purpose' => __('payments.purposes.'.$receipt->purpose, [], 'en'),
            'payerName' => self::printableInPdf($receipt->payer_name) ? $receipt->payer_name : null,
            'issuedAt' => DateTimeDisplay::toDisplay($receipt->issued_at)->format((string) config('eams.formats.datetime', 'd-m-Y h:i A')),
            'amount' => number_format((float) $receipt->amount, 2, '.', ','),
        ];
    }
}
