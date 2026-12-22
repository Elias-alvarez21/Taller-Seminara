<?php

namespace App\Services;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class LcpCatalogDownloader
{
    private const MAX_BYTES = 52428800;
    private const CATALOG_PATH = '/api/producto/GetWithLoadOptions';

    // Campos del JSON del portal -> cabeceras mapeadas por LcpXlsxImportService.
    private const FIELD_MAP = [
        'Codigo' => 'codigo',
        'Linea' => 'linea',
        'Marca Vehiculo' => 'marcaVehiculo',
        'Modelo Vehiculo' => 'modeloVehiculo',
        'Marca Producto' => 'nombreMarca',
        'Precio de Lista' => 'precio',
    ];

    public function __construct(private readonly LcpCatalogXlsxWriter $writer)
    {
    }

    public function download(?string $output = null, bool $dryRun = false): string
    {
        $username = (string) config('import.lcp.username');
        $password = (string) config('import.lcp.password');
        $loginUrl = trim((string) config('import.lcp.login_url'));
        $refreshUrl = trim((string) config('import.lcp.refresh_url'));
        $url = trim((string) config('import.lcp.download_url'));
        $tokenField = trim((string) config('import.lcp.access_token_field'));
        if ($username === '' || $password === '') {
            throw new RuntimeException('Faltan LCP_USERNAME o LCP_PASSWORD en .env.');
        }
        if ($tokenField === '') {
            throw new RuntimeException('Falta LCP_ACCESS_TOKEN_FIELD: configure la clave JSON confirmada que contiene el Bearer (no se infiere ni se inventa).');
        }
        foreach ([
            [$loginUrl, '/api/auth/login'],
            [$refreshUrl, '/api/auth/refresh'],
            [$url, self::CATALOG_PATH],
        ] as [$endpoint, $expectedPath]) {
            if (!$this->isPortalUrl($endpoint, $expectedPath)) {
                throw new RuntimeException('Configure los endpoints LCP como URLs HTTPS confirmadas del portal paliers.azurewebsites.net.');
            }
        }

        // In-memory only: the refresh cookie is never persisted or written to logs.
        $cookies = new CookieJar();
        $client = Http::withOptions(['cookies' => $cookies])->timeout(30)->acceptJson();
        $login = $client->post($loginUrl, ['userName' => $username, 'password' => $password]);
        if (!$login->successful()) {
            throw new RuntimeException('El inicio de sesión del portal respondió HTTP ' . $login->status() . '.');
        }
        $loginJson = $this->jsonBody($login, 'El inicio de sesión no devolvió JSON válido.');
        $refreshCookie = $cookies->getCookieByName('paliers.refresh');
        if ($refreshCookie === null) {
            throw new RuntimeException('El inicio de sesión no entregó la cookie HttpOnly paliers.refresh requerida.');
        }
        $cookieDomain = strtolower(ltrim((string) $refreshCookie->getDomain(), '.'));
        if ($cookieDomain !== '' && $cookieDomain !== 'paliers.azurewebsites.net') {
            throw new RuntimeException('La cookie paliers.refresh no pertenece al portal paliers.azurewebsites.net.');
        }

        $refresh = $client->send('POST', $refreshUrl);
        if (!$refresh->successful()) {
            throw new RuntimeException('La renovación de sesión respondió HTTP ' . $refresh->status() . '.');
        }
        $refreshJson = $this->jsonBody($refresh, 'La renovación de sesión no devolvió JSON válido.');
        $token = data_get($refreshJson, $tokenField);
        if (!is_string($token) || trim($token) === '' || preg_match('/[\r\n]/', $token) === 1) {
            $keys = is_array($refreshJson) ? implode(', ', array_keys($refreshJson)) : 'ninguna';
            throw new RuntimeException('Sin Bearer: claves ' . $keys . '; LCP_ACCESS_TOKEN_FIELD=' . $tokenField);
        }

        $response = $client->withToken(trim($token))->timeout(60)->get($url);
        if (!$response->successful()) {
            throw new RuntimeException('El servidor de catálogo respondió HTTP ' . $response->status() . '.');
        }
        $body = $response->body();
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            throw new RuntimeException('La descarga está vacía o supera el límite de 50 MiB.');
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if (!str_starts_with($contentType, 'application/json') && !str_ends_with($contentType, '+json')) {
            throw new RuntimeException('El catálogo remoto debe ser JSON; se recibió ' . ($contentType !== '' ? $contentType : 'un tipo desconocido') . '.');
        }
        $json = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($json)) {
            throw new RuntimeException('El catálogo remoto no devolvió JSON válido.');
        }
        if (!array_key_exists('data', $json) || !is_array($json['data']) || !array_is_list($json['data']) || count($json['data']) === 0) {
            throw new RuntimeException('El JSON del catálogo debe contener una lista no vacía en la clave data.');
        }

