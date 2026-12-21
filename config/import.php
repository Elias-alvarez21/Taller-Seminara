<?php

return [
    /*
    | Contrato de ingesta (futuro). NO implementar scraping aqui.
    | Las credenciales se proveen por variables de entorno del operador/servidor
    | y NUNCA se versionan ni se escriben en logs.
    */
    'lcp' => [
        'base_url' => env('LCP_BASE_URL', 'https://lacasadelpaliers.com.ar/'),
        'username' => env('LCP_USERNAME'),
        'password' => env('LCP_PASSWORD'),
        // Ruta local (fuera de git) donde el extractor deja el CSV/XLSX descargado.
        'download_path' => env('LCP_DOWNLOAD_PATH', storage_path('app/import')),
        // Nombre fijo usado como "proveedor" en la clave compuesta (proveedor,codigo_articulo).
        'proveedor_nombre' => env('LCP_PROVEEDOR_NOMBRE', 'La Casa del Palier'),
    ],

    // Mapeo de columnas del XLSX de ejemplo (cabecera fila 1) -> campos internos.
    // Ver README.md (seccion "Ingesta / actualizacion de precios").
    'lcp_column_map' => [
        'Codigo' => 'codigo_articulo',
        'Linea' => 'descripcion',
        'Precio de Lista' => 'precio_costo',
        // 'Marca Producto' => candidato a proveedor/marca (decision abierta)
        // 'Marca Vehiculo', 'Modelo Vehiculo', 'Est.', 'Stock' => no mapeados aun
    ],
];
