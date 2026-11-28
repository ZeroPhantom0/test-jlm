<?php

namespace Tests\Unit;

use App\Services\GcashReceiptVerifier;
use Carbon\Carbon;
use Tests\TestCase;

class GcashReceiptVerifierTest extends TestCase
{
    private GcashReceiptVerifier $v;

    protected function setUp(): void
    {
        parent::setUp();
        $this->v = new GcashReceiptVerifier();
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Express Send receipt as OCR.space returns it with isTable=true. */
    private function receipt(string $amount = '550.00', string $ref = '1234 567 890123', string $date = 'Nov 26, 2026 9:41 PM'): string
    {
        return implode("\r\n", [
            "GCash",
            "Sent via GCash",
            "JU*N D.",
            "+63 917 123 4567",
            "Amount\t{$amount}",
            "Total Amount Sent\t₱{$amount}",
            "Ref No. {$ref}\t{$date}",
            "Get up to P5,000 cashback! Save 20.00 today",
        ]);
    }

    public function test_reads_a_clean_express_send_receipt(): void
    {
        $r = $this->v->verify($this->receipt(), 550.00);

        $this->assertSame('verified', $r['status']);
        $this->assertSame('1234567890123', $r['reference_number']);
        $this->assertSame(550.0, $r['amount']);
        $this->assertSame('JU*N D.', $r['recipient']);
        $this->assertSame('+63 917 123 4567', $r['recipient_number']);
        $this->assertStringStartsWith('2026-11-26T21:41', $r['sent_at']);
    }

    public function test_amount_with_thousands_and_ocr_misreads(): void
    {
        $r = $this->v->verify($this->receipt('1,25O.00', '12З4 567 89O123'), 1250.00);
        // "З" is not a digit look-alike we fix: no ref → not verified
        $this->assertNotSame('verified', $r['status']);

        $r = $this->v->verify($this->receipt('1,25O.00', '1234 S67 89O123'), 1250.00);
        $this->assertSame('verified', $r['status']);
        $this->assertSame('1234567890123', $r['reference_number']);
        $this->assertSame(1250.0, $r['amount']);
    }

    public function test_wrong_amount_is_refused(): void
    {
        $r = $this->v->verify($this->receipt('500.00'), 550.00);
        $this->assertSame('failed', $r['status']);
        $this->assertStringContainsString('₱500.00', $r['message']);
    }

    public function test_promo_banner_numbers_are_ignored(): void
    {
        $text = "GCash\nAmount\t300.00\nTotal Amount Sent\t300.00\nRef No. 9876 543 210987 Nov 27, 2026 8:00 AM\nWin P5,000.00 in GCash rewards";
        $r = $this->v->verify($text, 300.00);
        $this->assertSame('verified', $r['status']);
        $this->assertSame([300.0], $r['amounts']);
    }

    public function test_label_and_value_on_separate_lines(): void
    {
        $text = "GCash\nTotal Amount Sent\n₱ 750.00\nRef No.\n5555 666 777888\nNov 27, 2026 10:00 AM";
        $r = $this->v->verify($text, 750.00);
        $this->assertSame('verified', $r['status']);
        $this->assertSame('5555666777888', $r['reference_number']);
    }

    public function test_not_a_gcash_receipt(): void
    {
        $r = $this->v->verify("BDO Online\nTransfer successful\nAmount 550.00\nReference 123456", 550.00);
        $this->assertSame('failed', $r['status']);
    }

    public function test_missing_ref_needs_a_clearer_screenshot(): void
    {
        $r = $this->v->verify("GCash\nAmount 550.00\nTotal Amount Sent 550.00", 550.00);
        $this->assertSame('pending_review', $r['status']);
        $this->assertNull($r['reference_number']);
    }

    public function test_old_receipts_are_refused(): void
    {
        $r = $this->v->verify($this->receipt(date: 'Sep 1, 2026 9:00 AM'), 550.00);
        $this->assertSame('failed', $r['status']);
        $this->assertStringContainsString('older than', $r['message']);
    }

    public function test_recipient_number_must_match_when_configured(): void
    {
        $this->assertSame('verified', $this->v->verify($this->receipt(), 550.00, '0917-123-4567')['status']);
        $this->assertSame('failed', $this->v->verify($this->receipt(), 550.00, '0918-999-0000')['status']);
    }

    public function test_checklist_reports_every_failure_not_just_the_first(): void
    {
        $r = $this->v->verify($this->receipt('500.00', date: 'Sep 1, 2026 9:00 AM'), 550.00);
        $byKey = array_column($r['checks'], 'ok', 'key');

        $this->assertTrue($byKey['gcash']);
        $this->assertTrue($byKey['reference']);
        $this->assertTrue($byKey['amount_read']);
        $this->assertFalse($byKey['amount_match']);
        $this->assertFalse($byKey['date']);
    }

    public function test_reads_9_digit_pay_online_and_alphanumeric_instapay_refs(): void
    {
        $this->assertSame('123456789', $this->v->parse("GCash\nRef No. 123 456 789 Nov 27, 2026")['reference_number']);
        $this->assertSame('IP20261127ABC1234567', $this->v->parse("GCash\nReference No: IP20261127-ABC1234567\nNov 27, 2026")['reference_number']);
        // Too short to be a ref
        $this->assertNull($this->v->parse("GCash\nRef No. 12345 Nov 27, 2026")['reference_number']);
    }

    public function test_normalize_reference(): void
    {
        $this->assertSame('1234567890123', GcashReceiptVerifier::normalizeReference(' 1234 567-890123 '));
        $this->assertSame('IP2026ABC', GcashReceiptVerifier::normalizeReference('ip-2026 abc'));
        $this->assertNull(GcashReceiptVerifier::normalizeReference('  '));
    }

    public function test_typed_ref_must_match_the_receipt(): void
    {
        $ok = $this->v->verify($this->receipt(), 550.00, typedRef: '1234-567-890123');
        $this->assertSame('verified', $ok['status']);

        $bad = $this->v->verify($this->receipt(), 550.00, typedRef: '9999999999999');
        $this->assertSame('failed', $bad['status']);
        $this->assertStringContainsString('does not match', $bad['message']);
        $this->assertFalse(array_column($bad['checks'], 'ok', 'key')['reference']);
    }

    public function test_typed_ref_is_found_when_ocr_missed_the_label(): void
    {
        // Label misread ("Rcf N0"), ref split oddly: found only via the typed ref
        $text = "GCash\nTotal Amount Sent 550.00\nRcf N0 58765 43210 Nov 27, 2026 8:00 AM";
        $this->assertNotSame('verified', $this->v->verify($text, 550.00)['status']);

        $r = $this->v->verify($text, 550.00, typedRef: '5876543210');
        $this->assertSame('verified', $r['status']);
        $this->assertSame('5876543210', $r['reference_number']);
    }

    public function test_the_recipient_phone_number_cannot_pass_as_a_typed_ref(): void
    {
        $text = "GCash\nJU*N D.\n+63 917 123 4567\nTotal Amount Sent 550.00\nNov 27, 2026 8:00 AM";
        $r = $this->v->verify($text, 550.00, typedRef: '9171234567');
        $this->assertNotSame('verified', $r['status']);
        $this->assertNull($r['reference_number']);
    }

    /** Real OCR.space output (isTable) of a GCash "Pay Online" receipt; ₱ read as ₽. */
    public function test_real_pay_online_receipt(): void
    {
        $text = "1:04 PM\t\" 46146.11 550\t\r\nPay Online\t\r\nIPROG INFORMATION\t\r\nTECHNOL\t\r\nPaid via GCash\t\r\n"
            . "Amount\t550.00\t\r\nTotal\t₽ 550.00\t\r\nPayment confirmed!\t\r\nPlease go back to IPROG INFORMATION\t\r\nTECHNOL.\t\r\n"
            . "Closing receipt\t5s\t\r\nDate\tNov 20, 2026 1:03 PM\t\r\nReference No.\t022177861\t\r\n• Download\tShare\t";

        $r = $this->v->verify($text, 550.00);
        $this->assertSame('verified', $r['status']);
        $this->assertSame('022177861', $r['reference_number']);
        $this->assertSame(550.0, $r['amount']);
        $this->assertSame('IPROG INFORMATION TECHNOL', $r['recipient']);
        $this->assertStringStartsWith('2026-11-20T13:03', $r['sent_at']);
    }

    /** Real OCR.space output of an "Express Send" receipt (name / number changed). */
    public function test_real_express_send_receipt_with_cut_off_am_pm(): void
    {
        $text = "11:56 AM\t\r\nExpress Send\t\r\nJU•..••N D.\t\r\n+63 917 000 1234\t\r\nSent via GCash\t\r\nAmount\t310.00\t\r\n"
            . "Total Amount Sent\t₽ 310.00\t\r\nRef No. 6043 749 717306\tNov 26, 2026 11:54\t\r\nWelcome Gift\tRedeem Now\t\r\nfor New Users!\t";

        $r = $this->v->verify($text, 310.00);
        $this->assertSame('verified', $r['status']);
        $this->assertSame('6043749717306', $r['reference_number']);
        $this->assertSame('JU•..••N D.', $r['recipient']);
        $this->assertSame('+63 917 000 1234', $r['recipient_number']);
        // AM/PM missing after the time: taken from the status-bar clock
        $this->assertStringStartsWith('2026-11-26T11:54', $r['sent_at']);
    }

    public function test_bank_transfer_fee_in_total_still_matches_the_amount(): void
    {
        // InstaPay: Total Amount Sent = amount + ₱10 fee; the amount due is "Amount"
        $text = "GCash\nBank Transfer\nAmount 550.00\nTransfer Fee 10.00\nTotal Amount Sent 560.00\nRef No. 1234 567 890123 Nov 27, 2026 9:00 AM";
        $this->assertSame('verified', $this->v->verify($text, 550.00)['status']);
    }

    public function test_amount_check_is_skipped_without_an_expected_amount(): void
    {
        $this->assertSame('verified', $this->v->verify($this->receipt('999.00'))['status']);
    }
}
