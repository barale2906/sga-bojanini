# Seguimiento de consumo: filtros, niveles de detalle y trazabilidad por lote

**Estado:** decisiones aprobadas (sección 9). Fase 1 corregida (B-1, B-2, B-3); filtros y endpoints sin implementar.
**Fecha:** 2026-12-04

## 1. Objetivo

Poder responder, desde un producto y bajando hasta cada lote: cuánto se consumió, quién lo consumió, para qué, cuándo, y qué pasó con cada unidad que ya no está.

## 2. Reglas de cálculo

La fuente de verdad es `stock_movements`. `consumption_records` **no** sirve para esto: solo recibe lo registrado por `POST /consumptions` y guarda un único lote aunque FEFO reparta la salida entre varios.

| Concepto | Regla | ¿Es consumo? |
|---|---|---|
| Salida | `movement_type = exit`, `status = confirmed` | Sí (bruto) |
| Reversa de salida | `adjustment` con `reference_type = movement_document_reversal` | Resta del consumo |
| Merma por daño o pérdida | `loss` | No, se muestra aparte |
| Baja por vencimiento | `expiration_write_off` | No, se muestra aparte |
| Devolución a proveedor | `return` (descuenta stock) | No |
| Ajuste de conteo | `adjustment` sin referencia de reversa | No |
| Traslado | `transfer` | No, solo cambia de lugar |
| Entrada | `entry` | No, es el origen |
| Pendiente de firma | `status = pending_signature` | No, es **comprometido** |

- **Consumo neto** = salidas confirmadas − reversas.
- La reversa no guarda centro de costo ni paciente: los hereda del documento original (`reference_id`) y se descuenta en la **fecha de la salida original**, cruzando por documento y lote.
- **Fecha efectiva** = `COALESCE(movement_date, created_at)`. Se usa para filtrar y para ordenar.
- Cantidades siempre en la unidad base del producto, en valor absoluto en los totales.

## 3. Niveles de detalle

| Nivel | Pregunta | Una fila por |
|---|---|---|
| N1 General | ¿Qué productos se consumen y cuánto? | producto genérico |
| N2 Producto | ¿Cómo evoluciona y a dónde va? | periodo, destino o variante |
| N3 Lotes | ¿Qué lotes se usaron y cómo quedó cada uno? | lote |
| N4 Kardex del lote | ¿Qué pasó con este lote, en orden? | movimiento, con saldo |
| N5 Comprobante | ¿Quién entregó, quién recibió, para quién? | documento |

Los filtros se **conservan al bajar de nivel**: la suma de N3 debe dar la fila de N2, y la de N4 la fila de N3.

## 4. Catálogo de filtros

"Hoy" indica si `GET /movements` ya lo soporta.

### 4.1 Periodo

| Parámetro | Valores | Niveles | Hoy |
|---|---|---|---|
| `date_from`, `date_to` | `Y-m-d`, sobre fecha efectiva | N1–N4 | Parcial (ver B-2) |
| `period` | `today`, `last_7`, `last_30`, `last_90`, `month`, `year` | N1–N3 | No |
| `group_period` | `day`, `week`, `month` | N2 | No |
| `compare` | `previous_period`, `previous_year` | N1, N2 | No |

Periodo por defecto: últimos 30 días.

### 4.2 Producto

| Parámetro | Origen | Niveles | Hoy |
|---|---|---|---|
| `generic_product_id` | `product_variants.generic_product_id` | N1–N4 | Sí |
| `product_variant_id` | marca o laboratorio | N2–N4 | Sí (se ignora si llega el genérico; deben poder combinarse) |
| `search` | nombre o código del producto | N1 | No |
| `category_id` | `product_generics.category_id` | N1 | Sí |
| `classification_id` | `product_generics.classification_id` | N1 | No |
| `requires_cold_chain` | `product_generics.requires_cold_chain` | N1 | No |
| `kit_generic_id` | `kit_transactions.kit_generic_id` | N1–N4 | No |
| `consumption_origin` | `direct`, `kit` (por `reference_type`) | N2–N4 | No |

### 4.3 Lote

| Parámetro | Origen | Niveles | Hoy |
|---|---|---|---|
| `batch_id` | `stock_movements.batch_id` | N3, N4 | No |
| `lot_number` | `batches.lot_number` (puede repetirse entre variantes: devolver todos) | N1–N4 | No |
| `batch_status` | `active`, `expired`, `depleted` | N3 | Solo en `GET /batches` |
| `expiration_from`, `expiration_to` | `batches.expiration_date` | N3 | No |
| `with_stock` | saldo mayor a cero | N3 | No |
| `invoice_number` | factura de la entrada del lote | N3, N4 | No |

