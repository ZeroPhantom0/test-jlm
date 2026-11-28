<?php

namespace App\Services;

/**
 * Checks the text read off a Philippine ID and, for the National ID, the
 * PhilSys QR payload. The text comes from OCR.space on the server (see
 * IdVerificationController); the browser's own tesseract.js text is only a
 * fallback for when OCR.space cannot be reached.
 *
 * For each ID type it looks for:
 *   • an ID number in that ID's official format, and
 *   • the issuer's printed keywords (e.g. "SOCIAL SECURITY SYSTEM").
 * Both found → 'verified'; one found → 'pending_review'; none → 'failed'.
 * If the tenant's own name is known and is not on the card, 'verified' drops
 * to 'pending_review', so one person cannot pass with someone else's ID.
 * Student and voter's IDs have no single national format, so they need the
 * school / COMELEC wording, a number AND the tenant's name.
 * Only 'verified' IDs are accepted by onboarding; the other statuses tell
 * the tenant what to fix before retrying.
 *
 * Limits: 'verified' means "the card reads correctly", not "proven
 * genuine" (a good photo of someone else's card still needs the name
 * check). In the browser-text fallback a determined user could send
 * made-up text. The PhilSys QR signature is not checked.
 */
class PhilippineIdVerifier
{
    public const ID_TYPES = [
        'passport', 'drivers-license', 'national-id', 'sss', 'philhealth',
        'umid', 'postal-id', 'student-id', 'voter-id',
    ];

    /** Characters that OCR commonly reads in place of digits. */
    private const DIGIT_LOOKALIKES = ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', '|' => '1', 'S' => '5', 'B' => '8', 'Z' => '2', 'G' => '6'];
    /** And the other way round, for the letter parts of an ID number. */
    private const LETTER_LOOKALIKES = ['0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B', '2' => 'Z', '6' => 'G'];

    /**
     * Per ID type:
     *   segments — shape of the number: [kind, min, max, separator after]
     *              kind 'D' = digits, 'A' = letters; the separator is the
     *              one the official format prints (OCR may drop it)
     *   format   — the official format the rebuilt number must match
     *   keywords — printed text proving the issuer; any one is enough
     */
    private const RULES = [
        'passport' => [
            'segments' => [['A', 1, 2, ''], ['D', 7, 7, ''], ['A', 0, 1, '']],
            'format'   => '/^[A-Z]{1,2}\d{7}[A-Z]?$/',
            'keywords' => ['REPUBLIC OF THE PHILIPPINES', 'REPUBLIKA NG PILIPINAS', 'PASAPORTE', 'PASSPORT'],
        ],
        'drivers-license' => [
            'segments' => [['A', 1, 1, ''], ['D', 2, 2, '-'], ['D', 2, 2, '-'], ['D', 6, 6, '']],
            'format'   => '/^[A-Z]\d{2}-\d{2}-\d{6}$/',
            'keywords' => ['LAND TRANSPORTATION OFFICE', 'DRIVERS LICENSE', 'DEPARTMENT OF TRANSPORTATION'],
        ],
        'national-id' => [
            'segments' => [['D', 4, 4, '-'], ['D', 4, 4, '-'], ['D', 4, 4, '-'], ['D', 4, 4, '']],
            'format'   => '/^\d{4}-\d{4}-\d{4}-\d{4}$/',
            'keywords' => ['REPUBLIKA NG PILIPINAS', 'PAMBANSANG PAGKAKAKILANLAN', 'PHILIPPINE IDENTIFICATION CARD', 'PHILSYS'],
        ],
        'sss' => [
            'segments' => [['D', 2, 2, '-'], ['D', 7, 7, '-'], ['D', 1, 1, '']],
            'format'   => '/^\d{2}-\d{7}-\d$/',
            'keywords' => ['SOCIAL SECURITY SYSTEM'],
        ],
        'philhealth' => [
            'segments' => [['D', 2, 2, '-'], ['D', 9, 9, '-'], ['D', 1, 1, '']],
            'format'   => '/^\d{2}-\d{9}-\d$/',
            'keywords' => ['PHILHEALTH', 'PHILIPPINE HEALTH INSURANCE'],
        ],
        'umid' => [
            'segments' => [['D', 4, 4, '-'], ['D', 7, 7, '-'], ['D', 1, 1, '']],
            'format'   => '/^\d{4}-\d{7}-\d$/',
            'keywords' => ['UNIFIED MULTI-PURPOSE ID', 'UNIFIED MULTI PURPOSE', 'COMMON REFERENCE NUMBER'],
        ],
        'postal-id' => [
            'segments' => [['A', 3, 3, ''], ['D', 12, 12, ''], ['A', 0, 1, '']],
            'format'   => '/^[A-Z]{3}\d{12}[A-Z]?$/',
            'keywords' => ['POSTAL IDENTITY CARD', 'PHLPOST', 'PHILPOST', 'PHILIPPINE POSTAL', 'POSTAL ID'],
        ],
    ];

