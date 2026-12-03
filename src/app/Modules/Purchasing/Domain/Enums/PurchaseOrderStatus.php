<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Domain\Enums;

enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Sent = 'sent';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    /**
     * Estados en los que la orden todavía espera algo (incluidos los borradores).
     *
     * @return array<int, string>
     */
    public static function unfinishedValues(): array
    {
        return array_map(
            fn (self $status) => $status->value,
            [self::Draft, self::PendingApproval, self::Approved, self::Sent, self::PartiallyReceived],
        );
    }
}
