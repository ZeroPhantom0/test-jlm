<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin OCR.space client shared by the GCash receipt and ID checks.
 *
 * Always sends the accuracy settings that matter for phone photos:
 *   OCREngine=2        best on mixed fonts, digits, textured ID backgrounds
 *   scale=true         upscales small / blurry text (API default is false)
 *   detectOrientation  turns sideways photos upright
 *   isTable            (receipts) keeps "Ref No." and its value on one line
 *
 * The free plan rejects files over 1 MB, so bigger images are shrunk with
 * GD first (the browser already compresses, this is the safety net).
 */
class OcrSpaceClient
{
    private const MAX_BYTES = 950 * 1024;
    private const MAX_EDGE  = 1600;

    /** True when an API key is configured. */
    public function configured(): bool
    {
        return (bool) $this->apiKey();
    }

    /**
     * Read the text in an image. Returns null when OCR.space could not be
     * reached or failed (not the same as "read fine, found nothing" = '').
     *
     * @param  array{table?: bool, engines?: string[], timeout?: int}  $options
     */
    public function read(string $bytes, string $name = 'image.jpg', array $options = []): ?string
    {
        if (! $this->configured()) {
            Log::error('[OcrSpace] OCR_SPACE_API_KEY is missing.');
            return null;
        }

        [$bytes, $name] = $this->prepare($bytes, $name);
        if ($bytes === null) {
            return null;
        }

        $table = (bool) ($options['table'] ?? false);
        $text  = null;

        $timeout = (int) ($options['timeout'] ?? config('ocr-space.timeout', 30));

        // Engine 2 first; engine 1 as a second opinion if 2 errors or reads nothing
        foreach ($options['engines'] ?? ['2', '1'] as $engine) {
            $result = $this->call($bytes, $name, $engine, $table, $timeout);
            if ($result !== null && trim($result) !== '') {
                return $result;
            }
            $text ??= $result;
        }

        return $text;
    }

    private function call(string $bytes, string $name, string $engine, bool $table, int $timeout): ?string
    {
        try {
            $response = Http::connectTimeout(min(10, $timeout))
                ->timeout($timeout)
                ->withHeaders(['apikey' => $this->apiKey()])
                ->asMultipart()
                ->attach('file', $bytes, $name)
                ->post(config('ocr-space.api_url', 'https://api.ocr.space/parse/image'), [
                    'language'          => 'eng',
                    'OCREngine'         => $engine,
                    'scale'             => 'true',
                    'detectOrientation' => 'true',
                    'isTable'           => $table ? 'true' : 'false',
                ]);

            if ($response->failed()) {
                Log::warning('[OcrSpace] HTTP ' . $response->status(), ['engine' => $engine, 'body' => substr($response->body(), 0, 300)]);
                return null;
            }

            $data = $response->json();
            if (! empty($data['IsErroredOnProcessing'])) {
                Log::warning('[OcrSpace] processing error', ['engine' => $engine, 'errors' => $data['ErrorMessage'] ?? null]);
                return null;
            }

            return collect($data['ParsedResults'] ?? [])
                ->pluck('ParsedText')
                ->implode("\n");
        } catch (\Throwable $e) {
            Log::warning('[OcrSpace] ' . $e->getMessage(), ['engine' => $engine]);
            return null;
        }
    }

    /** @return array{0: ?string, 1: string} bytes + filename (null bytes = can't shrink enough) */
    private function prepare(string $bytes, string $name): array
    {
        if (strlen($bytes) <= self::MAX_BYTES) {
            return [$bytes, $name];
        }
        if (! extension_loaded('gd') || ! ($src = @imagecreatefromstring($bytes))) {
            Log::warning('[OcrSpace] image over 1 MB and GD cannot shrink it');
            return [null, $name];
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $edge = self::MAX_EDGE;

        do {
            $scale = min(1, $edge / max($w, $h));
            $dst = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
            ob_start();
            imagejpeg($dst, null, 85);
            $out = ob_get_clean();
            $edge = (int) ($edge * 0.8);
        } while (strlen($out) > self::MAX_BYTES && $edge > 600);

        return strlen($out) <= self::MAX_BYTES ? [$out, 'image.jpg'] : [null, $name];
    }

    private function apiKey(): ?string
    {
        return config('ocr-space.api_key') ?: null;
    }
}
