# Catalogo de Repuestos - Taller Seminara

Aplicacion interna (intranet LAN) para consultar repuestos de una casa de repuestos, con importacion local del catalogo XLSX mediante Artisan. Construida con Laravel + SQLite (FTS5), sin dependencias de frontend externas.

## Objetivo y alcance actual

**Objetivo:** disponer de un catalogo local, rapido y seguro para consultar repuestos desde mostrador en la red interna del taller, con importacion y actualizacion desde el archivo local del proveedor.

**Alcance actual (T1 / scaffold-base):**
- Consulta de repuestos en modo solo lectura (ruta `/`).
- Busqueda por texto sobre proveedor, codigo, descripcion y rubro mediante SQLite FTS5.
- Acceso administrativo protegido por autenticacion nativa de Laravel (sesion por cookie).
- Esquema de base de datos para usuarios/sesiones/cache/jobs y tabla `repuestos` con indice FTS5 sincronizado por triggers.
- Importacion local XLSX con `php artisan import:lcp`, incluyendo `--dry-run` para validar sin escribir.
- Panel `/admin` para validar/descargar el catalogo remoto e importar XLSX, con historial local de ejecuciones.
- Pruebas automatizadas de esquema/FTS5, busqueda y autenticacion.

**Fuera de alcance actual:**
- Scraper autenticado y descarga remota del proveedor.
- Calculo comercial final de precio publico (margen/IVA por rubro) y administracion de margenes.
- Gestion de stock/ubicaciones avanzada y alta/edicion de repuestos desde UI.

## Contexto operativo

- **Red:** intranet LAN. El servidor no depende de Internet para operar la consulta.
- **Servidor previsto:** Debian 12, Nginx + PHP-FPM + Laravel + SQLite 3 (FTS5), IP estatica alta sin gateway ni DNS (ej. `192.168.1.250/24`).
- **Clientes:** Windows 98/XP (IE6/IE8) y equipos modernos en la misma red.
- **Compatibilidad frontend obligatoria:** HTML 4.01 Transitional, CSS 2.1, sin JavaScript requerido, sin Vite/npm, sin CDN ni assets externos.
- **Base de datos:** SQLite local (`database/database.sqlite`) con FTS5 para busqueda rapida.
- **Especificacion normativa:** ver [`CONTEXTO.md`](CONTEXTO.md).

## Arquitectura y estructura relevante

Resumen de capas:
- **HTTP / rutas:** `routes/web.php` define consulta publica, login/logout admin y grupo `/admin` protegido por middleware `auth`.
- **Controladores:** `RepuestoController` (consulta/FTS) y `AuthController` (login/logout por sesion).
- **Persistencia:** migraciones SQLite para usuarios/cache/jobs y para `repuestos` + tabla virtual `repuestos_fts` con triggers de sincronizacion.
- **Vistas:** Blade que emiten HTML 4.01 Transitional con maquetacion por tablas; estilos en `public/css/app.css` (CSS 2.1).
- **Configuracion:** `.env`/`.env.example` para entorno local/LAN; `config/import.php` para la importacion local y la futura descarga remota.

Estructura principal:

```text
app/Http/Controllers/   Controladores (consulta y login admin)
app/Models/             Modelo User (auth nativa)
config/import.php       Contrato/config de ingesta (sin credenciales)
database/migrations/    Users/cache/jobs + repuestos + FTS5
database/seeders/       Seeder base (no crea admin real)
public/css/app.css      Estilos CSS 2.1 propios (sin CDN)
resources/views/        Vistas Blade (HTML 4.01 Transitional)
routes/web.php          Rutas web
tests/Feature/          Pruebas de catalogo, auth y esquema/FTS5
docs/                   Documentacion tecnica complementaria
CONTEXTO.md             Especificacion obligatoria del proyecto
```

Detalle ampliado: [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md).

## Requisitos

- PHP 8.2+ con extensiones: `pdo_sqlite`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `json`.
- Composer 2.x.
- SQLite 3 con soporte FTS5 (incluido en el build de SQLite usado por PHP habitualmente).
- No se requiere Node.js, npm ni Vite.

## Instalacion y ejecucion local

1. Instalar dependencias:

   ```bash
   composer install
   ```

2. Preparar entorno:

   ```bash
   copy .env.example .env   # Windows (Linux/macOS: cp .env.example .env)
   php artisan key:generate
   ```

   Revisar valores minimos en `.env`:

   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `DB_CONNECTION=sqlite`
   - `DB_DATABASE=database/database.sqlite`
   - `SESSION_DRIVER=file`
   - `APP_URL=http://localhost:8080` (local) o `http://192.168.1.250:8080` (LAN)

