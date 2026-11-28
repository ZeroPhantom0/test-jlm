<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Reads a GCash receipt from OCR.space text (isTable=true, so each label
 * shares a line with its value) and decides whether it can be accepted.
 *
 * Pulled out of the text:
 *   reference_number  "Ref No.", 8–30 letters/digits (GCash: 13 digits), normalized:
 *                     no spaces or hyphens, uppercase, OCR look-alikes fixed
 *   amount            anchored to "Total Amount Sent" / "Amount", so promo
 *                     banners and other numbers on the screenshot are ignored
 *   recipient         masked name ("JU*N D.") and number ("+63 917 ••• 4567")
 *   sent_at           the receipt's date and time
 *
 * Statuses (only 'verified' is accepted for payment):
 *   verified        a GCash receipt, Ref No. read, amount matches what is due
 *   pending_review  partly read: retake a clearer screenshot
 *   failed          not a GCash receipt, wrong amount, too old, etc.
 *
 * Pure text logic, no I/O: duplicate checks live in GcashReceiptGuard.
 */
class GcashReceiptVerifier
{
    /** Characters OCR reads in place of digits inside a number. */
    private const DIGIT_LOOKALIKES = ['O' => '0', 'o' => '0', 'D' => '0', 'I' => '1', 'l' => '1', '|' => '1', 'i' => '1', 'S' => '5', 's' => '5', 'B' => '8', 'Z' => '2'];

    private const MONTHS = 'Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|June?|July?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?';

    /** A peso amount: "₱1,250.00", "PHP 500", "P500.00" (₱ is often read as P or F). */
    private const AMOUNT = '(?:₱|PHP|Php|P|F)?\s*([0-9OoIlSB]{1,3}(?:[,\s][0-9OoIlSB]{3})*(?:\.[0-9OoIlSB]{2})?|[0-9OoIlSB]+(?:\.[0-9OoIlSB]{2})?)';

    /**
     * @return array{
     *   is_gcash: bool, reference_number: ?string, amount: ?float, amounts: float[],
     *   recipient: ?string, recipient_number: ?string, sent_at: ?string
     * }
     */
    public function parse(string $text): array
    {
        $text  = strtr($text, ["\r" => '', "\t" => ' ', '–' => '-', '—' => '-']);
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/ {2,}/', ' ', $l)), explode("\n", $text)), 'strlen'));

        [$amount, $amounts] = $this->findAmounts($lines);
        [$name, $number]    = $this->findRecipient($lines);

        return [
            'is_gcash'         => $this->looksLikeGcash($text),
            'reference_number' => $this->findReference($lines, $text),
            'amount'           => $amount,
            'amounts'          => $amounts,
            'recipient'        => $name,
            'recipient_number' => $number,
            'sent_at'          => $this->findTimestamp($text)?->toIso8601String(),
        ];
    }

