# Importación LCP

## Descarga remota

`php artisan lcp:download` obtiene el catálogo mediante HTTPS y autenticación HTTP Basic. Configure `LCP_DOWNLOAD_URL` con la URL concreta de exportación que confirme el proveedor; esa URL todavía no está definida y no debe inferirse desde `LCP_BASE_URL`. El usuario y contraseña se proporcionan únicamente mediante `LCP_USERNAME` y `LCP_PASSWORD` en el entorno local, nunca en código, tests o Git.

La descarga acepta CSV o XLSX hasta 50 MiB, valida el tipo de contenido y los seis encabezados de negocio, y guarda `storage/app/import/catalogo-lcp.csv` o `.xlsx`. Esa ruta está ignorada por Git. `--output=/ruta/archivo.csv|xlsx` permite elegir otro destino y `--dry-run` descarga y valida sin guardar.

```sh
php artisan lcp:download --dry-run
php artisan lcp:download
```

No hay endpoint concreto configurado ni se ejecuta una cuenta real durante esta fase. Los tests simulan el servidor HTTP y usan credenciales ficticias.

## Importación XLSX

El importador actual acepta XLSX. Para un archivo descargado XLSX, ejecute:

```sh
php artisan import:lcp-xlsx --file="storage/app/import/catalogo-lcp.xlsx" --dry-run
php artisan import:lcp-xlsx --file="storage/app/import/catalogo-lcp.xlsx"
```

Revise el dry-run antes de aplicar cambios. Si el proveedor entrega CSV, conviértalo a XLSX usando una herramienta local y verifique los encabezados antes de invocar el importador; no se importa CSV directamente.

El importador conserva `Codigo`, `Linea`, `Marca Vehiculo`, `Modelo Vehiculo`, `Marca Producto` y `Precio de Lista`, y omite `#`, `Est.` y `Stock`. Actualiza por `(proveedor, codigo_articulo)` y preserva campos locales como `ubicacion`.

## Variables de entorno

```dotenv
LCP_DOWNLOAD_URL=
LCP_USERNAME=
LCP_PASSWORD=
LCP_DOWNLOAD_PATH=storage/app/import
```

`LCP_DOWNLOAD_URL` debe ser el endpoint HTTPS de exportación confirmado por el proveedor. No coloque credenciales reales en `.env.example`, documentación versionada, tests ni logs.