### 4.4 Ubicación

| Parámetro | Regla | Niveles | Hoy |
|---|---|---|---|
| `warehouse_id` | Para consumo: almacén de origen. Para kardex: origen **o** destino | N1–N4 | Parcial (omite traslados recibidos) |
| `warehouse_to_id` | destino de traslado | N4 | Sí |
| `zone_id`, `location_id` | `location_from_id` o `location_to_id` | N3, N4 | No |

### 4.5 Destino del consumo

| Parámetro | Origen | Niveles | Hoy |
|---|---|---|---|
| `destination` | `internal` (centro interno), `patient` (con paciente) | N1–N4 | No |
| `cost_center_id` | `stock_movements.cost_center_id` | N1–N4 | Sí |
| `cost_center_type` | `internal`, `external` | N1–N4 | Sí, pero deja fuera las órdenes de servicio (no llevan centro de costo) |
| `patient_document`, `patient_external_id` | movimiento | N2–N4 | No |
| `medical_service_id` | `stock_movements.service_id` **o** `patient_procedure_records` por `movement_document_id` | N1–N4 | No |
| `order_number` | `patient_procedure_records.order_number` | N2–N5 | No |
| `seller`, `referrer` | `patient_procedure_records` | N2–N4 | No |

El cruce con `patient_procedure_records` debe hacerse con `EXISTS`, para no duplicar cantidades.

### 4.6 Movimiento y responsabilidad

| Parámetro | Valores | Niveles | Hoy |
|---|---|---|---|
| `movement_type[]` | los siete tipos, varios a la vez | N4 | Solo uno, sin validar |
| `status` | `confirmed` (defecto), `pending_signature`, `all` | N1–N4 | Sí, sin validar y sin defecto |
| `document_number` | comprobante | N4, N5 | Solo en `/movement-documents` |
| `user_id` | quien registró | N1–N4 | No |
| `signer_document` | quien entregó o recibió (`movement_signatures`) | N4, N5 | No |
| `notes` | razón o nota | N4 | Sí |
| `backdated` | fecha efectiva anterior al día de registro | N4 | No |

## 5. Endpoints propuestos

Son rutas nuevas: antes de implementarlas hay que sumarlas a `backend-endpoints.md`.

| Ruta | Nivel | Devuelve |
|---|---|---|
| `GET /api/v1/inventory/consumption` | N1 | Productos con sus indicadores. `group_by`: `product`, `category`, `warehouse`, `cost_center`, `medical_service`, `patient`, `user` |
| `GET /api/v1/inventory/consumption/products/{genericId}` | N2 | Resumen, serie por periodo y reparto por destino y variante |
| `GET /api/v1/inventory/consumption/products/{genericId}/batches` | N3 | Un balance por lote |
| `GET /api/v1/batches/{id}/kardex` | N4 | Saldo inicial, movimientos con saldo corrido, saldo final y cuadre |
| `GET /api/v1/movement-documents/{id}` | N5 | Ya existe; falta incluir orden de servicio y paciente |

`GET /movements` se amplía con los filtros de la sección 4. Todos admiten `format=excel|csv|pdf` mediante el mecanismo de reportes actual.

### 5.1 Indicadores (N1 y N2)

| Indicador | Cálculo |
|---|---|
| `gross_consumption` | salidas confirmadas |
| `reversed` | reversas de esas salidas |
| `net_consumption` | bruto − reversado |
| `committed` | salidas pendientes de firma |
| `losses`, `expired_write_off` | mermas y bajas del periodo |
| `avg_daily` | neto ÷ días del periodo |
| `available_stock` | stock vigente actual |
| `coverage_days` | disponible ÷ `avg_daily` (nulo si no hay consumo) |
| `suggested_reorder_point` | `avg_daily` × días de entrega del proveedor preferido + `min_stock` |
| `variation_pct` | contra el periodo de `compare` |

Los tres últimos permiten **definir consumos**: comparar el consumo real con `min_stock`, `reorder_point`, `reorder_quantity` y `max_stock` del producto.

### 5.2 Balance por lote (N3)

```
saldo_inicial + entradas − consumo_neto − mermas − bajas − devoluciones_proveedor
  ± ajustes ± traslados = saldo_final
```

Por fila: lote, variante, vencimiento, estado, cada término, `committed`, saldo por almacén y ubicación, primera y última salida.

### 5.3 Kardex (N4)

Efecto de cada movimiento confirmado sobre el almacén `W`:

- Traslado: resta si `W` es el origen y suma si es el destino (dentro del mismo almacén se anulan; cambia la ubicación).
- Los demás tipos: `quantity` con su signo.

