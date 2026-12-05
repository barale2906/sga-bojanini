<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Services;

use App\Modules\Shared\Infrastructure\Http\Traits\ApiResponse;
use Illuminate\Contracts\Auth\Authenticatable;
use Symfony\Component\HttpFoundation\Response;

/**
 * Punto de entrada único para "generar un reporte" desde el módulo de
 * Reportes. Decide, según el volumen estimado de datos, si conviene:
 *
 * - Generarlo ya mismo y devolverlo como descarga directa (streaming, sin
 *   tocar disco), o
 * - Encolarlo en background y devolver 202 con el identificador de
 *   seguimiento, para que el usuario sea notificado cuando esté listo.
 */
class ReportRequestHandler
{
    use ApiResponse;

    public function __construct(
        private readonly ReportDataCollector $dataCollector,
        private readonly ReportExportService $exportService,
    ) {}

    public function handle(Authenticatable $user, string $reportType, array $filters): Response
    {
        $format = $filters['format'] ?? 'pdf';
        $estimatedRows = $this->dataCollector->estimateCount($reportType, $filters);
        $pdfMaxRows = (int) config('sga.reports.pdf_max_rows', 1200);

        if ($this->exceedsPdfLimit($reportType, $format, $estimatedRows, $pdfMaxRows)) {
            return $this->error(
                "El informe tiene {$estimatedRows} filas y en PDF el máximo es {$pdfMaxRows}. Acote las fechas o los filtros, o genérelo en Excel.",
                422,
            );
        }

        if ($estimatedRows > $this->asyncThreshold($reportType, $format)) {
            $export = $this->exportService->queue($user, $reportType, $format, $filters);

            return $this->success([
                'mode'      => 'async',
                'export_id' => $export->id,
                'status'    => $export->status,
            ], 'El reporte es muy extenso y se está generando en segundo plano. Te notificaremos cuando esté listo.', 202);
        }

        $file = $this->exportService->generate($reportType, $filters, $format);

        return $file->toDownloadResponse();
    }

    private function exceedsPdfLimit(string $reportType, string $format, int $rows, int $maxRows): bool
    {
        return $this->isTabularPdf($reportType, $format) && $rows > $maxRows;
    }

    /** Filas a partir de las cuales el reporte se genera en la cola. */
    private function asyncThreshold(string $reportType, string $format): int
    {
        $threshold = (int) config('sga.reports.async_row_threshold', 1000);

        return $this->isTabularPdf($reportType, $format)
            ? min($threshold, (int) config('sga.reports.pdf_async_row_threshold', 300))
            : $threshold;
    }

    /** El PDF de condiciones resume las lecturas en un gráfico: no crece por fila. */
    private function isTabularPdf(string $reportType, string $format): bool
    {
        return $format === 'pdf' && $reportType !== 'conditions';
    }
}
