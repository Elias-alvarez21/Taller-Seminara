<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RepuestoCatalogFilterTest extends TestCase
{
    use RefreshDatabase;

    private function insertRepuesto(array $overrides = array()): void
    {
        DB::table('repuestos')->insert(array_merge(array(
            'proveedor' => 'LCP',
            'codigo_articulo' => '078-180942',
            'descripcion' => 'JUNTA HOMOCINETICA',
            'linea' => 'SEMI EJES',
            'marca_producto' => 'MARCA A',
            'marca_vehiculo' => 'FORD',
            'modelo_vehiculo' => 'F100',
            'precio_costo' => 100,
            'precio_lista' => 100,
            'rubro' => 'Transmision',
            'created_at' => now(),
            'updated_at' => now(),
        ), $overrides));
    }

    public function test_home_default_shows_only_owner_prefix_codes(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'descripcion' => 'PERMITIDO'));
        $this->insertRepuesto(array('codigo_articulo' => '001-12345', 'descripcion' => 'PERMITIDO'));

        $response = $this->get('/?q=PERMITIDO');

        $response->assertStatus(200);
        $response->assertSee('078-180942');
        $response->assertDontSee('001-12345');
    }

    public function test_ver_todo_shows_all_catalog_codes(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'descripcion' => 'PERMITIDO'));
        $this->insertRepuesto(array('codigo_articulo' => '001-12345', 'descripcion' => 'PERMITIDO'));

        $response = $this->get('/?q=PERMITIDO&ver_todo=1');

        $response->assertStatus(200);
        $response->assertSee('078-180942');
        $response->assertSee('001-12345');
    }

    public function test_ver_todo_is_preserved_in_search_and_sidebar_links(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'marca_producto' => 'MARCA A', 'linea' => 'SEMI EJES'));

        $response = $this->get('/?ver_todo=1&q=078');

        $response->assertStatus(200);
        $response->assertSee('ver_todo=1', false);
        $response->assertSee('name="ver_todo" value="1"', false);
    }

    public function test_search_finds_code_with_leading_zero_variant(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'descripcion' => 'JUNTA'));

        $response = $this->get('/?q=0078');

        $response->assertStatus(200);
        $response->assertSee('078-180942');
    }

    public function test_search_finds_code_with_full_code(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'descripcion' => 'JUNTA'));

        $response = $this->get('/?q=078-180942');

        $response->assertStatus(200);
        $response->assertSee('078-180942');
    }

    public function test_search_finds_code_by_suffix(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'descripcion' => 'JUNTA'));

        $response = $this->get('/?q=180942');

        $response->assertStatus(200);
        $response->assertSee('078-180942');
    }

    public function test_description_search_still_works(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'descripcion' => 'JUNTA HOMOCINETICA'));

        $response = $this->get('/?q=HOMOCINETICA');

        $response->assertStatus(200);
        $response->assertSee('078-180942');
        $response->assertSee('JUNTA HOMOCINETICA');
    }

    public function test_sidebar_hides_brands_outside_active_filter(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA PERMITIDA', 'linea' => 'LINEA A'));
        $this->insertRepuesto(array('codigo_articulo' => '001-0001', 'marca_producto' => 'MARCA OCULTA', 'linea' => 'LINEA B'));

        $response = $this->get('/?q=0001&linea_abierta=LINEA%20A');

        $response->assertStatus(200);
        $response->assertSee('LINEA A');
        $response->assertDontSee('MARCA OCULTA');
        $response->assertDontSee('LINEA B');
    }
}