    /**
     * @param  ?float   $expected  amount due; null skips the amount check
     * @param  ?string  $payee     the dorm's GCash number; null skips the recipient check
     * @return array{status: string, valid: bool, message: string, reference_number: ?string,
     *               amount: ?float, amounts: float[], recipient: ?string, recipient_number: ?string,
     *               sent_at: ?string, is_gcash: bool}
     */
    public function verify(string $text, ?float $expected = null, ?string $payee = null, int $maxAgeDays = 14, ?string $typedRef = null): array
    {
        $p = $this->parse($text);
        $typedRef = self::normalizeReference($typedRef);

        // A Ref No. the tenant typed must be the one on the receipt: the one
        // read from it, or (when OCR missed the label) found in its text
        $p['reference_mismatch'] = false;
        if ($typedRef) {
            if ($p['reference_number'] && $p['reference_number'] !== $typedRef) {
                $p['reference_mismatch'] = true;
            } elseif (! $p['reference_number'] && $this->textContainsReference($text, $typedRef)) {
                $p['reference_number'] = $typedRef;
            }
        }
        $p['typed_reference'] = $typedRef;
        $p['checks'] = $this->checks($p, $expected, $payee, $maxAgeDays);

        if (mb_strlen(preg_replace('/\s+/', '', $text)) < 10) {
            return $this->result($p, 'failed', 'We could not read any text on this image. Upload the GCash receipt screenshot itself.');
        }

        if (! $p['is_gcash']) {
            return $this->result($p, 'failed', 'This does not look like a GCash receipt. Upload the screenshot GCash shows after you send the money.');
        }

        if ($p['reference_mismatch']) {
            return $this->result($p, 'failed', "The Ref No. you entered ({$typedRef}) does not match the one on this receipt ({$p['reference_number']}).");
        }

        if (! $p['reference_number']) {
            return $this->result($p, 'pending_review', $typedRef
                ? "We could not find Ref No. {$typedRef} on this receipt. Check the number, or upload a clearer, uncropped screenshot."
                : 'We could not read the Ref No. on this receipt. Type it in, or upload a clearer, uncropped screenshot.');
        }

        if ($p['amount'] === null) {
            return $this->result($p, 'pending_review', 'We could not read the amount sent on this receipt. Upload a clearer, uncropped screenshot.');
        }

        if ($expected !== null && ! $this->amountMatches($p, $expected)) {
            return $this->result($p, 'failed', sprintf(
                'This receipt shows ₱%s, but the amount due is ₱%s. Send the exact amount, then upload that receipt.',
                number_format($p['amount'], 2), number_format($expected, 2),
            ));
        }

        if ($payee && $p['recipient_number'] && ! $this->sameLastDigits($p['recipient_number'], $payee)) {
            return $this->result($p, 'failed', 'This payment was sent to a different GCash number. Send it to the number shown on this page.');
        }

        if ($p['sent_at']) {
            $sent = Carbon::parse($p['sent_at']);
            if ($sent->isAfter(now()->addDay())) {
                return $this->result($p, 'failed', 'The date on this receipt is in the future. Upload the original GCash receipt.');
            }
            if ($sent->isBefore(now()->subDays($maxAgeDays)->startOfDay())) {
                return $this->result($p, 'failed', "This receipt is older than {$maxAgeDays} days. Upload the receipt of a new payment.");
            }
        }

        return $this->result($p, 'verified', 'GCash receipt verified.');
    }

    /**
     * Every check, pass or fail, so the tenant can see exactly what is wrong
     * (verify() stops at the first failure for its one-line message).
     * ok: true = passed, false = failed, null = could not be checked.
     *
     * @return array<int, array{key: string, label: string, ok: ?bool, detail: string}>
     */
    public function checks(array $p, ?float $expected = null, ?string $payee = null, int $maxAgeDays = 14): array
    {
        $peso = fn ($n) => '₱' . number_format((float) $n, 2);
        $checks = [];

        $checks[] = [
            'key' => 'gcash', 'label' => 'GCash receipt', 'ok' => $p['is_gcash'],
            'detail' => $p['is_gcash']
                ? 'GCash receipt layout found.'
                : 'No "GCash" / "Sent via GCash" text found. Is this a screenshot of a GCash receipt?',
        ];

        $mismatch = ! empty($p['reference_mismatch']);
        $typed = $p['typed_reference'] ?? null;
        $checks[] = [
            'key' => 'reference', 'label' => 'Ref No. on the receipt', 'ok' => $p['reference_number'] && ! $mismatch,
            'detail' => match (true) {
                $mismatch                     => "You entered {$typed}, but the receipt shows {$p['reference_number']}.",
                (bool) $p['reference_number'] => 'Ref No. ' . $p['reference_number'] . ' found on the receipt.',
                (bool) $typed                 => "Ref No. {$typed} was not found on the receipt. Check the number, or upload a clearer screenshot.",
                default                       => 'The Ref No. is missing, cut off or blurry. Type it in, or upload the full, uncropped screenshot.',
            },
        ];

        $checks[] = [
            'key' => 'amount_read', 'label' => 'Amount sent', 'ok' => $p['amount'] !== null,
            'detail' => $p['amount'] !== null
                ? $peso($p['amount']) . ' read from "Total Amount Sent".'
                : 'The "Total Amount Sent" line could not be read.',
        ];

        if ($expected !== null) {
            $match = $p['amount'] !== null && $this->amountMatches($p, $expected);
            $checks[] = [
                'key' => 'amount_match', 'label' => 'Amount matches ' . $peso($expected), 'ok' => $p['amount'] === null ? null : $match,
                'detail' => $p['amount'] === null
                    ? 'Could not compare: the amount was not read.'
                    : ($match ? 'Exact amount due.' : 'Receipt shows ' . $peso($p['amount']) . ', amount due is ' . $peso($expected) . '.'),
            ];
        }

        if ($payee) {
            $same = $p['recipient_number'] ? $this->sameLastDigits($p['recipient_number'], $payee) : null;
            $checks[] = [
                'key' => 'recipient', 'label' => 'Sent to our GCash number', 'ok' => $same,
                'detail' => $same === null
                    ? 'The recipient number could not be read.'
                    : ($same ? 'Recipient matches.' : 'Sent to ' . $p['recipient_number'] . ', a different number.'),
            ];
        }

        $dateOk = null;
        $dateDetail = 'The date could not be read.';
        if ($p['sent_at']) {
            $sent = Carbon::parse($p['sent_at']);
            $label = $sent->format('M j, Y g:i A');
            if ($sent->isAfter(now()->addDay())) {
                [$dateOk, $dateDetail] = [false, "Dated {$label}, which is in the future."];
            } elseif ($sent->isBefore(now()->subDays($maxAgeDays)->startOfDay())) {
                [$dateOk, $dateDetail] = [false, "Dated {$label}, older than {$maxAgeDays} days."];
            } else {
                [$dateOk, $dateDetail] = [true, "Dated {$label}."];
            }
        }
        $checks[] = ['key' => 'date', 'label' => "Paid within {$maxAgeDays} days", 'ok' => $dateOk, 'detail' => $dateDetail];

        return $checks;
    }

