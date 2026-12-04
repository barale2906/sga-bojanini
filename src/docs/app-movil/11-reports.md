# 11 · Notificaciones y reportes

> Base URL: `{BASE_URL}/api/v1`. Todas las rutas requieren `Authorization: Bearer <token>` salvo que se indique lo contrario. Formato de respuestas y errores: ver [01-convenciones](01-convenciones.md).

Endpoints en este módulo: **14**

## `GET /api/v1/notifications`

**Permiso requerido:** `notificaciones.ver`

**Query params detectados:** `per_page`, `unread_only`

**Tipo de respuesta:** paginada (`data` + `meta`)

Acepta `page` y `per_page` (ver convenciones).

### `data` de las alertas consolidadas

Cada alerta agrupa en una sola notificación todo lo detectado. `message` es el resumen; el detalle viene en `data`:

| `type` | Detalle en `data` |
|---|---|
| `batch_expiring_soon` | `total`, `items[]`: `product_name`, `batch_number`, `expiry_date` (`AAAA-MM-DD`), `days_until_expiry`, `quantity`, `warehouses` |
| `stock_below_reorder` | `total`, `items[]`: `product_name`, `product_code`, `current_stock`, `reorder_point`, `warehouse_name` |
| `condition_trend_alert` | `total`, `items[]`: `sensor_code`, `direction`, `confidence` |
| `reorder_suggestions` | `items[]`: texto por producto |
| `asset_maintenance_alert` | `overdue[]`, `upcoming[]`: texto por mantenimiento |
| `asset_expiration_alert` | `warranties[]`, `certificates[]`: texto por vencimiento |
| `sensor_calibration_alert` | `expired[]`, `expiring[]`: texto por equipo |

En `batch_expiring_soon` y `stock_below_reorder` se guardan máximo 100 ítems (`total` indica cuántos hay; el correo los lista todos). `reorder_suggestions` y `asset_maintenance_alert` guardan máximo 20 líneas por lista. Las notificaciones creadas antes de este cambio no traen estas listas en las tres primeras.

---

## `GET /api/v1/notifications/unread-count`

**Permiso requerido:** `notificaciones.ver`

---

## `PUT /api/v1/notifications/{id}/read`

**Permiso requerido:** `notificaciones.ver`

**Parámetros de ruta:** `id`

---

## `POST /api/v1/notifications/read-all`

**Permiso requerido:** `notificaciones.ver`

---

## `GET /api/v1/reports/inventory`

**Permiso requerido:** `reportes.ver`

**Query params:**

| Campo | Requerido | Reglas |
|---|---|---|
| `format` | no | `in:pdf,excel,csv` (por defecto `pdf`) |
| `warehouse_id` | no | integer |
| `category_id` | no | integer |

**Respuesta:** archivo binario (PDF/Excel/CSV) si el reporte es pequeño. Si supera el umbral de filas (por defecto 1000) responde **HTTP 202** con JSON `{ "data": { "mode": "async", "export_id": 12, "status": "queued" } }`; entonces consultar `GET /reports/exports/{export_id}` hasta `status = ready` y descargar con `GET /reports/exports/{export_id}/download`.

---

## `GET /api/v1/reports/movements`

**Permiso requerido:** `reportes.ver`

**Query params:**

| Campo | Requerido | Reglas |
|---|---|---|
| `format` | no | `in:pdf,excel,csv` (por defecto `pdf`) |
| `date_from` | no | date |
| `date_to` | no | date, >= date_from |
| `type` | no | string (movement_type) |

**Respuesta:** archivo binario (PDF/Excel/CSV) si el reporte es pequeño. Si supera el umbral de filas (por defecto 1000) responde **HTTP 202** con JSON `{ "data": { "mode": "async", "export_id": 12, "status": "queued" } }`; entonces consultar `GET /reports/exports/{export_id}` hasta `status = ready` y descargar con `GET /reports/exports/{export_id}/download`.

---

## `GET /api/v1/reports/expiring`

**Permiso requerido:** `reportes.ver`

**Query params:**

| Campo | Requerido | Reglas |
|---|---|---|
| `format` | no | `in:pdf,excel,csv` (por defecto `pdf`) |
| `days` | no | integer 1–365 |
| `warehouse_id` | no | integer |