    /** Lines that start with one of these name the field on the next line. */
    private const NAME_LABELS = [
        'surname'    => ['SURNAME', 'LAST NAME', 'APELYIDO'],
        'given'      => ['GIVEN NAME', 'FIRST NAME', 'MGA PANGALAN', 'PANGALAN'],
        'middle'     => ['MIDDLE NAME', 'GITNANG APELYIDO'],
        'full'       => ['NAME', 'PANGALAN'],
    ];

    /**
     * @return array{valid: bool, status: 'verified'|'pending_review'|'failed', extracted_id_number: ?string, extracted_name: ?string, message: string}
     */
    public function verify(string $idType, string $rawText, ?string $qrData = null, ?string $expectedName = null): array
    {
        $text  = $this->normalize($rawText);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
        $qr    = $idType === 'national-id' ? $this->parsePhilSysQr($qrData) : null;

        if (mb_strlen(preg_replace('/\s+/', '', $text)) < 15 && ! $qr) {
            return $this->result('failed', null, null,
                'We could not read any text on the ID. Retake the photo in good light, with the card filling the frame.');
        }

        // A card that is clearly another kind of ID is refused, whatever
        // else it shows (e.g. a National ID scanned as a "Student ID")
        $looksLike = $this->detectOtherType($idType, $text);
        if ($looksLike) {
            return $this->result('failed', null, null,
                'This card looks like your ' . $this->label($looksLike) . ', but the ID type you chose is '
                . $this->label($idType) . '. Change the ID type, or scan your ' . $this->label($idType) . '.');
        }

        if (in_array($idType, ['student-id', 'voter-id'], true)) {
            return $this->checkFreeFormId($idType, $text, $lines, $expectedName);
        }

        $rule = self::RULES[$idType];

        // ID number: printed one, or from the machine-readable zone / QR
        $number = $this->findIdNumber($text, $rule);
        $name   = null;
        $strong = false; // a self-checking source (MRZ check digit, QR) confirmed it

        if ($idType === 'passport' && ($mrz = $this->parsePassportMrz($text))) {
            $number = $mrz['number'];
            $name   = $mrz['name'];
            $strong = true;
        }

        if ($qr) {
            if ($number && $number !== $qr['number']) {
                return $this->result('pending_review', $qr['number'], $qr['name'],
                    'The number printed on the card does not match its QR code. Retake the photo, or scan the QR code again.');
            }
            $number = $qr['number'];
            $name   = $qr['name'];
            $strong = true;
        }

        $name ??= $this->findName($lines, $rule['keywords']);

        $hasKeyword = $strong || $this->containsAny($text, $rule['keywords'])
            || ($idType === 'passport' && str_contains($text, 'P<PHL'));

        if ($number && $hasKeyword) {
            if ($expectedName && ! $this->nameMatches($expectedName, $text . ' ' . $name)) {
                return $this->result('pending_review', $number, $name,
                    'Your ID was read, but the name on it does not match the name you entered in Personal Information. Use your own ID, or go back and correct your name.');
            }
            return $this->result('verified', $number, $name, 'Your ID was verified.');
        }

        if ($number || $hasKeyword) {
            $missing = $number ? 'issuer markings' : 'ID number';
            return $this->result('pending_review', $number, $name,
                "We could not read the {$missing} clearly. Retake the photo closer, in good light and without glare.");
        }

        return $this->result('failed', null, $name,
            'This does not look like a ' . $this->label($idType) . '. Check the ID type you picked, or retake the photo.');
    }

