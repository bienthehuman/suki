<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** One person's low-stock digest: their warehouses, the shortest first, with no prices. */
final class LowStockDigest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Rows listed per warehouse; the rest are counted and linked. */
    public const int SHOWN = 50;

    /** @param list<array{id: int, code: string, name: string, rows: list<array{sku: string, name: string, unit: string, available: int, reorder_point: int}>}> $warehouses */
    public function __construct(public readonly array $warehouses) {}

    public function envelope(): Envelope
    {
        $count = array_sum(array_map(fn (array $w): int => count($w['rows']), $this->warehouses));
        $where = count($this->warehouses) === 1 ? $this->warehouses[0]['name'] : count($this->warehouses).' warehouses';

        return new Envelope(subject: "Low stock: {$count} ".($count === 1 ? 'product' : 'products')." in {$where}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.low-stock', with: [
            'shown' => self::SHOWN,
            'url' => rtrim(config()->string('app.web_url'), '/').'/stock?low=1',
        ]);
    }
}