3. Crear base y ejecutar migraciones:

   ```bash
   php artisan migrate --force
   ```

   > `--force` es necesario porque `APP_ENV=production`.

4. Levantar el servidor de desarrollo:

   ```bash
   php artisan serve --host=127.0.0.1 --port=8080
   ```

   - Consulta: `http://127.0.0.1:8080/`
   - Login admin: `http://127.0.0.1:8080/admin/login`

## Creacion del usuario administrador

No existe usuario admin sembrado por defecto. Crear uno manualmente por consola (una sola vez), con una clave propia definida por el operador:

```bash
php artisan tinker --execute="App\Models\User::create(['name'=>'Admin','email'=>'admin@local.test','password'=>Illuminate\Support\Facades\Hash::make('DEFINIR_CLAVE_SEGURA')]);"
```

Notas:
- Reemplazar el correo y la clave por valores reales del entorno. No documentar ni versionar claves reales.
- La clave se almacena hasheada por Laravel (`password` casteado como `hashed`).
- Si el usuario ya existe, el comando fallara por unicidad de `email`.

## Rutas disponibles

| Metodo | Ruta | Auth | Descripcion |
|---|---|---|---|
| GET | `/` | No | Consulta de repuestos (busqueda FTS5). |
| GET | `/admin/login` | No (redirige a `/admin` si ya hay sesion) | Formulario de ingreso administrativo. |
| POST | `/admin/login` | No | Valida credenciales e inicia sesion. |
| POST | `/admin/logout` | Si (sesion activa) | Cierra sesion e invalida token CSRF. |
| GET | `/admin` | Si (`auth`) | Panel e historial de ejecuciones LCP. |
| POST | `/admin/lcp/download` | Si (`auth`, CSRF) | Validar (`mode=validate`) o descargar (`mode=download`) catalogo. |
| POST | `/admin/lcp/import` | Si (`auth`, CSRF) | Cargar e importar XLSX (maximo 50 MiB). |

## Modelo de datos y busqueda

### Tabla `repuestos`

Campos principales:
- `id` (PK)
- `proveedor` (string, parte de clave de negocio)
- `codigo_articulo` (string, parte de clave de negocio)
- `descripcion` (string, nullable)
- `precio_costo` (decimal 12,2, default 0)
- `rubro` (string, nullable)
- `ubicacion` (string, nullable)
- `created_at` / `updated_at`

Restriccion clave: `UNIQUE (proveedor, codigo_articulo)` (clave del upsert de importacion).

### Indice FTS5

- Tabla virtual: `repuestos_fts` (FTS5) sobre `proveedor`, `codigo_articulo`, `descripcion`, `rubro`, con `content='repuestos'` y `content_rowid='id'`.
- Sincronizacion: triggers `repuestos_ai`, `repuestos_ad`, `repuestos_au`.
- La busqueda arma tokens con prefijo (`token*`) y ejecuta `MATCH` con `ORDER BY rank` y limite de 100 resultados.

Detalle: [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md).

## Estructura real de `La Casa Del Paliers.xlsx` y mapeo

Fuente de ejemplo (solo lectura): `La Casa Del Paliers.xlsx` (raiz del repo).

- Hoja: `Sheet`
- Filas de datos validadas y cargadas: 26.199
- Cabecera (fila 1): `#`, `Codigo`, `Linea`, `Marca Vehiculo`, `Modelo Vehiculo`, `Marca Producto`, `Est.`, `Precio de Lista`, `Stock`

Mapeo implementado:

| Columna XLSX | Campo interno | Uso actual |
|---|---|---|
| `#` | Excluida | No se persiste. |
| `Codigo` | `codigo_articulo` | Parte de clave de negocio. |
| `Linea` | `linea`, `descripcion` | Se guarda en ambos campos. |
| `Marca Vehiculo` | `marca_vehiculo` | Dato de aplicacion. |
| `Modelo Vehiculo` | `modelo_vehiculo` | Dato de aplicacion. |
| `Marca Producto` | `marca_producto` | Marca del producto. |
| `Est.` | Excluida | No se persiste. |
| `Precio de Lista` | `precio_lista`, `precio_costo` | Precio fuente normalizado. |
| `Stock` | Excluida | No se persiste. |

Para este proveedor se usa `proveedor = "La Casa del Palier"` (constante configurable en `LCP_PROVEEDOR_NOMBRE`). La importacion validada contiene 26.199 filas de datos. Ejecutar `php artisan import:lcp`; agregar `--dry-run` para validar sin escribir. Detalle: [`docs/IMPORTACION_LCP.md`](docs/IMPORTACION_LCP.md).