    // ───────────────────────── Wrong ID type ─────────────────────────

    /**
     * Wording only one kind of ID carries. "REPUBLIC OF THE PHILIPPINES" is
     * on almost every government ID, so it is not here. UMID is listed
     * before SSS because a UMID card also says "SOCIAL SECURITY SYSTEM".
     */
    private const SIGNATURES = [
        'umid'            => ['UNIFIED MULTI-PURPOSE ID', 'UNIFIED MULTI PURPOSE'],
        'national-id'     => ['PAMBANSANG PAGKAKAKILANLAN', 'PHILIPPINE IDENTIFICATION CARD', 'PHILSYS'],
        'drivers-license' => ['LAND TRANSPORTATION OFFICE', 'DRIVERS LICENSE'],
        'passport'        => ['PASAPORTE', 'P<PHL'],
        'philhealth'      => ['PHILIPPINE HEALTH INSURANCE', 'PHILHEALTH'],
        'sss'             => ['SOCIAL SECURITY SYSTEM'],
        'postal-id'       => ['POSTAL IDENTITY CARD', 'PHLPOST'],
        'voter-id'        => ['COMMISSION ON ELECTIONS', 'COMELEC'],
    ];

    /** The other ID type this card clearly is, or null if it may be $idType. */
    private function detectOtherType(string $idType, string $text): ?string
    {
        $found = [];
        foreach (self::SIGNATURES as $type => $signature) {
            $hit = $type === 'passport'
                ? str_contains($text, 'P<PHL') || $this->containsAny($text, ['PASAPORTE'], strict: true)
                : $this->containsAny($text, $signature, strict: true);
            if ($hit) {
                $found[] = $type;
            }
        }

        // A UMID card also says "SOCIAL SECURITY SYSTEM": it is a UMID
        if (in_array('umid', $found, true)) {
            $found = array_values(array_diff($found, ['sss']));
        }

        if (! $found || in_array($idType, $found, true)) {
            return null;
        }
        return $found[0];
    }

    // ───────────────────────── ID number ─────────────────────────

    /** Find a number shaped like $rule['segments'], repairing OCR look-alikes. */
    private function findIdNumber(string $text, array $rule): ?string
    {
        $digit  = '[0-9' . preg_quote(implode('', array_keys(self::DIGIT_LOOKALIKES)), '/') . ']';
        $letter = '[A-Z' . implode('', array_keys(self::LETTER_LOOKALIKES)) . ']';
        $sep    = '[\s\-–—.]{0,2}';

        $parts = [];
        foreach ($rule['segments'] as [$kind, $min, $max]) {
            $parts[] = '(' . ($kind === 'D' ? $digit : $letter) . "{{$min},{$max}})";
        }
        $pattern = '/(?<![A-Z0-9])' . implode($sep, $parts) . '(?![A-Z0-9])/';

        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        foreach ($matches as $m) {
            $rebuilt = '';
            $realDigits = 0;
            $digitCount = 0;
            $hasRealLetter = false;

            foreach ($rule['segments'] as $i => [$kind, , , $after]) {
                $raw = $m[$i + 1];
                if ($kind === 'D') {
                    $realDigits += preg_match_all('/\d/', $raw);
                    $digitCount += strlen($raw);
                    $raw = strtr($raw, self::DIGIT_LOOKALIKES);
                } else {
                    $hasRealLetter = $hasRealLetter || preg_match('/[A-Z]/', $raw);
                    $raw = strtr($raw, self::LETTER_LOOKALIKES);
                }
                $rebuilt .= $raw . ($raw !== '' ? $after : '');
            }

            // Mostly real digits, and letter parts not made only of digits,
            // so plain words ("SOLIDS") are not mistaken for numbers
            $needsLetter = $rule['segments'][0][0] === 'A';
            if ($realDigits < $digitCount * 0.7 || ($needsLetter && ! $hasRealLetter)) {
                continue;
            }

            if (preg_match($rule['format'], $rebuilt)) {
                return $rebuilt;
            }
        }

        return null;
    }

