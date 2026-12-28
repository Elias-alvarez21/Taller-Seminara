# Importación LCP

## Descarga remota

`php artisan lcp:download` implementa el contrato confirmado: `POST /api/auth/login` con `userName` y `password`, CookieJar en memoria para la cookie `paliers.refresh`, `POST /api/auth/refresh`, y `GET /api/producto/GetWithLoadOptions` con `Authorization: Bearer`. Las credenciales se leen únicamente de `LCP_USERNAME` y `LCP_PASSWORD` en `.env`; nunca se escriben en código, logs, reportes ni respuestas del panel.

### Investigación del portal actual (2026-12-22)

La URL pública `https://paliers.azurewebsites.net/` respondió con una aplicación Blazor WebAssembly. La evidencia de DevTools compartida por el dueño confirma que el botón `DESCARGAR OFERTAS` usa `GET https://paliers.azurewebsites.net/api/producto/obtenerArchivoOfertas`. Una petición GET anónima a ese recurso respondió `401 Unauthorized` con `WWW-Authenticate: Bearer`. La respuesta estableció cookies `ARRAffinity` y `ARRAffinitySameSite` de Azure App Service; no se observó una cookie de autenticación de la aplicación ni CSRF. El cliente compilado contiene `ProveedorAutenticacionJwt`, `ManejadorBearer`, `ClienteAuth`, `SolicitudLogin` y la ruta UI `/login`, lo que respalda el uso de JWT Bearer.

La evidencia sanitizada de DevTools confirma `POST https://paliers.azurewebsites.net/api/auth/login` con exactamente dos campos en el cuerpo (`userName` y `password`, sin `tokenCaptcha`), y respuesta `200 OK` con `application/json; charset=utf-8`. El bundle `PaliersWebNet10.Shared` define `SolicitudLogin` (`UserName`, `Password`) y `RespuestaSesion` (`AccessToken`, `ExpiresIn`, `Perfil`); una sesión autorizada de prueba confirmó en la respuesta JSON las claves `accessToken`, `expiresIn` y `perfil`, por lo que el Bearer se lee de `accessToken` (configurable por `LCP_ACCESS_TOKEN_FIELD`). Si la respuesta real no trae esa clave, el comando falla e informa las claves disponibles sin inventar ni adivinar valores.

La inspección de `appsettings.json` público encontró configuración ReCaptcha (sin copiar su clave), y el bundle incluye el componente `ReCaptcha`, `Login.IniciarSesion`, `SolicitudLogin`, `tokenCaptcha` y el callback `AlCambiarCaptcha`. Aunque el cliente integra CAPTCHA, la captura sanitizada del login muestra que el cuerpo enviado no incluye `tokenCaptcha`; no se puede confirmar con recursos estáticos si el backend lo exige en otros casos.

### Catálogo tabular vs. volante PDF

El principal riesgo es confundir ambos recursos:

- `GET /api/producto/GetWithLoadOptions` responde `200 application/json; charset=utf-8` con `{"data":[...],"totalCount":-1,"groupCount":-1}`: 26.205 filas (~8,6 MiB) y 13 campos (`productoId`, `modeloVehiculoId`, `codigo`, `nombre`, `precio`, `precioCIVA`, `fechaInicio`, `linea`, `nombreMarca`, `estanteria`, `semaforo`, `marcaVehiculo`, `modeloVehiculo`). Es la fuente tabular del catálogo. `GET /api/producto/GetWithLoadOptionsNovedades` devuelve la misma estructura para novedades (26 filas).
- `GET /api/producto/obtenerArchivoOfertas` responde `200 application/pdf` (~407 KB, `Ofertas_LaCasaDelPaliers_Diciembre2026.pdf`): es el **volante PDF de ofertas**, no el catálogo. `Components/Catalogo/BotonOfertas.razor.js` crea el Blob con `type: 'application/pdf'`.
- No existe endpoint de servidor que devuelva CSV o XLSX: el botón `Descargar Lista` del portal usa `ExportToXlsxAsync` en el navegador sobre el JSON ya cargado.

### Renovación del JWT

