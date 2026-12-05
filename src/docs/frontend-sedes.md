# Guía de clientes — Sedes

**Módulo backend:** `app/Modules/Site` · **Rutas:** `routes/api/sites.php` · **Prefijo:** `/api/v1/sites`
**Web:** `src/app/shared/sites` · **App móvil:** `lib/core/sites` y `lib/features/sites`

Una **sede** es un inmueble de la institución. Agrupa almacenes y activos:

```
Sede 1 ──< Almacén          (cada almacén pertenece a una sede)
Sede 1 ──< Activo           (cada activo pertenece a una sede)
Sede 1 ──< Sitio ──< Activo (dónde está, dentro de la sede)
```

## 1. Reglas

| Tema | Regla |
|---|---|
| **Almacén** | Se elige la sede al crearlo o editarlo. Si no se envía `site_id`: al editar conserva la que tiene; al crear usa la única sede activa; si hay varias o ninguna → **422** en `site_id`. |
| **Activo** | La sede sale del **sitio** donde se registra (`place_id`). Cambia al trasladarlo a un sitio de otra sede. **Se conserva** mientras está fuera de las instalaciones. |
| **Sede inactiva** | No se ofrece para almacenes, activos ni traslados nuevos. Un registro que ya la tiene puede guardarse sin cambiarla. |
| **Nombre** | Único. Repetido → **409**. Crear con el nombre de una sede eliminada la restaura. |
| **Eliminar** | Solo sin almacenes, activos ni sitios → si no, **409** con el motivo. Para retirarla de uso, desactívela. |

## 2. Endpoints

| Método | Ruta | Permiso | Body |
|---|---|---|---|
| GET | `/sites?search=&is_active=1` | `sedes.ver`, `almacenes.ver` o `activos.ver` | — |
| GET | `/sites/{id}` | igual | — |
| POST | `/sites` | `sedes.crear` | `{ name*, address?, is_active? }` → 201 |
| PUT | `/sites/{id}` | `sedes.editar` | `{ name*, address?, is_active? }` (sin `is_active` conserva el estado; sin `address` la borra) |
| DELETE | `/sites/{id}` | `sedes.eliminar` | — |

`name` máx. 120; `address` máx. 255. Con `is_active=1` se omiten también los sitios inactivos.

```json
{
  "id": 1, "name": "Clínica Bojanini", "address": "Cra. 11 #94a-34", "is_active": true,
  "warehouses_count": 12, "assets_count": 40, "places_count": 8,
  "places": [{ "id": 3, "site_id": 1, "name": "Consultorio 1", "is_active": true, "assets_count": 2 }]
}
```

Los sitios se administran con `POST/PUT/DELETE /assets/places` (permisos `activos_catalogos.*`).

## 3. Cambios en almacenes y activos

| Recurso | Cambio |
|---|---|
| `POST/PUT /warehouses` | Nuevo campo `site_id`. |
| Respuestas de almacén | Nuevos `site_id` y `site { id, name }` (`null` si no tiene). |
| `GET /warehouses` | Filtro `site_id`. |
| Respuestas de activo | Nuevos `site_id` y `site { id, name }`: la sede a la que pertenece. |
| `location.site_id` / `site_name` | Sin cambio: sede del sitio actual (`null` fuera de las instalaciones). |
| `GET /assets?site_id=` e indicadores | Cuentan por la sede del activo, incluidos los que están fuera. |

## 4. Compatibilidad

Las rutas anteriores `/assets/sites` siguen funcionando (mismos permisos `activos.ver` / `activos_catalogos.*`)
para la web y la app ya instaladas. Los clientes nuevos usan `/sites`.

Un cliente anterior no envía `site_id` al crear almacenes: funciona mientras haya **una sola** sede activa.
Actualice web y app **antes** de registrar la segunda sede.

## 5. Despliegue

```bash
php artisan migrate
php artisan db:seed --class=SiteSeeder
```

La migración renombra `asset_sites` a `sites` y agrega `warehouses.site_id` y `assets.site_id`.

`SiteSeeder` (se puede repetir sin efectos adicionales):

1. Crea los permisos `sedes.ver|crear|editar|eliminar`. Al crearlos, los entrega a los roles que tenían el permiso equivalente de almacenes o de activos/catálogos; `super_administrador` recibe todos.
2. Reconoce la sede de la clínica por la dirección `Cra. 11 #94a-34` (o por nombre «Clínica Bojanini»/«Clínica» sin dirección); si no existe, la crea.
3. Asigna a esa sede **todos** los almacenes y activos que no tengan sede.
4. Mueve a esa sede los sitios que esos activos ocupan u ocuparon (si el nombre choca, queda «Nombre (Sede anterior)»).

> No ejecute `php artisan db:seed` completo en producción: use solo `--class=SiteSeeder`.
