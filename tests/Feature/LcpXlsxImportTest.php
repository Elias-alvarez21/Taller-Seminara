<?php

namespace Tests\Feature;

use App\Services\LcpXlsxImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class LcpXlsxImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_imports_required_columns_excludes_extra_columns_and_is_idempotent(): void
    {
        $path = $this->makeXlsx([
            ['#', 'Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Est.', 'Precio de Lista', 'Stock'],
            [33304, '009-NC06002', 'HORQUILLA FIJA', 'AGRALE', '1600', 'NAKATA', 2, 53692.38, 2],
            [33302, '007-NC08006', 'HORQUILLA DESLIZANTE', 'AGRALE', '1600', 'NAKATA', 43, '110285,65', 1],
            ['', '', '', '', '', '', '', '', ''],
        ]);

        $service = new LcpXlsxImportService();
        $stats = $service->import($path, 'La Casa del Palier');

        $this->assertSame(3, $stats['rows_total']);
        $this->assertSame(2, $stats['imported']);
        $this->assertSame(2, $stats['created']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertCount(0, $stats['errors']);

        $row = DB::table('repuestos')->where('codigo_articulo', '009-NC06002')->first();
        $this->assertNotNull($row);
        $this->assertSame('La Casa del Palier', $row->proveedor);
        $this->assertSame('HORQUILLA FIJA', $row->descripcion);
        $this->assertSame('HORQUILLA FIJA', $row->linea);
        $this->assertSame('AGRALE', $row->marca_vehiculo);
        $this->assertSame('1600', $row->modelo_vehiculo);
        $this->assertSame('NAKATA', $row->marca_producto);
        $this->assertEquals(53692.38, (float) $row->precio_lista);
        $this->assertEquals(53692.38, (float) $row->precio_costo);
        $this->assertNull($row->ubicacion);

        $this->assertDatabaseCount('repuestos', 2);
        $columns = DB::getSchemaBuilder()->getColumnListing('repuestos');
        $this->assertNotContains('stock', $columns);
        $this->assertNotContains('est', $columns);
        $this->assertNotContains('numero', $columns);

        $stats2 = $service->import($path, 'La Casa del Palier');
        $this->assertSame(2, $stats2['imported']);
        $this->assertSame(0, $stats2['created']);
        $this->assertSame(2, $stats2['updated']);
        $this->assertDatabaseCount('repuestos', 2);
    }

    public function test_update_preserves_ubicacion_and_local_fields_not_in_xlsx(): void
    {
        DB::table('repuestos')->insert([
            'proveedor' => 'La Casa del Palier',
            'codigo_articulo' => '009-NC06002',
            'descripcion' => 'VIEJO',
            'linea' => 'VIEJO',
            'marca_vehiculo' => 'X',
            'modelo_vehiculo' => 'Y',
            'marca_producto' => 'Z',
            'precio_lista' => 10.00,
            'precio_costo' => 10.00,
            'rubro' => 'Frenos',
            'ubicacion' => 'A-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $path = $this->makeXlsx([
            ['Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Precio de Lista'],
            ['009-NC06002', 'HORQUILLA FIJA', 'AGRALE', '1600', 'NAKATA', 53692.38],
        ]);

        $service = new LcpXlsxImportService();
        $stats = $service->import($path, 'La Casa del Palier');

        $this->assertSame(1, $stats['updated']);
        $row = DB::table('repuestos')->where('codigo_articulo', '009-NC06002')->first();
        $this->assertSame('A-1', $row->ubicacion);
        $this->assertSame('Frenos', $row->rubro);
        $this->assertSame('HORQUILLA FIJA', $row->linea);
        $this->assertEquals(53692.38, (float) $row->precio_lista);
    }

    public function test_artisan_command_imports_xlsx(): void
    {
        $path = $this->makeXlsx([
            ['Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Precio de Lista'],
            ['009-NC06002', 'HORQUILLA FIJA', 'AGRALE', '1600', 'NAKATA', 53692.38],
        ]);

        $this->artisan('import:lcp-xlsx', ['--file' => $path, '--proveedor' => 'La Casa del Palier'])
            ->expectsOutputToContain('Importacion completada.')
            ->expectsOutputToContain('Creadas: 1')
            ->assertExitCode(0);

        $this->assertDatabaseHas('repuestos', [
            'proveedor' => 'La Casa del Palier',
            'codigo_articulo' => '009-NC06002',
            'marca_producto' => 'NAKATA',
        ]);
    }

    public function test_invalid_headers_fail_with_clear_message(): void
    {
        $path = $this->makeXlsx([
            ['Codigo', 'Linea', 'Precio de Lista'],
            ['X', 'Y', 10],
        ]);

        $this->artisan('import:lcp-xlsx', ['--file' => $path])
            ->expectsOutputToContain('Faltan columnas requeridas')
            ->assertExitCode(1);

        $this->assertDatabaseCount('repuestos', 0);
    }

    public function test_dry_run_does_not_write(): void
    {
        $path = $this->makeXlsx([
            ['Codigo', 'Linea', 'Marca Vehiculo', 'Modelo Vehiculo', 'Marca Producto', 'Precio de Lista'],
            ['009-NC06002', 'HORQUILLA FIJA', 'AGRALE', '1600', 'NAKATA', 53692.38],
        ]);

        $this->artisan('import:lcp-xlsx', ['--file' => $path, '--dry-run' => true])
            ->expectsOutputToContain('Dry-run completado')
            ->expectsOutputToContain('Creadas: 1')
            ->assertExitCode(0);

        $this->assertDatabaseCount('repuestos', 0);
    }

    /**
     * @param array<int, array<int, mixed>> $rows
     */
    private function makeXlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lcp') . '.xlsx';
        $zip = new ZipArchive();
        $opened = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true, 'No se pudo crear XLSX temporal');

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->relsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml($rows));
        $zip->close();

        return $path;
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function relsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Sheet" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            . '</styleSheet>';
    }

    /**
     * @param array<int, array<int, mixed>> $rows
     */
    private function sheetXml(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>';

        $rowNum = 1;
        foreach ($rows as $row) {
            $xml .= '<row r="' . $rowNum . '">';
            $colNum = 1;
            foreach ($row as $value) {
                $ref = $this->columnLetter($colNum) . $rowNum;
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $this->xmlEscape((string) $value) . '</t></is></c>';
                }
                $colNum++;
            }
            $xml .= '</row>';
            $rowNum++;
        }

        $xml .= '</sheetData></worksheet>';
        return $xml;
    }

    private function columnLetter(int $index): string
    {
        $letters = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod) . $letters;
            $index = intdiv($index - 1, 26);
        }
        return $letters;
    }

    private function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
