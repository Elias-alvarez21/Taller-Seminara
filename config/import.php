<?php

$portal = 'https://paliers.azurewebsites.net';
$downloadUrl = env('LCP_DOWNLOAD_URL');
// Un valor heredado de la fase de investigacion (raiz del portal) no apunta al recurso confirmado.
if (!is_string($downloadUrl) || trim($downloadUrl) === '' || rtrim(trim($downloadUrl), '/') === $portal) {
    $downloadUrl = $portal . '/api/producto/GetWithLoadOptions';
}

// Una ruta relativa se resuelve contra la raiz del proyecto: el cwd difiere entre
// CLI (raiz del proyecto) y php-fpm (directorio del script), y con una ruta relativa
// el scraper intentaba mkdir() en un directorio sin permisos de escritura para www-data.
$downloadPath = trim((string) env('LCP_DOWNLOAD_PATH', ''));
if ($downloadPath === '') {
    $downloadPath = storage_path('app/import');
} elseif (!str_starts_with($downloadPath, '/') && preg_match('/^[A-Za-z]:[\\\\\/]/', $downloadPath) !== 1) {
    $downloadPath = base_path($downloadPath);
}

return [
    /*
    | Contrato de ingesta LCP (local, automatizable).
    | Las credenciales del sitio del proveedor se leen solo de variables de entorno
    | y NUNCA se versionan ni se escriben en logs.
    */
    'lcp' => [
        'base_url' => env('LCP_BASE_URL', 'https://lacasadelpaliers.com.ar/'),
        'username' => env('LCP_USERNAME'),
        'password' => env('LCP_PASSWORD'),
        // Contrato confirmado por evidencia sanitizada de DevTools y derivado del bundle del cliente.
        'login_url' => env('LCP_LOGIN_URL', $portal . '/api/auth/login'),
        'refresh_url' => env('LCP_REFRESH_URL', $portal . '/api/auth/refresh'),
        // Catalogo tabular en JSON confirmado (~26.205 filas). Se convierte localmente a XLSX.
        // /api/producto/obtenerArchivoOfertas es el volante PDF de ofertas, NO el catalogo.
        'download_url' => $downloadUrl,
        // RespuestaSesion.AccessToken del bundle con serialización camelCase; configurable si cambia.
        'access_token_field' => env('LCP_ACCESS_TOKEN_FIELD', 'accessToken'),
        // Ruta local (fuera de git) donde se deja el XLSX descargado/manual.
        'download_path' => $downloadPath,
        // Nombre fijo usado como "proveedor" en la clave compuesta (proveedor,codigo_articulo).
        'proveedor_nombre' => env('LCP_PROVEEDOR_NOMBRE', 'La Casa del Palier'),
        // Archivo XLSX local por defecto para la importacion.
        'xlsx_path' => env('LCP_XLSX_PATH') ?: base_path('La Casa Del Paliers.xlsx'),
    ],

    // Mapeo de columnas del XLSX (cabecera fila 1) -> campos internos.
    // Columnas de negocio conservadas: Codigo, Linea, Marca Vehiculo, Modelo Vehiculo, Marca Producto, Precio de Lista.
    // Columnas excluidas explicitamente: #, Est., Stock.
    'lcp_column_map' => [
        'Codigo' => 'codigo_articulo',
        'Linea' => 'linea', // tambien se copia a descripcion para compatibilidad con la busqueda actual
        'Marca Vehiculo' => 'marca_vehiculo',
        'Modelo Vehiculo' => 'modelo_vehiculo',
        'Marca Producto' => 'marca_producto',
        'Precio de Lista' => 'precio_lista', // tambien se copia a precio_costo
    ],
    'lcp_excluded_columns' => ['#', 'Est.', 'Stock'],
];
