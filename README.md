# Catalogo de Repuestos - Taller Seminara

Aplicacion interna (intranet LAN) para consultar repuestos de una casa de repuestos. Construida con Laravel + SQLite (FTS5), sin dependencias de frontend externas.

## Que es este proyecto

- **Consulta (solo lectura):** ruta `/` con buscador por codigo, descripcion, proveedor o rubro.
- **Administracion:** rutas `/admin/*` protegidas con autenticacion nativa de Laravel (sesion por cookie).
- **Base de datos:** SQLite local (`database/database.sqlite`) con indice FTS5 para busqueda rapida.
- **Sin Internet en el servidor:** pensado para correr en una PC Debian dentro de la LAN, sin gateway ni DNS (ver `CONTEXTO.md`).

## Requisitos

- PHP 8.2+ con extensiones: `pdo_sqlite`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `json`.
- Composer 2.x.
- SQLite 3 con soporte FTS5 (incluido en el build de SQLite usado por PHP).
- No se requiere Node.js, npm ni Vite.

## Estructura principal

```
app/Http/Controllers/   Controladores (consulta y login admin)
config/import.php       Contrato/config de ingesta (sin credenciales)
database/migrations/    Migraciones (users/cache/jobs + repuestos + FTS5)
public/css/app.css      Estilos CSS 2.1 propios (sin CDN)
resources/views/        Vistas Blade (HTML 4.01 Transitional)
routes/web.php          Rutas web
tests/Feature/          Pruebas de catalogo, auth y esquema/FTS5
CONTEXTO.md             Especificacion obligatoria del proyecto
```

## Como correr en local (desarrollo / verificacion)

1. Instalar dependencias (si no estan):

   ```bash
   composer install
   ```

2. Preparar entorno:

   ```bash
   copy .env.example .env   # Windows (o: cp .env.example .env)
   php artisan key:generate
   ```

   El `.env` ya viene configurado para SQLite y produccion local. Revisar:

   - `DB_CONNECTION=sqlite`
   - `DB_DATABASE=database/database.sqlite`
   - `SESSION_DRIVER=file`
   - `APP_URL=http://localhost:8080` (local) / `http://192.168.1.250:8080` (servidor LAN)

3. Crear la base y correr migraciones:

   ```bash
   php artisan migrate --force
   ```

   > `--force` es necesario porque `APP_ENV=production`.

4. Levantar el servidor:

   ```bash
   php artisan serve --host=127.0.0.1 --port=8080
   ```

   Abrir `http://127.0.0.1:8080/` (consulta) y `http://127.0.0.1:8080/admin/login` (admin).

5. Crear un usuario administrador (por consola, una sola vez):

   ```bash
   php artisan tinker --execute="App\Models\User::create(['name'=>'Admin','email'=>'admin@local.test','password'=>Illuminate\Support\Facades\Hash::make('CAMBIAR_ESTA_CLAVE')]);"
   ```

## Pruebas

```bash
php artisan test
```

Las pruebas usan SQLite en memoria (`phpunit.xml`) y cubren: render de `/`, busqueda FTS5, redirect de `/admin` sin sesion, login valido/invalido y restriccion UNIQUE `(proveedor, codigo_articulo)`.

## Notas de despliegue en Debian 12 (servidor LAN)

Resumen operativo (ver detalle en `CONTEXTO.md`):

- IP estatica alta sin gateway ni DNS (ej. `192.168.1.250/24`).
- Paquetes: `nginx`, `php8.2-fpm`, `php8.2-sqlite3`, `php8.2-mbstring`, `php8.2-xml`, `php8.2-curl`, `php8.2-zip`, `unzip`, `ufw`.
- Nginx escuchando en `0.0.0.0:8080` (HTTP plano, sin SSL). Configurar `charset utf-8;` en el bloque `server` y servir el `root` en `.../public` con `try_files $uri $uri/ /index.php?$query_string;`.
- UFW: permitir `8080/tcp` y `22/tcp` solo desde `192.168.1.0/24`.
- Permisos: propietario `www-data` sobre el proyecto; escritura solo en `storage/`, `bootstrap/cache/` y el directorio de `database/` (el archivo `.sqlite` debe ser escribible por `www-data`).
- En `.env` del servidor: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=http://192.168.1.250:8080`, `SESSION_SECURE_COOKIE=false`, `SESSION_DRIVER=file`.
- Sin Docker, sin Node, sin servicios pesados.

