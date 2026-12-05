<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\ValueObjects;

enum MovementStatus: string
{
    case PENDING_SIGNATURE = 'pending_signature';
    case CONFIRMED         = 'confirmed';
    /** Anulado sin firmar: se conserva como registro y no afecta el inventario. */
    case CANCELLED         = 'cancelled';
}
