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

## Cumplimiento (CONTEXTO.md)

- **HTML 4.01 Transitional**: doctype y maquetacion con `<table>` en las vistas Blade.
- **CSS 2.1**: `public/css/app.css` local, sin flex/grid/variables CSS, colores hex, Arial/Verdana.
- **Sin Vite / sin npm**: se eliminaron `package.json`, `vite.config.js` y recursos JS/CSS de Vite; no hay `@vite` en las vistas.
- **Sin CDN / sin JS**: sin assets externos; formularios GET/POST clasicos.
- **Seguridad**: consultas con Query Builder (`DB`/Eloquent) y parametros enlazados; `@csrf` en todos los POST; escape `{{ }}` en vistas (prohibido `{!! !!}` con datos externos); validacion de entrada en login.
- **Encoding**: vistas servidas como UTF-8 (`meta http-equiv Content-Type`); para nginx agregar `charset utf-8;`.