La evidencia sanitizada adicional confirma `POST /api/auth/refresh`, sin body, con cookie `HttpOnly` llamada `paliers.refresh`, y una respuesta JSON. Este tramo es compatible técnicamente con Laravel HTTP y un `GuzzleHttp\Cookie\CookieJar`: el cliente puede conservar y reenviar una cookie `HttpOnly` durante el proceso y luego usar el JWT de la respuesta como `Authorization: Bearer` en la descarga. `HttpOnly` solo impide acceso desde JavaScript del navegador; no bloquea al cliente HTTP del servidor. El jar debe permanecer en memoria y su alcance de dominio/path/HTTPS debe limitarse al portal; no se deben volcar cookies ni respuestas de token a logs ni persistir el jar.

El `CookieJar` permanece solo en memoria durante la ejecución y no se persiste ni se vuelca a logs; se valida que la cookie `paliers.refresh` tenga dominio del portal antes de reenviarla. Se desconoce aún la expiración/rotación y si el POST de renovación exige headers adicionales. La clave del access token se confirmó como `accessToken` y se puede ajustar con `LCP_ACCESS_TOKEN_FIELD` sin tocar código; si falta esa clave en la respuesta, el comando informa las claves disponibles y falla sin inventar un valor.

La descarga exige JSON con `Content-Type` JSON, `data` como lista no vacía y los campos de negocio `codigo`, `linea`, `marcaVehiculo`, `modeloVehiculo`, `nombreMarca` y `precio` (hasta 50 MiB); rechaza HTML, PDF y JSON malformado. Convierte cada fila a XLSX local con las seis cabeceras que mapea `LcpXlsxImportService` y guarda `storage/app/import/catalogo-lcp.xlsx`. Esa ruta está ignorada por Git. `--output=/ruta/archivo.xlsx` permite elegir otro destino y `--dry-run` descarga y valida sin guardar.

```sh
php artisan lcp:download --dry-run
php artisan lcp:download
```

Los tests simulan el servidor HTTP con `Http::fake`, validan el cuerpo exacto de login y el encadenamiento Bearer, y usan únicamente credenciales ficticias.

## Importación XLSX

El importador actual acepta XLSX generado por `lcp:download`:

```sh
php artisan import:lcp-xlsx --file="storage/app/import/catalogo-lcp.xlsx" --dry-run
php artisan import:lcp-xlsx --file="storage/app/import/catalogo-lcp.xlsx"
```

Revise el dry-run antes de aplicar cambios. Si se dispone de otro XLSX local con los encabezados esperados, puede importarlo directamente; no se importa CSV.

Mapeo aplicado al generar el XLSX desde el JSON del portal:

| Cabecera XLSX | Campo JSON |
| --- | --- |
| `Codigo` | `codigo` |
| `Linea` | `linea` |
| `Marca Vehiculo` | `marcaVehiculo` |
| `Modelo Vehiculo` | `modeloVehiculo` |
| `Marca Producto` | `nombreMarca` |
| `Precio de Lista` | `precio` |

El importador conserva `Codigo`, `Linea`, `Marca Vehiculo`, `Modelo Vehiculo`, `Marca Producto` y `Precio de Lista`, y omite `#`, `Est.` y `Stock`. Actualiza por `(proveedor, codigo_articulo)` y preserva campos locales como `ubicacion`.

## Variables de entorno

```dotenv
LCP_LOGIN_URL=https://paliers.azurewebsites.net/api/auth/login
LCP_REFRESH_URL=https://paliers.azurewebsites.net/api/auth/refresh
LCP_DOWNLOAD_URL=https://paliers.azurewebsites.net/api/producto/GetWithLoadOptions
LCP_ACCESS_TOKEN_FIELD=accessToken
LCP_USERNAME=
LCP_PASSWORD=
LCP_DOWNLOAD_PATH=storage/app/import
```

`LCP_USERNAME` y `LCP_PASSWORD` se configuran solo en `.env` del servidor. No coloque credenciales reales en `.env.example`, documentación versionada, tests ni logs. Los endpoints se restringen a las rutas HTTPS confirmadas del portal; un valor heredado que apunte solo a la raíz del portal se reemplaza por la ruta confirmada.

## Panel administrativo

