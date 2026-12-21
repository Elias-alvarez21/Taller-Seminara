<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RepuestosSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_fts5_match_returns_inserted_row(): void
    {
        DB::table('repuestos')->insert([
            'proveedor' => 'LCP',
            'codigo_articulo' => '101-NC03011',
            'descripcion' => 'ABRAZADERA P/CRUCETA',
            'precio_costo' => 2500.00,
            'rubro' => 'Embragues',
            'ubicacion' => 'B-2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = DB::select(
            "SELECT r.codigo_articulo, r.descripcion FROM repuestos_fts JOIN repuestos r ON r.id = repuestos_fts.rowid WHERE repuestos_fts MATCH ?",
            array('ABRAZADERA*')
        );

        $this->assertCount(1, $rows);
        $this->assertSame('101-NC03011', $rows[0]->codigo_articulo);
        $this->assertSame('ABRAZADERA P/CRUCETA', $rows[0]->descripcion);
    }

    public function test_unique_proveedor_codigo_blocks_duplicates(): void
    {
        $data = array(
            'proveedor' => 'ATOPEMS',
            'codigo_articulo' => '064-4710/0',
            'descripcion' => 'CINTA PESADA - BLOQUE',
            'precio_costo' => 100.00,
            'rubro' => 'Frenos',
            'ubicacion' => null,
            'created_at' => now(),
            'updated_at' => now(),
        );

        DB::table('repuestos')->insert($data);

        $this->expectException(QueryException::class);
        DB::table('repuestos')->insert($data);
    }
}