## Ingesta / actualizacion de precios (alcance futuro, contrato)

Objetivo de producto (para guiar el diseno): construir un scraper/integracion para `https://lacasadelpaliers.com.ar/` que, usando credenciales provistas por el dueno **pero nunca incluidas en codigo, logs, commits ni reportes**, inicie sesion y descargue el catalogo en CSV/XLSX para actualizar precios.

- **Esta etapa (T1) no implementa el scraper ni prueba credenciales reales.** Solo deja preparado el contrato/configuracion y separa el scaffold web de la futura ingesta.
- **Fuente de ejemplo:** `La Casa Del Paliers.xlsx` (en la raiz del repo, solo lectura). Columnas detectadas en la cabecera (fila 1):
  - `#` (indice interno del proveedor, no persistir como clave)
  - `Codigo` -> `codigo_articulo`
  - `Linea` -> `descripcion` (nombre/linea del articulo en este export)
  - `Marca Vehiculo` -> dato de aplicacion (no mapeado aun al esquema actual)
  - `Modelo Vehiculo` -> dato de aplicacion (no mapeado aun)
  - `Marca Producto` -> candidato a `proveedor`/marca (ver decisiones abiertas)
  - `Est.` -> estado/disponibilidad (no mapeado aun)
  - `Precio de Lista` -> `precio_costo` (precio fuente; el precio publico se calcula segun CONTEXTO §4)
  - `Stock` -> stock (no mapeado aun)
- **Mapeo minimo propuesto (upsert):** clave compuesta `(proveedor, codigo_articulo)` (ya implementada como UNIQUE). Para este proveedor: `proveedor = "La Casa del Palier"` (constante de importacion), `codigo_articulo = Codigo`, `descripcion = Linea`, `precio_costo = Precio de Lista` (normalizando coma/punto), `rubro`/`ubicacion` se preservan si ya existen (upsert no destructivo).
- **Contrato de config:** `config/import.php` lee credenciales/parametros solo desde variables de entorno (`LCP_*`). `.env.example` documenta las claves; los valores reales se cargan solo en el entorno del servidor/operador, fuera de git.
- **Flujo previsto (futuro):** job/comando artisan (ej. `php artisan import:lcp`) ejecutado desde una PC con Internet (nodo extractor) que (1) autentica contra el sitio con credenciales de entorno, (2) descarga CSV/XLSX a `storage/app/import/` (fuera de git), (3) normaliza encoding a UTF-8, (4) mapea columnas y hace upsert por `(proveedor, codigo_articulo)` actualizando precios sin borrar `ubicacion`, (5) registra resumen (altas/actualizados/omitidos) sin volcar credenciales ni datos sensibles al log. La base SQLite resultante se copia al servidor LAN.
- **Decisiones abiertas:** (a) confirmar si `Marca Producto` o el nombre fijo del proveedor va en `proveedor`; (b) si `Marca Vehiculo`/`Modelo Vehiculo`/`Stock`/`Est.` se agregan como columnas o tabla de aplicacion; (c) definir formato exacto de descarga (CSV vs XLSX) y selector/endpoint autenticado real; (d) regla de margen/IVA por rubro (CONTEXTO §4) y donde se configura; (e) politica de borrado (los ausentes del archivo se marcan inactivos o se conservan).

## Cumplimiento (CONTEXTO.md)

- **HTML 4.01 Transitional**: doctype y maquetacion con `<table>` en las vistas Blade.
- **CSS 2.1**: `public/css/app.css` local, sin flex/grid/variables CSS, colores hex, Arial/Verdana.
- **Sin Vite / sin npm**: se eliminaron `package.json`, `vite.config.js` y recursos JS/CSS de Vite; no hay `@vite` en las vistas.
- **Sin CDN / sin JS**: sin assets externos; formularios GET/POST clasicos.
- **Seguridad**: consultas con Query Builder (`DB`/Eloquent) y parametros enlazados; `@csrf` en todos los POST; escape `{{ }}` en vistas (prohibido `{!! !!}` con datos externos); validacion de entrada en login.
- **Encoding**: vistas servidas como UTF-8 (`meta http-equiv Content-Type`); para nginx agregar `charset utf-8;`.
- **Credenciales**: ninguna credencial de terceros se guarda en codigo ni en git; solo variables de entorno documentadas en `.env.example`.