**Respuesta:** archivo binario (PDF/Excel/CSV) si el reporte es pequeño. Si supera el umbral de filas (por defecto 1000) responde **HTTP 202** con JSON `{ "data": { "mode": "async", "export_id": 12, "status": "queued" } }`; entonces consultar `GET /reports/exports/{export_id}` hasta `status = ready` y descargar con `GET /reports/exports/{export_id}/download`.

---

## `GET /api/v1/reports/purchases`

**Permiso requerido:** `reportes.ver`

**Query params:**

| Campo | Requerido | Reglas |
|---|---|---|
| `format` | no | `in:pdf,excel,csv` (por defecto `pdf`) |
| `status` | no | string (estado de la orden) |
| `date_from` | no | date |
| `date_to` | no | date, >= date_from |

**Respuesta:** archivo binario (PDF/Excel/CSV) si el reporte es pequeño. Si supera el umbral de filas (por defecto 1000) responde **HTTP 202** con JSON `{ "data": { "mode": "async", "export_id": 12, "status": "queued" } }`; entonces consultar `GET /reports/exports/{export_id}` hasta `status = ready` y descargar con `GET /reports/exports/{export_id}/download`.

---

## `GET /api/v1/reports/consumption`

**Permiso requerido:** `reportes.ver`

**Query params:**

| Campo | Requerido | Reglas |
|---|---|---|
| `format` | no | `in:pdf,excel,csv` (por defecto `pdf`) |
| `date_from` | no | date |
| `date_to` | no | date, >= date_from |

**Respuesta:** archivo binario (PDF/Excel/CSV) si el reporte es pequeño. Si supera el umbral de filas (por defecto 1000) responde **HTTP 202** con JSON `{ "data": { "mode": "async", "export_id": 12, "status": "queued" } }`; entonces consultar `GET /reports/exports/{export_id}` hasta `status = ready` y descargar con `GET /reports/exports/{export_id}/download`.

---

## `GET /api/v1/reports/conditions`

**Permiso requerido:** `reportes.ver`

**Query params:**

| Campo | Requerido | Reglas |
|---|---|---|
| `format` | no | `in:pdf,excel,csv` (por defecto `pdf`) |
| `sensor_id` | condicional | integer — **obligatorio si format=pdf** |
| `date_from` | no | date |
| `date_to` | no | date, >= date_from |

**Respuesta:** archivo binario (PDF/Excel/CSV) si el reporte es pequeño. Si supera el umbral de filas (por defecto 1000) responde **HTTP 202** con JSON `{ "data": { "mode": "async", "export_id": 12, "status": "queued" } }`; entonces consultar `GET /reports/exports/{export_id}` hasta `status = ready` y descargar con `GET /reports/exports/{export_id}/download`.

---

## `GET /api/v1/reports/audit`

**Permiso requerido:** `reportes.ver`

**Query params:**

| Campo | Requerido | Reglas |
|---|---|---|
| `format` | no | `in:pdf,excel,csv` (por defecto `pdf`) |
| `user_id` | no | integer |
| `action` | no | string |
| `date_from` | no | date |
| `date_to` | no | date, >= date_from |

**Respuesta:** archivo binario (PDF/Excel/CSV) si el reporte es pequeño. Si supera el umbral de filas (por defecto 1000) responde **HTTP 202** con JSON `{ "data": { "mode": "async", "export_id": 12, "status": "queued" } }`; entonces consultar `GET /reports/exports/{export_id}` hasta `status = ready` y descargar con `GET /reports/exports/{export_id}/download`.

---

## `GET /api/v1/reports/exports`

**Permiso requerido:** `reportes.ver`

**Query params detectados:** `per_page`

**Tipo de respuesta:** paginada (`data` + `meta`)

Acepta `page` y `per_page` (ver convenciones).

---

## `GET /api/v1/reports/exports/{id}`

**Permiso requerido:** `reportes.ver`

**Parámetros de ruta:** `id`

---

## `GET /api/v1/reports/exports/{id}/download`

**Permiso requerido:** `reportes.ver`

**Parámetros de ruta:** `id`

**Tipo de respuesta:** descarga de archivo

---