Orden por fecha efectiva y luego `id`. El saldo inicial es la suma de efectos anteriores a `date_from`. Si el rango llega a hoy, el saldo final debe igualar `batch_location`; si no, responder `reconciled: false` con la diferencia.

Por fila: fecha efectiva, fecha de registro, tipo, comprobante, entrada o salida, saldo, almacenes y ubicaciones, centro de costo, servicio, orden, paciente, razón, nota, usuario, firmantes y fecha de firma.

Los pendientes van en una lista separada y no mueven el saldo. Una fecha retroactiva puede dejar saldos intermedios negativos: marcarlos, no ocultarlos.

## 6. Permisos y privacidad

- Restringir por almacenes asignados al usuario en todos los niveles y exportaciones.
- Datos de paciente (filtros y columnas) solo con un permiso específico; sin él se muestran enmascarados.
- Registrar el acceso (`audit.access`) en consultas con datos de paciente y en exportaciones.

## 7. Problemas actuales que falsean el seguimiento

B-1 a B-3 ya están corregidos. Los demás siguen abiertos.

| # | Problema | Efecto | Verificación |
|---|---|---|---|
| B-1 ✅ | Salida de **kit** a centro interno: `RegisterKitExitUseCase` descuenta stock al registrar, deja las líneas como confirmadas y al firmar se descuenta otra vez | Con 50 unidades y salida de 10, quedan 30 en vez de 40 | Reproducido con prueba |
| B-2 ✅ | Ajustes, devoluciones, mermas, bajas y salidas de kit no guardan `movement_date`; `GET /movements` filtra solo por esa columna | Desaparecen al filtrar por fecha (2 salidas sin filtro, 0 filtrando el día) | Reproducido con prueba (kit); resto por lectura de código |
| B-3 ✅ | Cancelar un documento pendiente lo borra; en kits el stock ya salió | Stock descontado sin ningún movimiento que lo explique | Lectura de código |
| B-4 | `POST /consumptions` guarda solo el primer lote, y crea el registro aunque la salida quede pendiente de firma | Lote mal atribuido y consumo que aún no ocurrió | Lectura de código |
| B-5 | `GET /reports/movements` y `/reports/consumption` no restringen por almacén ni filtran por producto; consumo sale solo de `consumption_records` | Informe incompleto y visible fuera del almacén asignado | Lectura de código |
| B-6 | `ReorderPointCalculator` cuenta salidas pendientes y no resta reversas | Consumo diario inflado | Lectura de código |
| B-7 | `ConsumptionProjectionService` usa la columna inexistente `stock_movements.type` y cruza documento con registro de paciente por `id` | La proyección fallaría al haber citas con servicios asociados | Lectura de código |

Cómo quedaron:

- B-1: las líneas de kit siguen el estado del comprobante; el stock se descuenta al firmar (en salidas a paciente, de inmediato).
- B-2: ajustes, devoluciones, mermas, bajas y kits guardan `movement_date`; `GET /movements` y `GET /movement-documents` filtran por fecha efectiva, lo que cubre también el histórico.
- B-3: los comprobantes antiguos con kit ya descontado se confirman sin volver a descontar y, si se cancelan, devuelven el stock al lote. La depuración diaria elimina también la transacción de kit.

Datos ya afectados por B-1: ejecutar `sga:reconcile-inventory` (sin `--fix`) en cada ambiente y revisar los lotes listados contra el conteo físico antes de corregir.

### Límites de la información actual

- La entrada no se liga a proveedor ni orden de compra: del origen de un lote solo se conoce la factura.
- Los documentos pendientes cancelados, o depurados a los 30 días, no dejan historial en movimientos.
- La fecha de confirmación solo existe en las firmas (`signed_at`).
- En salidas directas a paciente la nota del ítem va al lote, no a la línea del movimiento.

## 8. Fases sugeridas

1. ✅ Corregir B-1, B-2 y B-3. Falta revisar descuadres en producción.
2. Ampliar `GET /movements` y crear el kardex por lote (N4).
3. Consumo por producto y por lote (N1–N3) con exportación.
4. Indicadores de definición de consumo y corrección de B-4 a B-7.

Índices a evaluar: `stock_movements (batch_id, movement_date)`, `(reference_type, reference_id)`, `patient_document`.

## 9. Decisiones aprobadas (2026-12-04)

| Pregunta | Decisión |
|---|---|
| ¿Las mermas y vencimientos cuentan como consumo? | No; mostrarlas al lado, con un total opcional "salida total" |
| ¿La reversa afecta el periodo original o el de la anulación? | El original |
| ¿Quién ve datos de paciente? | Permiso nuevo |
| ¿Guardar proveedor u orden de compra en la entrada? | Sí, como mejora posterior |
