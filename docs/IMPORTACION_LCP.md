# Importacion LCP (XLSX local, fase actual)

## Estado

El importador local reproducible desde el XLSX de La Casa del Palier ya esta implementado. `php artisan import:lcp` permite cargar el catalogo y `--dry-run` validarlo sin escribir. **El scraper remoto autenticado sigue siendo una fase futura y no usa credenciales reales esta fase.** El XLSX local es la fuente de verdad de la importacion actual.

## Fuente de ejemplo inspeccionada

Archivo: `La Casa Del Paliers.xlsx` (solo lectura, raiz del repo).

- Hoja: `Sheet`
- Filas de datos validadas y cargadas: 26.199
- Encabezados (fila 1): `#`, `Codigo`, `Linea`, `Marca Vehiculo`, `Modelo Vehiculo`, `Marca Producto`, `Est.`, `Precio de Lista`, `Stock`

Muestra observada (filas 2-4):

| # | Codigo | Linea | Marca Vehiculo | Modelo Vehiculo | Marca Producto | Est. | Precio de Lista | Stock |
|---:|---|---|---|---|---|---:|---:|---:|
| 33304 | 009-NC06002 | HORQUILLA FIJA | AGRALE | 1600 | NAKATA | 2 | 53692.38 | 2 |
| 33302 | 007-NC08006 | HORQUILLA DESLIZANTE | AGRALE | 1600 | NAKATA | 43 | 110285.65 | 1 |
| 23341 | 064-4710/0 | CINTA PESADA - BLOQUE | AGRALE | 17240 | PLASBESTOS | 90 | 146092.28 | 2 |

## Mapeo implementado (columnas de negocio conservadas)

| Columna XLSX | Campo interno | Regla |
|---|---|---|
| `Codigo` | `codigo_articulo` | Requerido. Trim. Clave de negocio junto con proveedor. |
| `Linea` | `linea` + `descripcion` | Trim. Se guarda en `linea` y se copia a `descripcion` para compatibilidad con la busqueda actual. |
| `Marca Vehiculo` | `marca_vehiculo` | Trim. Nullable si viene vacio. |
| `Modelo Vehiculo` | `modelo_vehiculo` | Trim. Nullable si viene vacio. |
| `Marca Producto` | `marca_producto` | Trim. Nullable si viene vacio. |
| `Precio de Lista` | `precio_lista` + `precio_costo` | Requerido. Normaliza decimal (coma/punto) y guarda con 2 decimales. Se copia a `precio_costo` por compatibilidad. |
| (constante config) | `proveedor` | `LCP_PROVEEDOR_NOMBRE` (default: "La Casa del Palier"). |

**Excluidas explicitamente (no se persisten):** `#`, `Est.`, `Stock`.

Campos locales no provistos por el XLSX (`rubro`, `ubicacion`) se preservan en actualizaciones.

## Ejecucion

Con las dependencias instaladas y la base migrada, ejecutar desde la raiz:

```bash
php artisan migrate --force
php artisan import:lcp
```

El comando usa por defecto `La Casa Del Paliers.xlsx` en la raiz del proyecto. Para validar un archivo sin escribir, usar `php artisan import:lcp --file="ruta/al/archivo.xlsx" --dry-run`. Para reemplazar la fuente en el futuro, guardar el nuevo XLSX en una ruta local ignorada por Git y ejecutar `php artisan import:lcp --file="storage/app/import/catalogo.xlsx"`; opcionalmente definir `LCP_XLSX_PATH` para cambiar la ruta por defecto. No se necesitan credenciales ni acceso remoto.

El resumen informa filas leidas, creadas, actualizadas, omitidas y errores. Las filas vacias se omiten; las filas con codigo o precio invalido se reportan como errores y no se escriben. La operacion aplica los cambios en una transaccion.

## Clave de upsert

Clave compuesta existente en BD: `(proveedor, codigo_articulo)` (UNIQUE).

Comportamiento del upsert:
- Si existe `(proveedor, codigo_articulo)`: actualizar `descripcion` y `precio_costo` (y campos mapeados definidos), **sin borrar** `ubicacion` ni otros campos locales no provistos.
- Si no existe: insertar registro nuevo.
- No duplicar piezas.

## Configuracion para la fase remota futura

Archivo: `config/import.php`

- `lcp.base_url` <- `LCP_BASE_URL` (default: `https://lacasadelpaliers.com.ar/`)
- `lcp.username` <- `LCP_USERNAME` (sin valor por defecto)
- `lcp.password` <- `LCP_PASSWORD` (sin valor por defecto)
- `lcp.download_path` <- `LCP_DOWNLOAD_PATH` (default: `storage/app/import`)
- `lcp.proveedor_nombre` <- `LCP_PROVEEDOR_NOMBRE` (default: `La Casa del Palier`)

`.env.example` documenta estas claves con valores vacios/placeholders. **No cargar credenciales reales en git.**

## Scraper autenticado (fase futura)

1. **Autenticacion (nodo extractor con Internet):** iniciar sesion en el sitio con credenciales de entorno provistas por el dueno.
2. **Descarga:** obtener CSV/XLSX y guardarlo en ruta local fuera de git (`LCP_DOWNLOAD_PATH`).
3. **Validacion:** verificar formato, encabezados esperados y encoding; normalizar a UTF-8.
4. **Mapeo y normalizacion:** convertir columnas al modelo interno (precio decimal, strings trim).
5. **Importacion local:** entregar el archivo al comando ya implementado, `php artisan import:lcp`, que aplica el upsert en transaccion; usar `--dry-run` para validar sin escribir.
6. **Resumen:** el importador registra metricas (altas, actualizados, omitidos, errores) sin credenciales ni datos sensibles.
7. **Transferencia a LAN:** copiar la base SQLite actualizada al servidor aislado (mecanismo operativo a definir).

La autenticacion y descarga automatizada remota quedan fuera de esta fase.

## Seguridad de credenciales

- Credenciales solo por variables de entorno del operador/servidor.
- Nunca en codigo, migraciones, seeders, tests, commits, README con valores reales, logs ni reportes.
- No probar credenciales reales en esta etapa.
- Mantener archivos descargados y bases temporales fuera de git (`storage/app/import/` ya esta ignorado por `storage/app/.gitignore`).

## Decisiones abiertas para la fase remota/comercial

- Confirmar si `Marca Producto` o el nombre fijo del proveedor va en el campo `proveedor`.
- Definir si `Marca Vehiculo`, `Modelo Vehiculo`, `Stock` y `Est.` se incorporan al esquema (columnas nuevas o tabla de aplicacion/stock).
- Confirmar formato real de descarga (CSV vs XLSX), URL/endpoint autenticado y mecanismo de sesion.
- Definir regla de margen/IVA por rubro/proveedor y donde se configura.
- Definir politica para articulos ausentes en el archivo (inactivar, conservar, marcar fecha de ultima vista).
- Definir estrategia segura de transporte de datos desde el nodo extractor al servidor LAN.
