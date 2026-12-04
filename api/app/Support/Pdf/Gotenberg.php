<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Turns a self-contained HTML page into a PDF with Gotenberg's Chromium route.
 * The page must carry everything it needs inline: the renderer has no reason to
 * fetch anything, and the stack gives it nowhere useful to fetch from.
 */
final class Gotenberg
{
    /** @return string the PDF's bytes */
    public function fromHtml(string $html): string
    {
        try {
            $response = Http::baseUrl(config()->string('services.gotenberg.url'))
                ->timeout(config()->integer('services.gotenberg.timeout'))
                ->attach('files', $html, 'index.html', ['Content-Type' => 'text/html'])
                ->post('/forms/chromium/convert/html', [
                    'paperWidth' => '8.27', // A4, in inches
                    'paperHeight' => '11.7',
                    'marginTop' => '0.6',
                    'marginBottom' => '0.6',
                    'marginLeft' => '0.6',
                    'marginRight' => '0.6',
                    'printBackground' => 'true',
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Gotenberg unreachable', ['error' => $e->getMessage()]);

            throw new PdfUnavailable;
        }

        $body = $response->body();
        if (! $response->successful() || ! str_starts_with($body, '%PDF-')) {
            Log::warning('Gotenberg failed', ['status' => $response->status(), 'body' => mb_substr($body, 0, 300)]);

            throw new PdfUnavailable;
        }

        return $body;
    }
}