    /** Does any amount read from the receipt equal the amount due (to the centavo)? */
    public function amountMatches(array $parsed, float $expected): bool
    {
        foreach ($parsed['amounts'] ?? [] as $amount) {
            if (abs($amount - $expected) < 0.01) {
                return true;
            }
        }
        return false;
    }

    // ───────────────────────── Fields ─────────────────────────

    private function looksLikeGcash(string $text): bool
    {
        $upper = strtoupper($text);
        $letters = preg_replace('/[^A-Z]/', '', $upper);

        // "GCash" is printed on every receipt ("Sent via GCash", logo text);
        // OCR sometimes reads it as "GCASH", "G CASH" or "GCas h".
        if (str_contains($letters, 'GCASH') || str_contains($letters, 'GXCHANGE')) {
            return true;
        }

        // Logo not read: the receipt layout itself (both labels together)
        return str_contains($letters, 'TOTALAMOUNTSENT') && preg_match('/REF(?:ERENCE)?\.?\s*(?:NO|#)/', $upper);
    }

    private function findReference(array $lines, string $text): ?string
    {
        $label = '/\bRef(?:erence)?\s*\.?\s*(?:No|Number|Num|#)\s*\.?\s*[:#]?\s*(.*)$/i';

        foreach ($lines as $i => $line) {
            if (! preg_match($label, $line, $m)) {
                continue;
            }
            // Value on the same line, else on the next one
            foreach ([$m[1], $lines[$i + 1] ?? ''] as $candidate) {
                if ($ref = $this->referenceAt($candidate)) {
                    return $ref;
                }
            }
        }

        // Label not read: a lone 13-digit number grouped like a GCash ref (4-3-6)
        if (preg_match('/(?<![\d.,])(\d{4}\s?\d{3}\s?\d{6})(?![\d.,])/', $text, $m)) {
            return preg_replace('/\s/', '', $m[1]);
        }

        return null;
    }

    /**
     * The Ref No. at the start of $value, normalized (no spaces / hyphens,
     * uppercase), 8–30 letters and digits:
     *   "1234 567 890123 Nov 15, 2026"  → 1234567890123  (GCash, 13 digits)
     *   "123 456 789"                   → 123456789      (GCash Pay Online, 9)
     *   "IP20261127-ABC1234567"         → IP20261127ABC1234567 (InstaPay / QR Ph)
     * Tokens are taken while they contain a digit, so the date ("Nov") ends
     * it; a purely numeric run gets OCR look-alikes fixed (O→0, S→5, …).
     */
    private function referenceAt(string $value): ?string
    {
        $tokens = preg_split('/\s+/', trim(ltrim($value, " \t:#.")), -1, PREG_SPLIT_NO_EMPTY);

        $candidates = [];
        $joined = '';
        foreach ($tokens as $token) {
            if (! preg_match('/^[A-Za-z0-9|\-]+$/', $token) || ! preg_match('/\d/', $token)) {
                break;
            }
            $compact = str_replace('-', '', $token);
            // Mostly digits: fix look-alikes; a code like "ABC123" is left as is
            $real = preg_match_all('/\d/', $compact);
            if ($real >= strlen($compact) - 1) {
                $compact = strtr($compact, self::DIGIT_LOOKALIKES);
            }
            $joined .= strtoupper($compact);
            if (strlen($joined) > self::REF_MAX) {
                break;
            }
            $candidates[] = $joined;
        }

        $valid = array_values(array_filter($candidates, fn ($c) => self::isReferenceShape($c)));
        if (! $valid) {
            return null;
        }

        // GCash's standard 13-digit ref wins (a date may follow it on the line)
        foreach ($valid as $c) {
            if (preg_match('/^\d{13}$/', $c)) {
                return $c;
            }
        }
        // Otherwise the whole run (a date / time after it already stopped it:
        // "Nov", "11/15/2026" and "10:30" are not ref tokens)
        return end($valid);
    }