    /**
     * Passport machine-readable zone (ICAO 9303, TD3):
     *   line 1: P<PHLSURNAME<<GIVEN<NAMES<<<<<<
     *   line 2: P1234567A<PHL... — number (9), check digit, nationality
     * The check digit proves the number was read correctly.
     */
    private function parsePassportMrz(string $text): ?array
    {
        $compact = str_replace([' ', '«'], ['', '<<'], $text);

        if (! preg_match('/([A-Z0-9<]{9})(\d)PHL\d{6}/', $compact, $m)) {
            return null;
        }
        if ($this->mrzCheckDigit($m[1]) !== (int) $m[2]) {
            return null;
        }

        $number = rtrim($m[1], '<');
        if (! preg_match(self::RULES['passport']['format'], $number)) {
            return null;
        }

        $name = null;
        if (preg_match('/P<PHL([A-Z<]{3,})/', $compact, $n)) {
            [$surname, $given] = array_pad(explode('<<', trim($n[1], '<'), 2), 2, '');
            $name = trim(str_replace('<', ' ', $given) . ' ' . str_replace('<', ' ', $surname));
            $name = preg_replace('/\s+/', ' ', $name) ?: null;
        }

        return ['number' => $number, 'name' => $name];
    }

    private function mrzCheckDigit(string $field): int
    {
        $weights = [7, 3, 1];
        $sum = 0;
        foreach (str_split($field) as $i => $ch) {
            $value = match (true) {
                ctype_digit($ch) => (int) $ch,
                ctype_alpha($ch) => ord($ch) - 55, // A = 10
                default          => 0,             // '<'
            };
            $sum += $value * $weights[$i % 3];
        }
        return $sum % 10;
    }

    /**
     * PhilSys QR (PhilID card back / ePhilID front). Its JSON looks like
     *   {"Issuer":"PSA","subject":{"fName":..,"mName":..,"lName":..,"PCN":"1234-5678-9012-3456",..},"alg":"EDDSA","signature":".."}
     * Older and newer releases vary in casing, so keys are matched loosely.
     */
    private function parsePhilSysQr(?string $qrData): ?array
    {
        $qrData = trim((string) $qrData);
        if ($qrData === '') {
            return null;
        }

        $json = json_decode($qrData, true);
        $subject = [];
        if (is_array($json)) {
            $json = array_change_key_case($json, CASE_LOWER);
            $subject = array_change_key_case(is_array($json['subject'] ?? null) ? $json['subject'] : $json, CASE_LOWER);
        }

        $pcn = $subject['pcn'] ?? null;
        if (! $pcn && preg_match('/\b\d{4}-?\d{4}-?\d{4}-?\d{4}\b/', $qrData, $m)) {
            $pcn = $m[0];
        }

        $digits = preg_replace('/\D/', '', (string) $pcn);
        if (strlen($digits) !== 16) {
            return null;
        }

        $name = trim(implode(' ', array_filter([
            $subject['fname'] ?? null,
            $subject['mname'] ?? null,
            $subject['lname'] ?? null,
            $subject['suffix'] ?? null,
        ])));

        return [
            'number' => implode('-', str_split($digits, 4)),
            'name'   => $name !== '' ? mb_strtoupper($name) : null,
        ];
    }

