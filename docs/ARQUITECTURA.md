# Arquitectura (T1 scaffold-base)

## Resumen

La aplicacion es un monolito Laravel pequeno, orientado a lectura rapida en intranet. Prioriza simplicidad operativa, compatibilidad legacy (HTML 4.01/CSS 2.1) y consultas rapidas sobre SQLite con FTS5.

## Componentes

### Rutas (`routes/web.php`)

- `GET /` -> `RepuestoController@index` (consulta publica)
- `GET /admin/login` -> `AuthController@showLogin` (formulario login)
- `POST /admin/login` -> `AuthController@login` (autenticacion)
- `POST /admin/logout` -> `AuthController@logout` (cierre de sesion)
- `GET /admin` (middleware `auth`) -> vista `admin.index` (panel base)

### Controladores

- `App\Http\Controllers\RepuestoController`
  - Recibe `q` por query string.
  - Normaliza/arma tokens para FTS5 (`buildFtsMatch`): separa por espacios, elimina caracteres no alfanumericos (salvo `_` y `-`) y agrega sufijo `*` para prefijo.
  - Ejecuta consulta con `DB::select` y parametros enlazados (`MATCH ?`).
  - Retorna `home` con `q` y resultados (maximo 100).

- `App\Http\Controllers\AuthController`
  - Muestra login (o redirige si ya hay sesion).
  - Valida credenciales (`email` requerido/email, `password` requerido).
  - Usa `Auth::attempt` + regeneracion de sesion.
  - Logout invalida sesion y regenera token CSRF.

### Modelo

- `App\Models\User`: modelo autenticable Eloquent estandar.
  - `fillable`: `name`, `email`, `password`.
  - `hidden`: `password`, `remember_token`.
  - `casts`: `password => hashed`.

### Base de datos

Migraciones relevantes:
- `0001_01_01_000000_create_users_table.php`: `users`, `password_reset_tokens`, `sessions`.
- `0001_01_01_000001_create_cache_table.php`: `cache`, `cache_locks`.
- `0001_01_01_000002_create_jobs_table.php`: `jobs`, `job_batches`, `failed_jobs`.
- `2026_01_01_000003_create_repuestos_table.php`: tabla de negocio `repuestos`.
- `2026_01_01_000004_create_repuestos_fts_table.php`: FTS5 + triggers de sincronizacion.

#### Esquema `repuestos`

- `id` (PK autoincremental)
- `proveedor` (string, not null)
- `codigo_articulo` (string, not null)
- `descripcion` (string, nullable)
- `precio_costo` (decimal 12,2, default 0)
- `rubro` (string, nullable)
- `ubicacion` (string, nullable)
- `timestamps`
- UNIQUE `(proveedor, codigo_articulo)`

#### FTS5 (`repuestos_fts`)

- Definicion: `USING fts5(proveedor, codigo_articulo, descripcion, rubro, content='repuestos', content_rowid='id')`
- Triggers:
  - `repuestos_ai` (AFTER INSERT): inserta en FTS.
  - `repuestos_ad` (AFTER DELETE): borra entrada FTS (`delete` command).
  - `repuestos_au` (AFTER UPDATE): borra + inserta para mantener indice consistente.

Campos indexados para busqueda: proveedor, codigo, descripcion, rubro. `ubicacion` y `precio_costo` no se indexan en FTS (se leen desde `repuestos`).

### Vistas y frontend

- Layout base: `resources/views/layouts/app.blade.php`
  - `DOCTYPE HTML 4.01 Transitional`
  - `meta http-equiv="Content-Type" content="text/html; charset=UTF-8"`
  - Maquetacion por `<table>`
  - CSS local: `{{ asset('css/app.css') }}`
- Vistas:
  - `home.blade.php`: formulario GET de busqueda y tabla de resultados.
  - `auth/login.blade.php`: formulario POST con `@csrf`.
  - `admin/index.blade.php`: estado de sesion y logout POST con `@csrf`.
- Estilos: `public/css/app.css` (CSS 2.1 simple; sin flex/grid/variables/animaciones).

## Flujo de consulta

1. Usuario abre `/` y envia `q` por GET.
2. Controlador tokeniza `q` y construye expresion FTS con prefijos.
3. SQLite ejecuta `MATCH` sobre `repuestos_fts` y joinea `repuestos` por `rowid`.
4. Se devuelven hasta 100 filas ordenadas por `rank`.
5. La vista renderiza estado vacio, sin resultados o tabla.

## Consideraciones de seguridad

- SQL parametrizado (`?`) en busqueda FTS.
- CSRF en formularios POST.
- Escape por defecto en Blade.
- Sesiones regeneradas en login; invalidacion en logout.
- Sin credenciales del proveedor en el repositorio.

## Limites conocidos del scaffold

- No hay ABM de repuestos ni importacion en UI.
- No hay roles/permisos granulares (solo usuario autenticado).
- No hay calculo de precio publico (margen/IVA) implementado.
- El panel admin es placeholder.
