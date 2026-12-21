<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_renders_search_form_and_table(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Consulta de repuestos');
        $response->assertSee('name="q"', false);
        $response->assertSee('Ingrese un termino de busqueda', false);
    }

    public function test_home_search_returns_matching_repuesto(): void
    {
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            'proveedor' => 'LCP',
            'codigo_articulo' => '009-NC06002',
            'descripcion' => 'HORQUILLA FIJA',
            'precio_costo' => 1500.50,
            'rubro' => 'Frenos',
            'ubicacion' => 'A-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/?q=HORQUILLA');

        $response->assertStatus(200);
        $response->assertSee('009-NC06002');
        $response->assertSee('HORQUILLA FIJA');
        $response->assertSee('LCP');
    }
}
