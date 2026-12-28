<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_renders_search_form_and_table(): void
    {
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-G-1', 'descripcion' => 'GUIA',
                'linea' => 'GUIAS', 'marca_producto' => 'MARCA A', 'precio_costo' => 10,
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-G-2', 'descripcion' => 'GUIA',
                'linea' => 'GUIAS', 'marca_producto' => 'MARCA B', 'precio_costo' => 10,
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Consulta de repuestos');
        $response->assertSee('name="q"', false);
        $response->assertSee('Producto');
        $response->assertSee('Todos');
        $response->assertSee('class="sidebar"', false);
        $response->assertSee('GUIAS');
        $response->assertDontSee('MARCA A');
        $response->assertDontSee('MARCA B');
        $response->assertSee('<a class="active"', false);
        $response->assertSee('product-line closed', false);
        $response->assertDontSee('<ul>', false);
        $response->assertSee('078-G-1');
        $response->assertSee('078-G-2');
    }

    public function test_home_search_returns_matching_repuesto(): void
    {
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            'proveedor' => 'LCP',
            'codigo_articulo' => '009-NC06002',
            'descripcion' => 'HORQUILLA FIJA',
            'linea' => 'HORQUILLAS',
            'marca_producto' => 'NAKATA',
            'precio_costo' => 1500.50,
            'rubro' => 'Frenos',
            'ubicacion' => 'A-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/?q=HORQUILLA&ver_todo=1');

        $response->assertStatus(200);
        $response->assertSee('009-NC06002');
        $response->assertSee('HORQUILLA FIJA');
        $response->assertSee('LCP');
        $response->assertSee('Precio');
        $response->assertDontSee('Rubro');
        $response->assertDontSee('Ubicacion');
        $response->assertDontSee('Frenos');
        $response->assertDontSee('A-1');
        $response->assertSee('$1.500,50');
        $response->assertDontSee('NAKATA');
        $response->assertSee('HORQUILLAS');
    }

    public function test_product_filter_uses_get_and_returns_only_selected_product(): void
    {
        $now = now();
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-A-1', 'descripcion' => 'PASTILLA',
                'linea' => 'FRENOS', 'marca_producto' => 'NAKATA', 'precio_costo' => 10,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-B-1', 'descripcion' => 'PASTILLA',
                'linea' => 'FRENOS', 'marca_producto' => 'BOSCH', 'precio_costo' => 20,
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        $response = $this->get('/?producto=NAKATA');

        $response->assertStatus(200);
        $response->assertSee('A-1');
        $response->assertDontSee('B-1');
        $response->assertSee('producto=NAKATA', false);
        $response->assertSee('<a class="active" href="' . url('/') . '?producto=NAKATA"', false);
        $response->assertSee('product-line open active-line', false);
    }

    public function test_line_group_can_be_opened_with_get_link_while_preserving_search(): void
    {
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-A-1', 'descripcion' => 'PASTILLA',
                'linea' => 'FRENOS', 'marca_producto' => 'NAKATA', 'precio_costo' => 10,
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-B-1', 'descripcion' => 'DISCO',
                'linea' => 'FRENOS', 'marca_producto' => 'BOSCH', 'precio_costo' => 20,
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $response = $this->get('/?q=PASTILLA&linea_abierta=FRENOS');

        $response->assertStatus(200);
        // With an active search, linea_abierta is ignored; q is preserved in links.
        $response->assertSee('href="' . url('/') . '?q=PASTILLA"', false);
        $response->assertDontSee('producto=NAKATA&amp;q=PASTILLA', false);
        $response->assertSee('Todos');
    }

    public function test_dash_brand_is_shown_as_mostrar_todos_and_filters_by_line(): void
    {
        $now = now();
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-A-1', 'descripcion' => 'PASTILLA',
                'linea' => 'FRENOS', 'marca_producto' => '-', 'precio_costo' => 10,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-B-1', 'descripcion' => 'DISCO',
                'linea' => 'FRENOS', 'marca_producto' => 'BOSCH', 'precio_costo' => 20,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-C-1', 'descripcion' => 'AMORTIGUADOR',
                'linea' => 'SUSPENSION', 'marca_producto' => 'MONROE', 'precio_costo' => 30,
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        $sidebar = $this->get('/?linea_abierta=FRENOS');
        $sidebar->assertStatus(200);
        $sidebar->assertSee('Mostrar todos');
        $sidebar->assertDontSee('>-</a>', false);
        $sidebar->assertSee('producto=-&amp;linea=FRENOS', false);

        $response = $this->get('/?producto=-&linea=FRENOS&linea_abierta=FRENOS');
        $response->assertStatus(200);
        $response->assertSee('A-1');
        $response->assertSee('B-1');
        $response->assertDontSee('C-1');
        $response->assertSee('class="active"', false);
    }

    public function test_results_show_provider_once_above_table_without_provider_column(): void
    {
        $now = now();
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-A-1', 'descripcion' => 'PASTILLA',
                'linea' => 'FRENOS', 'marca_producto' => 'NAKATA', 'precio_costo' => 10,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-B-1', 'descripcion' => 'DISCO',
                'linea' => 'FRENOS', 'marca_producto' => 'BOSCH', 'precio_costo' => 20,
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        $response = $this->get('/?q=078&ver_todo=1');

        $response->assertStatus(200);
        $response->assertSee('Resultados: 2 (maximo 100)');
        $response->assertSee('Proveedor: LCP');
        $response->assertDontSee('<th>Proveedor</th>', false);
        $response->assertDontSee('<td>LCP</td>', false);
        $response->assertSee('<th>Codigo</th>', false);
        $response->assertSee('<th>Descripcion</th>', false);
        $response->assertSee('<th>Precio</th>', false);

        $content = $response->getContent();
        $this->assertSame(1, substr_count($content, 'Proveedor:'));
        $this->assertSame(1, substr_count($content, 'LCP'));
    }

    public function test_results_show_distinct_providers_once_above_table(): void
    {
        $now = now();
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-A-1', 'descripcion' => 'PASTILLA',
                'linea' => 'FRENOS', 'marca_producto' => 'NAKATA', 'precio_costo' => 10,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'proveedor' => 'OTRO', 'codigo_articulo' => '078-B-1', 'descripcion' => 'DISCO',
                'linea' => 'FRENOS', 'marca_producto' => 'BOSCH', 'precio_costo' => 20,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-C-1', 'descripcion' => 'CAMPANA',
                'linea' => 'FRENOS', 'marca_producto' => 'BOSCH', 'precio_costo' => 30,
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        $response = $this->get('/?q=078&ver_todo=1');

        $response->assertStatus(200);
        $response->assertDontSee('<th>Proveedor</th>', false);
        $response->assertSee('Proveedor:');
        $content = $response->getContent();
        $this->assertSame(1, substr_count($content, 'Proveedor:'));
        $this->assertSame(1, substr_count($content, 'LCP'));
        $this->assertSame(1, substr_count($content, 'OTRO'));
        $this->assertStringContainsString('LCP', $content);
        $this->assertStringContainsString('OTRO', $content);
    }

    public function test_results_show_no_se_encuentra_for_missing_status_and_empty_cells(): void
    {
        $now = now();
        \Illuminate\Support\Facades\DB::table('repuestos')->insert([
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-MISS', 'descripcion' => 'DESCRIPCION VIEJA',
                'linea' => 'FRENOS', 'precio_costo' => 50.00, 'precio_lista' => 50.00,
                'estado' => 'No se encuentra', 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'proveedor' => 'LCP', 'codigo_articulo' => '078-EMPTY', 'descripcion' => null,
                'linea' => 'FRENOS', 'precio_costo' => 0, 'precio_lista' => null, 'estado' => 'Disponible',
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        $response = $this->get('/?q=078&ver_todo=1');
        $response->assertStatus(200)
            ->assertSee('<th>Estado</th>', false)
            ->assertSee('No se encuentra')
            ->assertSee('$50,00');

        $this->assertSame(3, substr_count($response->getContent(), 'No se encuentra'));
    }
}
