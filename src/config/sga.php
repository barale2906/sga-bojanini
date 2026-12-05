<?php

/**
 * Configuración general del Sistema de Gestión de Almacén (SGA).
 */
return [

    'fefo' => [
        'alert_days' => (int) env('SGA_FEFO_ALERT_DAYS', 30),
        // Pantalla de salida: días hacia adelante para mostrar (solo lectura)
        // los saldos del mismo producto en otros almacenes próximos a vencer.
        'exit_other_warehouses_days' => (int) env('SGA_EXIT_OTHER_WAREHOUSES_DAYS', 90),
    ],

    // Comprobantes sin firmar: avisos al encargado del almacén a los
    // `warning_days` y `overdue_days`; después, a diario hasta que se resuelva.
    'pending_signature' => [
        'warning_days'   => (int) env('SGA_PENDING_SIGNATURE_WARNING_DAYS', 20),
        'overdue_days'   => (int) env('SGA_PENDING_SIGNATURE_OVERDUE_DAYS', 30),
        // Encargados: usuarios con este rol asignados al almacén del comprobante.
        'manager_roles'  => ['jefe_almacen'],
        // Si el almacén no tiene encargado asignado, el aviso no se pierde.
        'fallback_roles' => ['administrador', 'super_administrador'],
    ],

    'reorder' => [
        'check_interval'   => (int) env('SGA_REORDER_CHECK_INTERVAL', 60),
        'consumption_days' => (int) env('SGA_REORDER_CONSUMPTION_DAYS', 90),
    ],

    'purchasing' => [
        'tax_rate' => (float) env('SGA_PURCHASING_TAX_RATE', 0),
    ],

    'monitoring' => [
        'reading_interval' => (int) env('SGA_MONITORING_READING_INTERVAL', 15),
    ],

    'iot' => [
        'token' => env('IOT_TOKEN', 'changeme-generate-a-secure-token'),
    ],

    'integrations' => [
        'use_mock' => env('SGA_INTEGRATIONS_USE_MOCK', true),
        'medsys'   => [
            'enabled'          => env('MEDSYS_EVOLUTION_ENABLED', false),
            'evolution_table'  => env('MEDSYS_EVOLUTION_TABLE', 'sga_evoluciones'),
        ],
    ],

    'service_product_map' => [
        'Consulta Dermatológica' => [
            ['product_barcode' => '000001', 'quantity_per_service' => 2],
            ['product_barcode' => '000002', 'quantity_per_service' => 1],
        ],
        'Aplicación de Botox' => [
            ['product_barcode' => '000001', 'quantity_per_service' => 1],
            ['product_barcode' => '000002', 'quantity_per_service' => 2],
        ],
        'Peeling Químico' => [
            ['product_barcode' => '000002', 'quantity_per_service' => 5],
        ],
        'Láser CO2' => [
            ['product_barcode' => '000002', 'quantity_per_service' => 3],
        ],
        'Mesoterapia' => [
            ['product_barcode' => '000001', 'quantity_per_service' => 1],
        ],
    ],

    'reports' => [
        // Por encima de este número estimado de filas, el reporte se genera
        // en background (cola) en lugar de bloquear la petición HTTP.
        'async_row_threshold' => (int) env('SGA_REPORT_ASYNC_ROW_THRESHOLD', 1000),
        // El PDF consume mucha memoria (unos 0,3 MB por fila). Por encima de
        // este número de filas va a la cola, que es donde se amplía la memoria.
        'pdf_async_row_threshold' => (int) env('SGA_REPORT_PDF_ASYNC_ROW_THRESHOLD', 300),
        // Por encima de este se rechaza y se sugiere Excel o acotar.
        'pdf_max_rows'        => (int) env('SGA_REPORT_PDF_MAX_ROWS', 1200),
        // Límite de memoria de PHP en la cola mientras se genera un PDF.
        'pdf_memory_limit'    => env('SGA_REPORT_PDF_MEMORY_LIMIT', '512M'),
        // Disco (config/filesystems.php) donde se guardan temporalmente los
        // reportes generados en background mientras el usuario los descarga.
        'disk'                => env('SGA_REPORT_DISK', 'local'),
        // Carpeta dentro del disco anterior.
        'directory'           => env('SGA_REPORT_DIRECTORY', 'reports'),
        // Días que se conserva el archivo antes de ser borrado por
        // sga:cleanup-report-exports.
        'retention_days'      => (int) env('SGA_REPORT_RETENTION_DAYS', 7),
    ],

    'pagination' => [
        'default_per_page' => (int) env('SGA_DEFAULT_PER_PAGE', 25),
        'max_per_page'     => (int) env('SGA_MAX_PER_PAGE', 100),
    ],

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS', 'storage/app/firebase/service-account.json'),
    ],

    'notification_recipients' => [
        'batch_expiring_soon'             => ['administrador', 'jefe_almacen', 'operador_almacen'],
        'batch_expired'                   => ['administrador', 'jefe_almacen', 'operador_almacen'],
        'stock_below_reorder'             => ['administrador', 'jefe_almacen', 'compras'],
        'reorder_suggestions'             => ['administrador', 'jefe_almacen', 'compras'],
        'purchase_order_pending_approval' => ['administrador', 'jefe_almacen'],
        'purchase_order_approved'         => ['compras', 'jefe_almacen'],
        'purchase_order_rejected'         => ['compras'],
        'condition_out_of_range'          => ['administrador', 'jefe_almacen'],
        'condition_trend_alert'           => ['administrador'],
        // Además de estos roles se notifica a los usuarios asignados al equipo.
        'sensor_calibration_alert'        => ['administrador', 'jefe_almacen'],
        'consumption_sync_failed'         => ['administrador'],
    ],
];