        $headers = array_keys(self::FIELD_MAP);
        $rows = $this->mapCatalogRows($json['data']);

        $directory = trim((string) config('import.lcp.download_path')) ?: storage_path('app/import');
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el directorio de importación.');
        }
        $target = $output ?: $directory . DIRECTORY_SEPARATOR . 'catalogo-lcp.xlsx';
        if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new RuntimeException('La extensión de --output debe ser .xlsx.');
        }
        if ($dryRun) {
            $tempBase = tempnam(sys_get_temp_dir(), 'lcp-dry-');
            if ($tempBase === false) {
                throw new RuntimeException('No se pudo crear un archivo temporal para validar el XLSX.');
            }
            @unlink($tempBase);
            $tempFile = $tempBase . '.xlsx';
            try {
                $this->writer->write($tempFile, $headers, $rows);
            } finally {
                if (is_file($tempFile)) {
                    @unlink($tempFile);
                }
            }
            return $target;
        }

        $tmp = $target . '.tmp';
        try {
            $this->writer->write($tmp, $headers, $rows);
            if (!rename($tmp, $target)) {
                throw new RuntimeException('No se pudo reemplazar el catálogo válido.');
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        return $target;
    }

    /**
     * @param array<int, mixed> $data
     * @return \Generator<int, array<int, mixed>>
     */
    private function mapCatalogRows(array $data): \Generator
    {
        $required = array_values(self::FIELD_MAP);
        foreach ($data as $index => $item) {
            if (!is_array($item)) {
                throw new RuntimeException('Fila ' . ($index + 1) . ' del catálogo JSON inválida.');
            }
            foreach ($required as $field) {
                if (!array_key_exists($field, $item)) {
                    throw new RuntimeException('Falta el campo de negocio ' . $field . ' en la fila ' . ($index + 1) . ' del catálogo JSON.');
                }
            }
            $codigo = $this->scalarText($item['codigo'], 'codigo', $index);
            if ($codigo === '') {
                throw new RuntimeException('Codigo vacío en la fila ' . ($index + 1) . ' del catálogo JSON.');
            }
            $precio = $item['precio'];
            if (!(is_int($precio) || is_float($precio)) || !is_finite((float) $precio) || (float) $precio < 0) {
                throw new RuntimeException('Precio inválido en la fila ' . ($index + 1) . ' del catálogo JSON.');
            }

            yield [
                $codigo,
                $this->scalarText($item['linea'], 'linea', $index),
                $this->scalarText($item['marcaVehiculo'], 'marcaVehiculo', $index),
                $this->scalarText($item['modeloVehiculo'], 'modeloVehiculo', $index),
                $this->scalarText($item['nombreMarca'], 'nombreMarca', $index),
                number_format((float) $precio, 2, '.', ''),
            ];
        }
    }

    private function scalarText(mixed $value, string $field, int $index): string
    {
        if ($value === null) {
            return '';
        }
        if (is_scalar($value)) {
            return trim((string) $value);
        }

        throw new RuntimeException('Campo ' . $field . ' no escalar en la fila ' . ($index + 1) . ' del catálogo JSON.');
    }

    private function isPortalUrl(string $url, string $expectedPath): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https'
            && strtolower((string) parse_url($url, PHP_URL_HOST)) === 'paliers.azurewebsites.net'
            && parse_url($url, PHP_URL_PATH) === $expectedPath
            && parse_url($url, PHP_URL_USER) === null
            && parse_url($url, PHP_URL_PASS) === null;
    }

    private function jsonBody($response, string $error): array
    {
        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if (!str_starts_with($contentType, 'application/json')) {
            throw new RuntimeException($error);
        }
        $json = $response->json();
        if (!is_array($json)) {
            throw new RuntimeException($error);
        }
        return $json;
    }
}
