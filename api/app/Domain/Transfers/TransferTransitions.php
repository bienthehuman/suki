<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

/** Every allowed status change of a transfer. Mirrors docs/LIFECYCLE.md (doc-matched by a test). */
final class TransferTransitions
{
    /** @return list<array{TransferStatus, TransferStatus, string}> from, to, action */
    public static function all(): array
    {
        return [
            [TransferStatus::Open, TransferStatus::InTransit, 'ShipTransfer'],
            [TransferStatus::Open, TransferStatus::Cancelled, 'CancelTransfer'],
            [TransferStatus::InTransit, TransferStatus::Received, 'ReceiveTransfer'],
        ];
    }

    public static function allows(TransferStatus $from, TransferStatus $to, string $action): bool
    {
        return in_array([$from, $to, $action], self::all(), true);
    }
}