    // ───────────────────────── Student / voter's ID ─────────────────────────

    private function checkFreeFormId(string $idType, string $text, array $lines, ?string $expectedName): array
    {
        // Words a school prints on its IDs (English and Filipino)
        $keywords = $idType === 'voter-id'
            ? ['COMMISSION ON ELECTIONS', 'COMELEC', 'VOTER']
            : ['STUDENT', 'UNIVERSITY', 'COLLEGE', 'SCHOOL', 'INSTITUTE', 'ACADEMY', 'ACADEMIC',
               'POLYTECHNIC', 'SEMINARY', 'CAMPUS', 'COURSE', 'LEARNER', 'COLEGIO', 'UNIBERSIDAD',
               'PAMANTASAN', 'KOLEHIYO', 'PAARALAN', 'SCHOOL YEAR'];

        // Voter's ID numbers (VIN) and student numbers vary: any token with 6+ digits
        $number = null;
        preg_match_all('/[A-Z0-9][A-Z0-9\-]{4,28}[A-Z0-9]/', $text, $tokens);
        foreach ($tokens[0] as $token) {
            if (preg_match_all('/\d/', $token) >= 6) {
                $number = $token;
                break;
            }
        }

        // No national format to check, so all three must be on the card: the
        // school / COMELEC wording, a number, and the tenant's own name.
        // Without the wording, any card with a name and a number (company ID,
        // gym card…) would pass. Government IDs are refused earlier.
        $name       = $this->findName($lines, $keywords);
        $hasKeyword = $this->containsAny($text, $keywords);
        $nameOk     = $expectedName && $this->nameMatches($expectedName, $text);
        if ($nameOk) {
            $name ??= mb_strtoupper($expectedName);
        }

        if ($hasKeyword && $number && $nameOk) {
            return $this->result('verified', $number, $name, 'Your ID was verified.');
        }

        $missing = array_keys(array_filter([
            ($idType === 'voter-id' ? 'the COMELEC markings' : 'the school name') => ! $hasKeyword,
            'the ID number'                                                     => ! $number,
            'your name (as entered in Personal Information)'                    => ! $nameOk,
        ]));

        if (count($missing) === 3) {
            return $this->result('failed', null, null,
                'We could not read this ' . $this->label($idType) . '. Retake the photo, closer and in good light.');
        }

        $tip = ! $hasKeyword && $idType === 'student-id'
            ? ' Make sure the school name (e.g. "… College" or "… University") is clearly visible, or use a government ID.'
            : ' Retake the photo closer and without glare, or use a government ID.';

        return $this->result('pending_review', $number, $name,
            'We could not find ' . implode(' or ', $missing) . ' on this ' . $this->label($idType) . '.' . $tip);
    }

    // ───────────────────────── Names ─────────────────────────

    /** Best-effort name: the line under a name label, else a name-shaped line. */
    private function findName(array $lines, array $skip): ?string
    {
        $parts = [];
        foreach ($lines as $i => $line) {
            foreach (self::NAME_LABELS as $field => $labels) {
                if (isset($parts[$field])) {
                    continue;
                }
                foreach ($labels as $label) {
                    if (preg_match('/^' . preg_quote($label, '/') . '\b/', $line)) {
                        $value = $this->nameValue($lines[$i + 1] ?? '');
                        if ($value) {
                            $parts[$field] = $value;
                        }
                        continue 3;
                    }
                }
            }
        }

        if (isset($parts['surname']) || isset($parts['given'])) {
            return trim(implode(' ', array_filter([$parts['given'] ?? null, $parts['middle'] ?? null, $parts['surname'] ?? null])));
        }
        if (isset($parts['full'])) {
            return $parts['full'];
        }

        // Driver's license style: "DELA CRUZ, JUAN PEDRO"
        foreach ($lines as $line) {
            if ($this->containsAny($line, $skip)) {
                continue;
            }
            if (preg_match('/^[A-Z][A-Z .\'-]{1,30},\s*[A-Z][A-Z .\'-]{1,40}$/', $line)) {
                return $line;
            }
        }

        return null;
    }