    public const REF_MIN = 8;
    public const REF_MAX = 30;

    /** "1234 567-890123" → "1234567890123": no spaces or hyphens, uppercase. */
    public static function normalizeReference(?string $ref): ?string
    {
        $clean = preg_replace('/[\s\-]+/', '', strtoupper((string) $ref));
        return $clean !== '' ? $clean : null;
    }

    /** 8–30 letters and digits, with at least one digit. */
    public static function isReferenceShape(string $ref): bool
    {
        return strlen($ref) >= self::REF_MIN && strlen($ref) <= self::REF_MAX
            && preg_match('/^[A-Z0-9]+$/', $ref) && preg_match('/\d/', $ref);
    }

    /**
     * Is $ref printed on the receipt as a whole number (spaces / hyphens
     * allowed between its characters)? Phone numbers are never accepted,
     * so the recipient's mobile number cannot pass as a Ref No.
     */
    private function textContainsReference(string $text, string $ref): bool
    {
        if (! self::isReferenceShape($ref) || preg_match('/^(?:09\d{9}|639\d{9}|9\d{9})$/', $ref)) {
            return false;
        }

        $upper = strtoupper($text);
        $chars = array_map(fn ($ch) => ctype_digit($ch) ? '[' . $ch . $this->lookalikesOf($ch) . ']' : preg_quote($ch, '/'), str_split($ref));
        $pattern = '/(?<![A-Z0-9])' . implode('[\s\-]?', $chars) . '(?![A-Z0-9])/';

        return (bool) preg_match($pattern, $upper);
    }

    /** Upper-case look-alikes OCR reads for digit $d ("0" → "OD"). */
    private function lookalikesOf(string $d): string
    {
        $out = '';
        foreach (self::DIGIT_LOOKALIKES as $char => $digit) {
            if ($digit === $d && ctype_upper($char)) {
                $out .= $char;
            }
        }
        return preg_quote($out . ($d === '1' ? '|L' : ''), '/');
    }

    /**
     * @return array{0: ?float, 1: float[]} the headline amount + every labelled amount
     *   "Total Amount Sent" wins over "Amount"; unlabelled numbers are ignored.
     */
    private function findAmounts(array $lines): array
    {
        $labels = [
            'total'  => '/^(?:Total\s+Amount\s+Sent|Total\s+Amount|Amount\s+Sent|Total)\b\s*[:\-]?\s*(.*)$/i',
            'amount' => '/^Amount\b(?!\s+(?:Due|to\s+Pay))\s*[:\-]?\s*(.*)$/i',
        ];

        $found = ['total' => [], 'amount' => []];
        foreach ($lines as $i => $line) {
            foreach ($labels as $kind => $pattern) {
                if (! preg_match($pattern, $line, $m)) {
                    continue;
                }
                $value = $this->money($m[1]) ?? $this->money($lines[$i + 1] ?? '', anchored: true);
                if ($value !== null) {
                    $found[$kind][] = $value;
                }
                break; // "Total Amount Sent" also starts like "Total": count it once
            }
        }

        $all = array_values(array_unique(array_merge($found['total'], $found['amount']), SORT_REGULAR));
        $headline = $found['total'][0] ?? $found['amount'][0] ?? null;

        return [$headline, $all];
    }