## Descarga remota y panel LCP

El panel llama a `lcp:download` para validar/descargar el catalogo y a `import:lcp-xlsx` para importar el XLSX cargado. La descarga remota usa el contrato confirmado: `POST /api/auth/login` (`userName` y `password`), cookie `paliers.refresh` en un `CookieJar` en memoria, `POST /api/auth/refresh` y `GET /api/producto/GetWithLoadOptions` con Bearer; valida el JSON con `data` y los campos de negocio y genera localmente `storage/app/import/catalogo-lcp.xlsx` para el importador. `GET /api/producto/obtenerArchivoOfertas` es el volante PDF de ofertas, no el catalogo. Las credenciales solo se leen de `.env`. Vea [`docs/IMPORTACION_LCP.md`](docs/IMPORTACION_LCP.md) para el detalle del contrato.

Flujo previsto (alto nivel):
1. Un nodo extractor con Internet autentica contra el sitio del proveedor usando credenciales provistas por el dueno y cargadas solo por variables de entorno.
2. Descarga el catalogo JSON y genera el XLSX en una ruta local fuera de git (`storage/app/import/` o la definida por `LCP_DOWNLOAD_PATH`).
3. Normaliza encoding a UTF-8 y valida estructura/columnas.
4. Entrega el archivo al importador local ya implementado, que ejecuta el upsert por `(proveedor, codigo_articulo)`.
5. Copia la base SQLite actualizada al servidor LAN (flujo operativo a definir).

## Seguridad y manejo de credenciales

- No hay credenciales de terceros en codigo, commits ni documentacion. `.env.example` solo documenta nombres de variables (`LCP_*`) con valores vacios/placeholders.
- Las credenciales reales se cargan unicamente en el entorno del operador/servidor (fuera de git). No se deben pegar en tickets, logs ni capturas.
- Consultas SQL con Query Builder/Eloquent y parametros enlazados.
- Formularios POST protegidos con `@csrf`.
- Salida escapada en Blade (`{{ }}`); prohibido `{!! !!}` con datos externos.
- Validacion de entrada en login.
- Sesion por archivo/cookie; en LAN HTTP se usa `SESSION_SECURE_COOKIE=false` (ver CONTEXTO).
- Despliegue previsto con permisos estrictos: escritura solo en `storage/`, `bootstrap/cache/` y directorio de la base SQLite.

## Pruebas verificadas

Pruebas automatizadas (PHPUnit, SQLite en memoria):

```bash
php artisan test
```

Cobertura actual:
- `tests/Feature/CatalogoTest.php`: render de `/` y busqueda con resultado.
- `tests/Feature/AdminAuthTest.php`: redirect de `/admin` sin sesion, login valido/invalido, logout.
- `tests/Feature/RepuestosSchemaTest.php`: FTS5 devuelve fila insertada y UNIQUE `(proveedor, codigo_articulo)`.

Ejecucion verificada en esta actualizacion documental: `php artisan test` paso (9 tests, 18 assertions, OK).

## Decisiones abiertas y backlog T2

### Decisiones abiertas
- Confirmar si `Marca Producto` o el nombre fijo del proveedor va en `proveedor`.
- Definir si `Marca Vehiculo` / `Modelo Vehiculo` / `Stock` / `Est.` se agregan como columnas o tabla de aplicacion.
- Confirmar formato real de descarga (CSV vs XLSX) y endpoint/selector autenticado del proveedor.
- Definir regla de margen/IVA por rubro/proveedor y donde se configura.
- Definir politica para registros ausentes en una importacion (inactivar vs conservar).
- Definir estrategia de sincronizacion extractor -> servidor LAN (copia de SQLite, paquete de importacion, etc.).

### Backlog T2 (propuesto)
- Implementar autenticacion/descarga del scraper en nodo extractor (con secretos solo en entorno).
- Agregar normalizacion robusta de precios/encoding y manejo de errores de archivo.
- Agregar UI administrativa para importacion y configuracion de margenes.
- Calcular/mostrar `precio_publico` segun reglas de negocio (margen + IVA).
- Registrar auditoria de importaciones (sin datos sensibles).
- Hardening de despliegue (backup de SQLite, restore, monitoreo basico).

## Documentacion complementaria

- [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md)
- [`docs/OPERACIONES.md`](docs/OPERACIONES.md)
- [`docs/IMPORTACION_LCP.md`](docs/IMPORTACION_LCP.md)
- [`CONTEXTO.md`](CONTEXTO.md)
