<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Todos los lotes próximos a vencer detectados en una misma revisión. */
class BatchesExpiringSoon
{
    use Dispatchable;

    /**
     * @param array<int, array{batch_id: int, lot_number: string, expiration_date: string, days_until_expiry: int}> $batches
     */
    public function __construct(
        public readonly array $batches,
    ) {}
}
