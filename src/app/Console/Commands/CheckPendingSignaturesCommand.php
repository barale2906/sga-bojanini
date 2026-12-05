<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Inventory\Application\UseCases\CheckPendingSignaturesUseCase;
use Illuminate\Console\Command;

/**
 * Los comprobantes pendientes de firma nunca se eliminan solos: se avisa al
 * encargado del almacén para que los gestione.
 */
class CheckPendingSignaturesCommand extends Command
{
    protected $signature = 'sga:check-pending-signatures';

    protected $description = 'Avisa a los encargados de almacén de los comprobantes sin firmar';

    public function handle(CheckPendingSignaturesUseCase $useCase): int
    {
        $result = $useCase->execute();

        $this->info("Comprobantes avisados: {$result['documents']}. Destinatarios: {$result['recipients']}.");

        return self::SUCCESS;
    }
}
