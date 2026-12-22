<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class LcpCatalogDownloader
{
    private const MAX_BYTES = 52428800;

    public function download(?string $output = null, bool $dryRun = false): string
    {
        $username = (string) config('import.lcp.username');
        $password = (string) config('import.lcp.password');
        $url = trim((string) config('import.lcp.download_url'));
        if ($username === '' || $password === '') {
            throw new RuntimeException('Faltan LCP_USERNAME o LCP_PASSWORD en .env.');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https' || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            throw new RuntimeException('Configure LCP_DOWNLOAD_URL con el endpoint HTTPS de exportación confirmado por el proveedor.');
        }

        $response = Http::withBasicAuth($username, $password)->timeout(30)->get($url);
        if (!$response->successful()) {
            throw new RuntimeException('El servidor de catálogo respondió HTTP ' . $response->status() . '.');
        }
        $body = $response->body();
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            throw new RuntimeException('La descarga está vacía o supera el límite de 50 MiB.');
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $extension = '';
        $disposition = (string) $response->header('Content-Disposition');
        if (preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $match) === 1) {
            $extension = strtolower(pathinfo(rawurldecode(trim($match[1])), PATHINFO_EXTENSION));
        }
        if (!in_array($extension, ['csv', 'xlsx'], true)) {
            $extension = ['text/csv' => 'csv', 'application/csv' => 'csv', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx'][$contentType] ?? '';
        }
        $allowed = $extension === 'xlsx'
            ? ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream']
            : ['text/csv', 'application/csv', 'application/octet-stream'];
        if (!in_array($extension, ['csv', 'xlsx'], true) || !in_array($contentType, $allowed, true)) {
            throw new RuntimeException('Formato o MIME no permitido; se acepta CSV/XLSX válido.');
        }
        $this->validateHeaders($body, $extension);

        $directory = trim((string) config('import.lcp.download_path')) ?: storage_path('app/import');
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el directorio de importación.');
        }
        $target = $output ?: $directory . DIRECTORY_SEPARATOR . 'catalogo-lcp.' . $extension;
        if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== $extension) {
            throw new RuntimeException('La extensión de --output debe coincidir con el archivo remoto.');
        }
        if ($dryRun) { return $target; }
        $tmp = $target . '.tmp';
        if (file_put_contents($tmp, $body, LOCK_EX) === false) { throw new RuntimeException('No se pudo guardar la descarga.'); }
        if (!rename($tmp, $target)) { @unlink($tmp); throw new RuntimeException('No se pudo reemplazar el catálogo válido.'); }
        return $target;
    }

    private function validateHeaders(string $body, string $extension): void
    {
        $required = ['Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Precio de Lista'];
        if ($extension === 'csv') {
            $stream = fopen('php://temp', 'r+');
            if ($stream === false || fwrite($stream, $body) === false) { throw new RuntimeException('No se pudo leer el CSV.'); }
            rewind($stream);
            $headers = fgetcsv($stream);
            fclose($stream);
            if (!$headers) { throw new RuntimeException('CSV sin encabezados.'); }
            $headers = array_map(static fn ($v) => trim((string) $v, "\xEF\xBB\xBF \t\n\r\0\x0B\""), $headers);
        } else {
            $tmp = tempnam(sys_get_temp_dir(), 'lcp-');
            if ($tmp === false || file_put_contents($tmp, $body) === false) {
                if ($tmp !== false) { @unlink($tmp); }
                throw new RuntimeException('No se pudo validar el XLSX temporal.');
            }
            try {
                $zip = new \ZipArchive();
                if ($zip->open($tmp) !== true || $zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
                    throw new RuntimeException('El archivo XLSX no es un libro OpenXML válido.');
                }
                $zip->close();
                [$headers] = (new SimpleXlsxReader())->read($tmp);
            } finally { @unlink($tmp); }
        }
        foreach ($required as $header) {
            if (!in_array($header, $headers, true)) { throw new RuntimeException('Falta encabezado requerido: ' . $header . '.'); }
        }
    }
}
