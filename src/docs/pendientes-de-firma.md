# Pendientes de firma

Un comprobante se registra y queda **pendiente** hasta que quien recibe puede firmar. Nada se borra solo.

## Reglas

| Tema | Regla |
|---|---|
| Stock | No se descuenta hasta la firma, pero las salidas, traslados, bajas y ajustes negativos pendientes quedan **apartados**: nadie más puede usar esas unidades. |
| Firma | (a) Todo en la sesión del almacén (PIN o pantalla), o (b) quien entrega firma, asigna al receptor y este firma desde su usuario. Quien entrega y quien recibe no pueden ser la misma persona. |
| Anulación | Solo con `movimientos.cancelar` y acceso al almacén de origen (el rol `operador_almacen` ya no tiene el permiso). Motivo obligatorio. El comprobante queda como `cancelled` con quién, cuándo y por qué, y se libera lo apartado. |
| Alertas | A los 20 días, a los 30 y luego **todos los días** hasta resolver. Una sola notificación (app, web, correo y push) por destinatario y día, con todos los comprobantes. |
| Destinatarios | Usuarios activos con rol `jefe_almacen` asignados al almacén de origen. Si no hay ninguno, `administrador` / `super_administrador`. |

Configuración: `config/sga.php`, bloque `pending_signature`.

## Endpoints (`/api/v1/movement-documents`)

| Método y ruta | Permiso | Uso |
|---|---|---|
| `GET /pending-signatures?warehouse_id&document_type&level=warning\|overdue&page&per_page` | `stock.ver` | Pendientes de los almacenes del usuario, el más antiguo primero. `warning` incluye los vencidos. |
| `GET /pending-signatures/summary` | autenticado | `{total, warning, overdue, assigned_to_me, warning_days, overdue_days}` |
| `GET /assigned-to-me` | autenticado | Comprobantes que esperan mi firma de recepción. |
| `GET /receivers?search=` | `movimientos.confirmar` | `[{id, name}]` |
| `GET /{id}/reception` | solo el receptor asignado | Detalle para firmar. |
| `POST /{id}/sign-delivery` | `movimientos.confirmar` + almacén | `{receiver_user_id, delivered_by?: {name, document, signature}}`; sin `delivered_by` usa la firma registrada. |
| `POST /{id}/sign-reception` | solo el receptor asignado | `{received_by?: {name, document, signature}}`; confirma el comprobante. |
| `POST /{id}/confirm` | `movimientos.confirmar` | Igual que antes; `delivered_by` puede omitirse si la entrega ya está firmada. |
| `POST /{id}/cancel` | `movimientos.cancelar` + almacén | `{reason}` (5 a 500 caracteres). |
| `DELETE /{id}/pending` | `movimientos.cancelar` | Se conserva para APK anteriores: anula sin borrar. |

Campos nuevos del comprobante: `days_pending`, `alert_level`, `assigned_receiver_id`, `assigned_receiver_name`, `delivery_signed`, `cancelled_at`, `cancelled_by_name`, `cancel_reason`; estado `cancelled`.
Lotes con filtro de almacén: `quantity_reserved`, `quantity_free` (`quantity_available` sigue siendo el saldo físico). Existencias: `reserved_quantity`, `available_quantity = total - reservado`.

Notificaciones: `pending_signatures` (resumen diario con `items`) y `reception_signature_requested` (`document_id`).

## Despliegue

1. `php artisan migrate`.
2. Confirmar que el programador de tareas corre (`php artisan schedule:run` cada minuto). La alerta es `sga:check-pending-signatures`, diaria a las 06:45.
3. Asignar el rol `jefe_almacen` y sus almacenes a los encargados.
4. Publicar web y APK 1.15.0+27 después del backend.

La primera ejecución avisará también los pendientes antiguos. La limpieza anterior (`sga:cleanup-pending-movements`) se eliminó; si dejó comprobantes sin líneas, no se pueden confirmar y deben anularse.
