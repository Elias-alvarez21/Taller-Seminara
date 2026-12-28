# Operaciones (local y servidor LAN)

## 1. Ejecucion local (desarrollo/verificacion)

### Prerrequisitos
- PHP 8.2+ con extensiones: `pdo_sqlite`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `json`
- Composer 2.x
- SQLite 3 con FTS5

### Pasos
1. Instalar dependencias:
   ```bash
   composer install
   ```
2. Preparar entorno:
   ```bash
   copy .env.example .env   # Windows
   # cp .env.example .env   # Linux/macOS
   php artisan key:generate
   ```
3. Crear base y migrar:
   ```bash
   php artisan migrate --force
   ```
4. Levantar servidor:
   ```bash
   php artisan serve --host=127.0.0.1 --port=8080
   ```
5. Abrir:
   - `http://127.0.0.1:8080/` (consulta)
   - `http://127.0.0.1:8080/admin/login` (admin)

## 2. Acceso y layout administrativo

El seeder ya no crea un usuario administrador. Después de migrar la base, ejecuta `php artisan admin:create` desde la terminal local. El comando solicita nombre, correo, contraseña y confirmación; la contraseña se introduce de forma oculta, no como argumento del proceso, y debe tener al menos 12 caracteres.

El area administrativa usa el layout compartido de la aplicacion. De arriba hacia abajo, la pagina muestra:

- **Encabezado:** nombre Taller Seminara y subtitulo Consulta interna - Catalogo de Repuestos.
- **Navegacion:** enlaces Inicio y Administracion, alineados a la derecha.
- **Contenido:** area central con las acciones administrativas, mensajes y ejecuciones recientes.
- **Pie:** Catalogo interno. Precios sujetos a actualizacion.

## 3. Pruebas

```bash
php artisan test
```

Las pruebas usan SQLite en memoria (ver `phpunit.xml`).

## 4. Despliegue previsto en Debian 12 (LAN, sin Internet)

Resumen operativo (detalle normativo en `CONTEXTO.md`):

- IP estatica alta sin gateway ni DNS (ej. `192.168.1.250/24`).
- Paquetes: `nginx`, `php8.2-fpm`, `php8.2-sqlite3`, `php8.2-mbstring`, `php8.2-xml`, `php8.2-curl`, `php8.2-zip`, `unzip`, `ufw`.
- Nginx en `0.0.0.0:8080` (HTTP plano), `charset utf-8;`, `root` en `.../public` y `try_files $uri $uri/ /index.php?$query_string;`.
- UFW: permitir `8080/tcp` y `22/tcp` solo desde `192.168.1.0/24`.
- Permisos: propietario `www-data`; escritura solo en `storage/`, `bootstrap/cache/` y directorio de la base SQLite.
- `.env` servidor: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=http://192.168.1.250:8080`, `SESSION_SECURE_COOKIE=false`, `SESSION_DRIVER=file`.

## 5. Operacion y mantenimiento basico

- Backup: copiar `database/database.sqlite` con la app detenida o en ventana controlada.
- Logs: revisar `storage/logs/laravel.log` ante errores.
- Espacio: controlar crecimiento de logs y archivos temporales de importacion (futuro) en `storage/app/import/`.
- Actualizaciones de codigo: desplegar cambios, ejecutar `php artisan migrate --force` si hay migraciones, limpiar cache si aplica.

## 6. Notas de seguridad operativa

- No exponer el puerto 8080 fuera de la LAN.
- No habilitar debug en produccion.
- No usar credenciales reales en ejemplos o scripts versionados.
- Mantener el servidor sin gateway/DNS si se desea aislamiento total (segun CONTEXTO).

## 7. Actualización automática programada y snapshots

La programación de precios es opcional y se configura en `/admin` -> **Actualización automática de precios** (una fecha futura `YYYY-MM-DD HH:MM`, hora del servidor `config('app.timezone')`, o desactivada). Se persiste en `lcp_settings` dentro de `database/database.sqlite` y requiere `php artisan migrate --force` para crear `lcp_settings`, `repuestos.estado`, `repuestos_snapshots` y `repuestos_snapshot_items`.

El scheduler de Laravel ejecuta `php artisan lcp:auto-update` cada minuto segun `php artisan schedule:list`; es necesario disparar `php artisan schedule:run` desde el sistema operativo:

- **Windows (Programador de tareas):** tarea "LCP Schedule Run" con accion `php artisan schedule:run`, directorio de trabajo del proyecto y disparador cada 1 minuto (o cada 5 minutos si se acepta esa tolerancia), ejecutada por un usuario con escritura en `storage/` y `database/`.
- **Linux (cron):** `* * * * * cd /ruta/a/trevally && php artisan schedule:run >> /dev/null 2>&1`

Comprobacion sin efectos: `php artisan lcp:auto-update --dry-run`. El bloqueo `storage/app/lcp-admin.lock` es compartido con el panel; si hay una operacion manual en curso, la ejecucion automatica se omite y reintenta al minuto siguiente. En un servidor aislado sin Internet la descarga fallara y la fecha programada se conservara; la consulta local no se ve afectada.

Cada importacion guarda una copia previa de `repuestos` en `repuestos_snapshots` / `repuestos_snapshot_items` (ultimos 5) antes de modificar precios, en la misma transaccion. Para recuperar precios anteriores, identificar el `snapshot_id` y comparar o restaurar desde `repuestos_snapshot_items`. Los codigos que desaparecen del catalogo no se borran: quedan marcados `estado = 'No se encuentra'` con su ultimo precio, y la consulta `/` muestra `No se encuentra` tambien en celdas vacias. Las ejecuciones automaticas y de programacion se registran en `lcp_runs` sin credenciales ni mensajes de excepcion.