Inicie sesion en `/admin` con un usuario creado por consola (ver README). El panel ofrece acciones independientes para validar la descarga remota sin guardar, descargar el catalogo e importar un XLSX cargado (maximo 50 MiB). Cada accion POST requiere sesion autenticada y token CSRF; un bloqueo exclusivo en `storage/app/lcp-admin.lock` impide solapamientos.

Las ejecuciones se guardan en `lcp_runs` con operacion, estado, inicio/fin, resumen breve y error generico. No se guardan salidas de comandos, credenciales ni mensajes de excepcion. Configure `LCP_USERNAME` y `LCP_PASSWORD` solo en el entorno del servidor. Ejecute `php artisan migrate --force` tras actualizar.

## Actualización automática opcional por fecha

Desde `/admin` -> **Actualización automática de precios** se puede programar una única fecha y hora futura (formato `YYYY-MM-DD HH:MM`, interpretada en `config('app.timezone')`, visible en el panel). El formulario usa `<input type="text">` y `<select>` para conservar compatibilidad HTML 4.01 / IE8. La fecha se guarda en la tabla `lcp_settings` de la misma base SQLite (clave `auto_update_at`), no en `.env` ni en `config/import.php`. También permite desactivar y borrar la programación sin ejecutar la descarga.

El comando `php artisan lcp:auto-update` está registrado en `bootstrap/app.php` con frecuencia `everyMinute()` (`php artisan schedule:list`). En cada minuto comprueba, bajo el bloqueo compartido `storage/app/lcp-admin.lock` (el mismo que usa el panel), si existe una fecha vencida:

- Sin fecha o fecha aún futura: no descarga, no escribe y no crea registro en `lcp_runs`.
- `--dry-run`: informa si la fecha está vencida sin descargar ni modificar la base.
- Fecha vencida: descarga el catálogo, importa con `--abort-on-error` (cualquier error de fila revierte la transacción completa, incluido el snapshot), registra `auto_update` en `lcp_runs`, limpia `auto_update_at` y guarda la última ejecución en `lcp_settings`. Si hay otra operación en curso, omite la ejecución sin error para reintentar al minuto siguiente.
- Ante fallo: la fecha programada se conserva para el siguiente minuto, los datos y snapshots quedan intactos y `lcp_runs` registra un error genérico sin credenciales ni mensajes de excepción.

Para activar la ejecución del scheduler del sistema (la aplicación no requiere Internet ni localhost para la consulta, pero sí para descargar del portal):

**Windows (Programador de tareas)** — crear una tarea básica "LCP Schedule Run", ejecutar `php artisan schedule:run` cada 5 minutos o, para respetar la ventana exacta de un minuto, cada 1 minuto, con "Iniciar en" la carpeta del proyecto y cuenta con permisos de escritura en `storage/` y `database/`:

```powershell
php artisan schedule:run
```

**Linux (cron)** — como usuario propietario de la app:

```cron
* * * * * cd /ruta/a/trevally && php artisan schedule:run >> /dev/null 2>&1
```

Alternativamente, puede invocarse `php artisan lcp:auto-update` directamente desde el programador del sistema; el bloqueo compartido evita solapamientos con el panel.

## Snapshot previo y códigos ausentes

Antes de actualizar precios, dentro de la misma transacción se copia la lista completa de `repuestos` a `repuestos_snapshots` y `repuestos_snapshot_items` mediante `INSERT INTO ... SELECT ...` explícito (sin triggers SQLite). Se conservan los 5 snapshots más recientes; el recorte se ejecuta después de confirmar la transacción. Para inspeccionar o restaurar precios anteriores, consultar `repuestos_snapshot_items` filtrando por `snapshot_id` y `codigo_articulo`.

El importador **nunca elimina** filas. Los códigos presentes en la nueva lista quedan con `estado = 'Disponible'` y los ausentes pasan a `estado = 'No se encuentra'`, conservando `precio_lista` y `precio_costo` vigentes. La consulta `/` muestra la columna `Estado` y reemplaza por `No se encuentra` cualquier celda vacía (código, descripción o precio), manteniendo visible todo el catálogo. `import:lcp-xlsx` conserva su comportamiento por fila con confirmación parcial; `--abort-on-error` (usado por la actualización automática) revierte todo ante el primer error.