    /** First peso amount in $value; $anchored = it must start the string. */
    private function money(string $value, bool $anchored = false): ?float
    {
        $pattern = '/' . ($anchored ? '^' : '(?<![A-Za-z0-9])') . self::AMOUNT . '(?![\dA-Za-z])/u';
        if (! preg_match_all($pattern, trim($value), $matches)) {
            return null;
        }
        foreach ($matches[1] as $candidate) {
            $compact = preg_replace('/[,\s]/', '', $candidate);
            $raw = strtr($compact, self::DIGIT_LOOKALIKES);
            // Mostly real digits: a word like "Bo" is never "fixed" into 80
            $real = preg_match_all('/\d/', $compact);
            if (! preg_match('/^\d+(\.\d{2})?$/', $raw) || $real < max(1, strlen(str_replace('.', '', $compact)) - 1)) {
                continue;
            }
            $amount = (float) $raw;
            if ($amount > 0 && $amount < 1_000_000) {
                return round($amount, 2);
            }
        }
        return null;
    }

    /** @return array{0: ?string, 1: ?string} masked name + masked mobile number */
    private function findRecipient(array $lines): array
    {
        $number = null;
        $name = null;

        foreach ($lines as $i => $line) {
            if (! $number && preg_match('/(?:\+?63|0)\s?9\d{2}[\s\-]?[\d*•xX]{3}[\s\-]?[\d*•xX]{4}/u', $line, $m)) {
                $number = preg_replace('/\s+/', ' ', trim($m[0]));
                // The masked name usually sits right above the number
                $above = $lines[$i - 1] ?? '';
                if (preg_match('/^[A-Z][A-Z*•.\s]{1,40}$/u', $above) && preg_match('/[*•]/u', $above)) {
                    $name = $above;
                }
            }
            // "Sent to: JUAN D." / "To JUAN D." (not "Total …": whole word only)
            if (! $name && preg_match('/^(?:Sent\s+to|To|Recipient|Paid\s+to|Merchant)\b\s*[:\-]?\s*(\S.{1,40})$/i', $line, $m)
                && ! preg_match('/\d[\d,]*\.\d{2}/', $m[1])) {
                $name = trim($m[1]);
            }
        }

        // Pay Online / Pay Bills / QR: the merchant is printed under the
        // heading, sometimes over two lines ("IPROG INFORMATION" / "TECHNOL")
        if (! $name) {
            foreach ($lines as $i => $line) {
                if (! preg_match('/^(?:Pay\s+Online|Pay\s+Bills|Pay\s+QR|QR\s+Payment|Payment)\s*$/i', preg_replace('/^[^A-Za-z]+/', '', $line))) {
                    continue;
                }
                $parts = [];
                foreach (array_slice($lines, $i + 1, 2) as $next) {
                    if (preg_match('/via\s+GCash|^Amount\b|^Total\b|\d[\d,]*\.\d{2}/i', $next)) {
                        break;
                    }
                    $parts[] = $next;
                }
                if ($parts) {
                    $name = mb_substr(implode(' ', $parts), 0, 60);
                }
                break;
            }
        }

        return [$name, $number];
    }

    private function findTimestamp(string $text): ?Carbon
    {
        $pattern = '/\b(' . self::MONTHS . ')\.?\s+(\d{1,2}),?\s+(\d{4})(?:[\s,]+(\d{1,2}):(\d{2})\s*([AP]\.?M\.?)?)?/i';
        if (! preg_match($pattern, $text, $m)) {
            return null;
        }
        try {
            $time = '';
            if (isset($m[4]) && $m[4] !== '') {
                $meridiem = str_replace('.', '', $m[6] ?? '');
                // "Aug 08, 2026 3:54" (AM/PM cut off): take it from the phone's
                // status-bar clock ("3:56 PM") when that shows a close time
                if ($meridiem === '' && (int) $m[4] <= 12
                    && preg_match('/\b(\d{1,2}):\d{2}\s*([AP])\.?M\b/i', $text, $clock)
                    && abs((int) $clock[1] % 12 - (int) $m[4] % 12) <= 1) {
                    $meridiem = strtoupper($clock[2]) . 'M';
                }
                $time = " {$m[4]}:{$m[5]} {$meridiem}";
            }
            return Carbon::parse("{$m[1]} {$m[2]} {$m[3]}{$time}", config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function sameLastDigits(string $a, string $b): bool
    {
        $a = preg_replace('/\D/', '', $a);
        $b = preg_replace('/\D/', '', $b);
        return strlen($a) >= 4 && strlen($b) >= 4 && substr($a, -4) === substr($b, -4);
    }

    private function result(array $parsed, string $status, string $message): array
    {
        return [
            'status'  => $status,
            'valid'   => $status === 'verified',
            'message' => $message,
        ] + $parsed;
    }
}
