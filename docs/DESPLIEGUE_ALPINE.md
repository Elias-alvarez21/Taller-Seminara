# Despliegue en Alpine Linux

Guia para desplegar Taller Seminara en una red local con Alpine Linux, nginx,
php-fpm 8.5 y SQLite. Los comandos se ejecutan desde una cuenta con permisos de
administracion, salvo donde se indica.

## 1. Paquetes

Alpine distribuye PHP y sus extensiones en paquetes separados. Instala las
extensiones que necesita la aplicacion y Laravel:

```sh
apk add nginx php85 php85-fpm php85-openssl php85-simplexml php85-pdo \
  php85-pdo_sqlite php85-mbstring php85-tokenizer php85-xml php85-dom \
  php85-fileinfo php85-curl composer git
```

`openssl`, `simplexml`, `pdo`, `pdo_sqlite` y `mbstring` son requisitos de la
aplicacion: se usan para cifrado, lectura del XLSX, SQLite y normalizacion de
texto. `tokenizer`, `xml`, `dom`, `fileinfo` y `curl` son extensiones requeridas
por componentes de Laravel y sus operaciones habituales. Si falta una
extension, Composer o la instalacion puede terminar, pero la aplicacion falla
al ejecutar la funcion que depende de ella.

## 2. Codigo y propiedad segura de Git

Clona el repositorio en `/var/www/repuestos`. Si Git avisa `dubious ownership`
porque el clon pertenece a otro usuario, registra el directorio:

```sh
git config --global --add safe.directory /var/www/repuestos
```

Instala las dependencias PHP desde la raiz del proyecto:

```sh
cd /var/www/repuestos
composer install --no-dev --optimize-autoloader
```

## 3. Configuracion de nginx

Crea `/etc/nginx/http.d/repuestos.conf` con este vhost. Sin un vhost habilitado,
nginx puede estar iniciado, pero no escucha en ningun puerto para la aplicacion.

```nginx
server {
    listen 80;
    server_name _;
    root /var/www/repuestos/public;
    index index.php index.html;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_pass 127.0.0.1:9000;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

Valida la configuracion y reinicia los servicios:

```sh
nginx -t
rc-service php-fpm85 restart
rc-service nginx restart
```

## 4. Permisos de escritura

El usuario que atiende PHP-FPM debe poder escribir en `storage/` y
`bootstrap/cache/`. En esta instalacion el usuario es `nobody`:

```sh
chown -R nobody:nobody /var/www/repuestos/storage /var/www/repuestos/bootstrap/cache
```

Si PHP-FPM usa otra cuenta, sustituye `nobody` por el usuario y grupo de ese
servicio. El resto del codigo puede permanecer propiedad de root u otro usuario.

## 5. Entorno de produccion

Crea `.env` desde el ejemplo y edita sus valores:

```sh
cd /var/www/repuestos
cp .env.example .env
```

Como minimo, configura estos valores. Usa la IP o el nombre real del servidor
en la LAN para que los enlaces a CSS y JavaScript funcionen desde otros equipos.
Las dos rutas LCP deben ser rutas absolutas del sistema de archivos; por ejemplo,
una ruta que empieza por `/` se interpreta desde la raiz del disco, no desde el
proyecto, asi que incluye `/var/www/repuestos` cuando corresponda.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=http://192.168.1.250
DB_CONNECTION=sqlite
DB_DATABASE=/var/www/repuestos/database/database.sqlite
LCP_DOWNLOAD_PATH=/var/www/repuestos/storage/app/import
LCP_XLSX_PATH=/var/www/repuestos/storage/app/import/catalogo-lcp.xlsx
```

Sustituye `192.168.1.250` por la IP o el host LAN real. Si quieres que la
importacion use el XLSX de la raiz del proyecto, deja `LCP_XLSX_PATH` vacio o
quita la variable; el valor predeterminado es
`/var/www/repuestos/La Casa Del Paliers.xlsx`. No guardes credenciales en la
documentacion ni en el repositorio.

## 6. Arranque y primera importacion

Sigue este orden desde la raiz del proyecto:

```sh
cd /var/www/repuestos
php artisan key:generate
php artisan config:clear
php artisan migrate --force
php artisan lcp:download
php artisan import:lcp-xlsx
```

Antes de ejecutar `lcp:download`, confirma que `LCP_DOWNLOAD_PATH` y
`LCP_XLSX_PATH` en `.env` correspondan a las rutas absolutas elegidas. El
comando de descarga deja el XLSX en el directorio de importacion configurado.
Luego abre `http://192.168.1.250/?ver_todo=1` desde un equipo de la LAN para
comprobar la pagina y sustituye la IP por la del servidor.

