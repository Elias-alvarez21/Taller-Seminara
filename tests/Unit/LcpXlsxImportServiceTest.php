<?php

namespace Tests\Unit;

use App\Services\LcpXlsxImportService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class LcpXlsxImportServiceTest extends TestCase
{
    public function test_normalize_price_accepts_common_formats(): void
    {
        $service = new LcpXlsxImportService();

        $this->assertSame('53692.38', $service->normalizePrice(53692.38));
        $this->assertSame('53692.38', $service->normalizePrice('53692.38'));
        $this->assertSame('53692.38', $service->normalizePrice('53.692,38'));
        $this->assertSame('53692.38', $service->normalizePrice('53,692.38'));
        $this->assertSame('53692.00', $service->normalizePrice('53692'));
        $this->assertSame('0.00', $service->normalizePrice('0'));
        $this->assertNull($service->normalizePrice(''));
        $this->assertNull($service->normalizePrice(null));
        $this->assertNull($service->normalizePrice('abc'));
    }

    public function test_map_headers_requires_business_columns_and_ignores_extras(): void
    {
        $service = new LcpXlsxImportService();

        $map = $service->mapHeaders([
            '#', 'Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Est.', 'Precio de Lista', 'Stock',
        ]);

        $this->assertSame(1, $map['Codigo']);
        $this->assertSame(2, $map['Linea']);
        $this->assertSame(7, $map['Precio de Lista']);
    }

    public function test_map_headers_fails_when_required_column_missing(): void
    {
        $service = new LcpXlsxImportService();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Faltan columnas requeridas');
        $service->mapHeaders(['Codigo', 'Linea', 'Marca Vehiculo']);
    }

    public function test_map_row_excludes_number_est_stock_and_maps_business_fields(): void
    {
        $service = new LcpXlsxImportService();
        $headers = ['#', 'Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Est.', 'Precio de Lista', 'Stock'];
        $map = $service->mapHeaders($headers);

        $row = [33304, '009-NC06002', 'HORQUILLA FIJA', 'AGRALE', '1600', 'NAKATA', 2, 53692.38, 2];
        $mapped = $service->mapRow($row, $map, 'La Casa del Palier');

        $this->assertNotNull($mapped);
        $this->assertSame('La Casa del Palier', $mapped['proveedor']);
        $this->assertSame('009-NC06002', $mapped['codigo_articulo']);
        $this->assertSame('HORQUILLA FIJA', $mapped['descripcion']);
        $this->assertSame('HORQUILLA FIJA', $mapped['linea']);
        $this->assertSame('AGRALE', $mapped['marca_vehiculo']);
        $this->assertSame('1600', $mapped['modelo_vehiculo']);
        $this->assertSame('NAKATA', $mapped['marca_producto']);
        $this->assertSame('53692.38', $mapped['precio_lista']);
        $this->assertSame('53692.38', $mapped['precio_costo']);
        $this->assertArrayNotHasKey('#', $mapped);
        $this->assertArrayNotHasKey('Est.', $mapped);
        $this->assertArrayNotHasKey('Stock', $mapped);
    }

    public function test_map_row_rejects_empty_code(): void
    {
        $service = new LcpXlsxImportService();
        $map = $service->mapHeaders(['Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Precio de Lista']);

        $this->expectException(InvalidArgumentException::class);
        $service->mapRow(['', 'HORQUILLA', 'AGRALE', '1600', 'NAKATA', 100], $map, 'LCP');
    }
}
