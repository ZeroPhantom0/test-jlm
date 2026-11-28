<?php

return [
    /**
     * ---------------------------------------------------------------
     * OCR Space API Key
     * ---------------------------------------------------------------
     */
    'api_key' => env('OCR_SPACE_API_KEY'),

    /**
     * ---------------------------------------------------------------
     * OCR Space API URL
     * ---------------------------------------------------------------
     */
    'api_url' => env('OCR_SPACE_API_URL', 'https://api.ocr.space/parse/image'),

    /**
     * ---------------------------------------------------------------
     * OCR Space Request Timeout (seconds, per engine attempt)
     * ---------------------------------------------------------------
     */
    'timeout' => env('OCR_SPACE_TIMEOUT', 30),

    /**
     * ---------------------------------------------------------------
     * GCash receipt verification (App\Services\GcashReceiptGuard)
     * ---------------------------------------------------------------
     * enforce               refuse payment proofs that are not a verified
     *                       GCash receipt (turn off only for local testing)
     * block_when_unavailable when OCR.space itself is down: true (default) =
     *                       refuse the payment, false = accept it flagged for
     *                       the admin to check by hand
     * recipient_number      the boarding house's GCash number; when set, the
     *                       receipt's recipient must end in the same 4 digits
     * max_age_days          receipts older than this are refused
     */
    'gcash' => [
        'enforce'                => env('GCASH_RECEIPT_ENFORCE', true),
        'block_when_unavailable' => env('GCASH_BLOCK_WHEN_OCR_DOWN', true),
        'recipient_number'       => env('GCASH_RECIPIENT_NUMBER'),
        'max_age_days'           => env('GCASH_RECEIPT_MAX_AGE_DAYS', 14),
    ],

    /**
     * ---------------------------------------------------------------
     * ID verification: read the card photo on the server with OCR.space
     * ---------------------------------------------------------------
     * When on, the text the browser read (tesseract.js) is only used if
     * OCR.space cannot be reached, so made-up text cannot pass the check.
     */
    'id_server_ocr' => env('ID_SERVER_OCR', true),
];