    private function nameValue(string $line): ?string
    {
        $line = trim(preg_replace('/[^A-Z ,.\'Ñ-]/u', '', $line));
        $letters = preg_replace('/[^A-ZÑ]/u', '', $line);
        return mb_strlen($letters) >= 2 && mb_strlen($line) <= 60 ? $line : null;
    }

    /**
     * True when the card shows the expected name: at least two of its words
     * (or the only one), allowing one OCR slip in words of 5+ letters.
     */
    private function nameMatches(string $expected, string $haystack): bool
    {
        $words = array_values(array_filter(
            preg_split('/[^A-ZÑ]+/u', $this->normalize($expected)),
            fn ($w) => mb_strlen($w) >= 2,
        ));
        if (! $words) {
            return true;
        }

        $cardWords = preg_split('/[^A-ZÑ]+/u', $this->normalize($haystack), -1, PREG_SPLIT_NO_EMPTY);
        $found = 0;
        foreach (array_unique($words) as $word) {
            foreach ($cardWords as $cardWord) {
                $tolerance = mb_strlen($word) >= 5 ? 1 : 0;
                if ($cardWord === $word || ($tolerance && levenshtein($cardWord, $word) <= $tolerance)) {
                    $found++;
                    break;
                }
            }
        }

        return $found >= min(2, count($words));
    }

    // ───────────────────────── Helpers ─────────────────────────

    /** Uppercase, plain quotes/dashes, Ñ kept, one space between words per line. */
    private function normalize(string $text): string
    {
        $text = mb_strtoupper($text, 'UTF-8');
        $text = strtr($text, ['’' => "'", '‘' => "'", '–' => '-', '—' => '-', "\r" => '']);
        return preg_replace('/[ \t]+/', ' ', $text);
    }

    /**
     * Keyword search that tolerates OCR slips: compares letters only, and
     * allows about one wrong letter in six (one in ten when $strict).
     */
    private function containsAny(string $text, array $keywords, bool $strict = false): bool
    {
        $letters = preg_replace('/[^A-Z]/', '', $text);

        foreach ($keywords as $keyword) {
            $needle = preg_replace('/[^A-Z]/', '', $keyword);
            if ($needle === '') {
                continue;
            }
            if (str_contains($letters, $needle)) {
                return true;
            }

            // Short words must match exactly: with sideways-read text there is
            // a lot of OCR noise, and "VOTER" one letter off is too easy to hit
            $len = strlen($needle);
            $allowed = $len < 8 ? 0 : intdiv($len, $strict ? 10 : 6);
            if ($allowed === 0 || strlen($letters) < $len) {
                continue;
            }
            for ($i = 0, $end = strlen($letters) - $len; $i <= $end; $i++) {
                if (levenshtein(substr($letters, $i, $len), $needle) <= $allowed) {
                    return true;
                }
            }
        }

        return false;
    }

    private function label(string $idType): string
    {
        return match ($idType) {
            'passport'        => 'Philippine passport',
            'drivers-license' => "driver's license",
            'national-id'     => 'National ID',
            'sss'             => 'SSS ID',
            'philhealth'      => 'PhilHealth ID',
            'umid'            => 'UMID',
            'postal-id'       => 'Postal ID',
            'student-id'      => 'student ID',
            'voter-id'        => "voter's ID",
            default           => 'valid ID',
        };
    }

    private function result(string $status, ?string $number, ?string $name, string $message): array
    {
        return [
            'valid'               => $status === 'verified',
            'status'              => $status,
            'extracted_id_number' => $number,
            'extracted_name'      => $name ? mb_convert_case($name, MB_CASE_TITLE, 'UTF-8') : null,
            'message'             => $message,
        ];
    }
}
