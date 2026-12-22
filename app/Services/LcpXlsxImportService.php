<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class LcpXlsxImportService
{
    public const EXPECTED_HEADERS = [
        'Codigo',
        'Linea',
        'Marca Vehiculo',
        'Modelo Vehiculo',
        'Marca Producto',
        'Precio de Lista',
    ];

    public const EXCLUDED_HEADERS = ['#', 'Est.', 'Stock'];

    /** @var SimpleXlsxReader */
    private $reader;

    public function __construct(?SimpleXlsxReader $reader = null)
    {
        $this->reader = $reader ?: new SimpleXlsxReader();
    }

    /**
     * @return array{file:string,proveedor:string,rows_total:int,imported:int,created:int,updated:int,skipped:int,errors:array<int,string>}
     */
    public function import(string $path, ?string $proveedor = null, bool $dryRun = false): array
    {
        $resolvedPath = $this->resolvePath($path);
        $proveedorNombre = trim((string) ($proveedor ?: config('import.lcp.proveedor_nombre', 'La Casa del Palier')));
        if ($proveedorNombre === '') {
            throw new InvalidArgumentException('El nombre de proveedor no puede quedar vacio.');
        }

        list($headers, $rows) = $this->reader->read($resolvedPath);
        $map = $this->mapHeaders($headers);

        $stats = array(
            'file' => $resolvedPath,
            'proveedor' => $proveedorNombre,
            'rows_total' => 0,
            'imported' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => array(),
        );

        $run = function () use ($rows, $map, $proveedorNombre, $dryRun, &$stats): void {
            $now = now();
            $index = 0;
            foreach ($rows as $row) {
                $excelRow = $index + 2;
                $index++;
                $stats['rows_total']++;

                try {
                    $record = $this->mapRow($row, $map, $proveedorNombre);
                    if ($record === null) {
                        $stats['skipped']++;
                        continue;
                    }

                    $existing = DB::table('repuestos')
                        ->select('id')
                        ->where('proveedor', $proveedorNombre)
                        ->where('codigo_articulo', $record['codigo_articulo'])
                        ->first();

                    if ($existing) {
                        $stats['updated']++;
                        if (!$dryRun) {
                            DB::table('repuestos')
                                ->where('id', $existing->id)
                                ->update(array(
                                    'descripcion' => $record['descripcion'],
                                    'linea' => $record['linea'],
                                    'marca_vehiculo' => $record['marca_vehiculo'],
                                    'modelo_vehiculo' => $record['modelo_vehiculo'],
                                    'marca_producto' => $record['marca_producto'],
                                    'precio_lista' => $record['precio_lista'],
                                    'precio_costo' => $record['precio_costo'],
                                    'updated_at' => $now,
                                ));
                        }
                    } else {
                        $stats['created']++;
                        if (!$dryRun) {
                            DB::table('repuestos')->insert(array(
                                'proveedor' => $proveedorNombre,
                                'codigo_articulo' => $record['codigo_articulo'],
                                'descripcion' => $record['descripcion'],
                                'linea' => $record['linea'],
                                'marca_vehiculo' => $record['marca_vehiculo'],
                                'modelo_vehiculo' => $record['modelo_vehiculo'],
                                'marca_producto' => $record['marca_producto'],
                                'precio_lista' => $record['precio_lista'],
                                'precio_costo' => $record['precio_costo'],
                                'rubro' => null,
                                'ubicacion' => null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ));
                        }
                    }

                    $stats['imported']++;
                } catch (\Throwable $e) {
                    $stats['skipped']++;
                    $stats['errors'][] = 'Fila ' . $excelRow . ': ' . $e->getMessage();
                }
            }
        };

        if ($dryRun) {
            $run();
        } else {
            DB::transaction($run);
        }

        return $stats;
    }

    /**
     * @param array<int, string> $headers
     * @return array<string, int>
     */
    public function mapHeaders(array $headers): array
    {
        $index = array();
        foreach ($headers as $i => $header) {
            $normalized = $this->normalizeHeader($header);
            if ($normalized !== '') {
                $index[$normalized] = $i;
            }
        }

        $missing = array();
        foreach (self::EXPECTED_HEADERS as $expected) {
            if (!array_key_exists($this->normalizeHeader($expected), $index)) {
                $missing[] = $expected;
            }
        }

        if (count($missing) > 0) {
            throw new RuntimeException(
                'Faltan columnas requeridas en el XLSX: ' . implode(', ', $missing)
                . '. Encabezados encontrados: ' . implode(', ', $headers)
            );
        }

        $map = array();
        foreach (self::EXPECTED_HEADERS as $expected) {
            $map[$expected] = $index[$this->normalizeHeader($expected)];
        }

        return $map;
    }

    /**
     * @param array<int, mixed> $row
     * @param array<string, int> $map
     * @return array<string, mixed>|null
     */
    public function mapRow(array $row, array $map, string $proveedorNombre): ?array
    {
        $codigo = $this->stringValue($this->valueAt($row, $map['Codigo']));
        $linea = $this->stringValue($this->valueAt($row, $map['Linea']));
        $marcaVehiculo = $this->stringValue($this->valueAt($row, $map['Marca Vehiculo']));
        $modeloVehiculo = $this->stringValue($this->valueAt($row, $map['Modelo Vehiculo']));
        $marcaProducto = $this->stringValue($this->valueAt($row, $map['Marca Producto']));
        $precio = $this->normalizePrice($this->valueAt($row, $map['Precio de Lista']));

        $allEmpty = $codigo === '' && $linea === '' && $marcaVehiculo === '' && $modeloVehiculo === '' && $marcaProducto === '' && $precio === null;
        if ($allEmpty) {
            return null;
        }

        if ($codigo === '') {
            throw new InvalidArgumentException('Codigo vacio.');
        }

        if ($precio === null) {
            throw new InvalidArgumentException('Precio de Lista invalido o vacio para codigo ' . $codigo . '.');
        }

        return array(
            'proveedor' => $proveedorNombre,
            'codigo_articulo' => $codigo,
            'descripcion' => $linea !== '' ? $linea : null,
            'linea' => $linea !== '' ? $linea : null,
            'marca_vehiculo' => $marcaVehiculo !== '' ? $marcaVehiculo : null,
            'modelo_vehiculo' => $modeloVehiculo !== '' ? $modeloVehiculo : null,
            'marca_producto' => $marcaProducto !== '' ? $marcaProducto : null,
            'precio_lista' => $precio,
            'precio_costo' => $precio,
        );
    }

    /**
     * @param array<int, mixed> $row
     */
    private function valueAt(array $row, int $index): mixed
    {
        return array_key_exists($index, $row) ? $row[$index] : null;
    }

    private function stringValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            $string = (string) $value;
            if (preg_match('/^(\d+)\.0+$/', $string, $m) === 1) {
                return $m[1];
            }
            return trim($string);
        }
        $string = trim((string) $value);
        if (preg_match('/^(\d+)\.0+$/', $string, $m) === 1) {
            return $m[1];
        }
        return $string;
    }

    public function normalizePrice(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            if (!is_finite((float) $value) || (float) $value < 0) {
                return null;
            }
            return number_format((float) $value, 2, '.', '');
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $clean = preg_replace('/[\s\$]/u', '', $raw);
        if ($clean === null || $clean === '' || $clean === '-') {
            return null;
        }

        $hasComma = strpos($clean, ',') !== false;
        $hasDot = strpos($clean, '.') !== false;

        if ($hasComma && $hasDot) {
            $lastComma = strrpos($clean, ',');
            $lastDot = strrpos($clean, '.');
            if ($lastComma !== false && $lastDot !== false && $lastComma > $lastDot) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasComma) {
            $parts = explode(',', $clean);
            $last = end($parts);
            if (count($parts) === 2 && $last !== false && strlen($last) <= 2) {
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasDot) {
            $parts = explode('.', $clean);
            $last = end($parts);
            if (!(count($parts) === 2 && $last !== false && strlen($last) <= 2)) {
                $clean = str_replace('.', '', $clean);
            }
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $clean) !== 1) {
            return null;
        }

        $number = (float) $clean;
        if (!is_finite($number) || $number < 0) {
            return null;
        }

        return number_format($number, 2, '.', '');
    }

    public function normalizeHeader(string $header): string
    {
        $normalized = trim(mb_strtolower($header));
        $normalized = str_replace(array('á', 'é', 'í', 'ó', 'ú', 'ü', 'ñ'), array('a', 'e', 'i', 'o', 'u', 'u', 'n'), $normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized);
        return $normalized === null ? '' : $normalized;
    }

    private function resolvePath(string $path): string
    {
        $candidate = trim($path);
        if ($candidate === '') {
            throw new InvalidArgumentException('Debe indicar la ruta del archivo XLSX.');
        }

        if (!preg_match('/^[A-Za-z]:[\\\\\/]/', $candidate) && substr($candidate, 0, 1) !== '/' && substr($candidate, 0, 2) !== '\\\\') {
            $candidate = base_path($candidate);
        }

        $real = realpath($candidate);
        if ($real === false || !is_file($real)) {
            throw new InvalidArgumentException('No se encontro el archivo XLSX: ' . $path);
        }

        return $real;
    }
}
