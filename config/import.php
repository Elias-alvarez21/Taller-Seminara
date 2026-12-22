<?php

return [
    /*
    | Contrato de ingesta LCP (local, automatizable).
    | Las credenciales del sitio del proveedor se dejan solo como contrato futuro
    | y NUNCA se versionan ni se escriben en logs.
    */
    'lcp' => [
        'base_url' => env('LCP_BASE_URL', 'https://lacasadelpaliers.com.ar/'),
        'username' => env('LCP_USERNAME'),
        'password' => env('LCP_PASSWORD'),
        'download_url' => env('LCP_DOWNLOAD_URL'),
        // Ruta local (fuera de git) donde se deja el XLSX descargado/manual.
        'download_path' => env('LCP_DOWNLOAD_PATH', storage_path('app/import')),
        // Nombre fijo usado como "proveedor" en la clave compuesta (proveedor,codigo_articulo).
        'proveedor_nombre' => env('LCP_PROVEEDOR_NOMBRE', 'La Casa del Palier'),
        // Archivo XLSX local por defecto para la importacion.
        'xlsx_path' => env('LCP_XLSX_PATH', base_path('La Casa Del Paliers.xlsx')),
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
