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

    public function test_search_ignores_producto_and_linea_filters(): void
    {
        $this->insertRepuesto(array(
            'codigo_articulo' => '078-1111',
            'descripcion' => 'JUNTA ESPECIAL',
            'marca_producto' => 'MARCA A',
            'linea' => 'LINEA A',
        ));
        $this->insertRepuesto(array(
            'codigo_articulo' => '078-2222',
            'descripcion' => 'JUNTA ESPECIAL',
            'marca_producto' => 'MARCA B',
            'linea' => 'LINEA B',
        ));

        $response = $this->get('/?q=JUNTA+ESPECIAL&producto=MARCA+A&linea=LINEA+A');

        $response->assertStatus(200);
        $response->assertSee('078-1111');
        $response->assertSee('078-2222');
    }

    public function test_search_form_drops_producto_and_linea_but_keeps_ver_todo(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A'));

        $response = $this->get('/?q=0001&producto=MARCA+A&linea=LINEA+A&ver_todo=1');

        $response->assertStatus(200);
        $response->assertSee('name="ver_todo" value="1"', false);
        $response->assertDontSee('name="producto" value="MARCA A"', false);
        $response->assertDontSee('name="linea" value="LINEA A"', false);
    }

    public function test_limpiar_keeps_ver_todo_and_removes_q_and_filters(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A'));

        $response = $this->get('/?q=0001&producto=MARCA+A&linea=LINEA+A&ver_todo=1');

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertMatchesRegularExpression('/<a[^>]*class="btn-link"[^>]*href="[^"]*\?ver_todo=1"[^>]*>\s*Limpiar\s*<\/a>/s', $content);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]*class="btn-link"[^>]*href="[^"]*[?&]q=/', $content);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]*class="btn-link"[^>]*href="[^"]*[?&]producto=/', $content);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]*class="btn-link"[^>]*href="[^"]*[?&]linea=/', $content);
    }

    public function test_without_search_marca_and_linea_filters_still_work(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-1111', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A', 'descripcion' => 'UNO'));
        $this->insertRepuesto(array('codigo_articulo' => '078-2222', 'marca_producto' => 'MARCA B', 'linea' => 'LINEA B', 'descripcion' => 'DOS'));

        $response = $this->get('/?producto=MARCA+A');

        $response->assertStatus(200);
        $response->assertSee('078-1111');
        $response->assertDontSee('078-2222');
    }

    public function test_without_search_ver_todo_is_preserved_in_sidebar_links(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A'));

        $response = $this->get('/?ver_todo=1&linea_abierta=LINEA+A');

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('producto=MARCA+A', $content);
        $this->assertMatchesRegularExpression('/href="[^"]*producto=MARCA\+A[^"]*ver_todo=1[^"]*"/', $content);
    }

    public function test_sidebar_shows_mode_links_with_active_state(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A'));

        $responseDefault = $this->get('/');
        $responseDefault->assertStatus(200);
        $responseDefault->assertSee('Catalogo del dueno');
        $responseDefault->assertSee('Catalogo completo');
        $contentDefault = $responseDefault->getContent();
        $this->assertMatchesRegularExpression('/<a[^>]*class="active"[^>]*>\s*Catalogo del dueno\s*<\/a>/s', $contentDefault);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]*class="active"[^>]*>\s*Catalogo completo\s*<\/a>/s', $contentDefault);
        $this->assertDoesNotMatchRegularExpression('/Todos<\/a>\s*\|/s', $contentDefault);

        $responseAll = $this->get('/?ver_todo=1');
        $responseAll->assertStatus(200);
        $contentAll = $responseAll->getContent();
        $this->assertMatchesRegularExpression('/<a[^>]*class="active"[^>]*>\s*Catalogo completo\s*<\/a>/s', $contentAll);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]*class="active"[^>]*>\s*Catalogo del dueno\s*<\/a>/s', $contentAll);
    }

    public function test_main_note_shows_consistent_mode_text_and_links(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A', 'descripcion' => 'JUNTA'));

        $responseDefault = $this->get('/?q=JUNTA');
        $responseDefault->assertStatus(200);
        $responseDefault->assertSee('Mostrando catalogo del dueno.');
        $responseDefault->assertSee('Ver catalogo completo');
        $responseDefault->assertDontSee('Ver todo el catalogo');

        $responseAll = $this->get('/?q=JUNTA&ver_todo=1');
        $responseAll->assertStatus(200);
        $responseAll->assertSee('Mostrando catalogo completo.');
        $responseAll->assertSee('Ver catalogo del dueno');
        $responseAll->assertDontSee('Mostrando todo el catalogo.');
    }

    // S9 (owner request): when a search (q) is active, clicking a sidebar line/brand
    // must navigate to that product and CLEAR q (the user no longer has to clear the
    // search manually). The previous S6 behavior kept q and dropped producto/linea;
    // that is now inverted for navigation links. Controller-side S6 defense remains.
    public function test_sidebar_links_drop_q_and_apply_product_filter_when_search_active(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A', 'descripcion' => 'JUNTA'));
        $this->insertRepuesto(array('codigo_articulo' => '078-0002', 'marca_producto' => 'MARCA B', 'linea' => 'LINEA B', 'descripcion' => 'JUNTA'));

        $response = $this->get('/?q=JUNTA&producto=MARCA+A&linea=LINEA+A&linea_abierta=LINEA+A&ver_todo=1');

        $response->assertStatus(200);
        $content = $response->getContent();
        // Sidebar line/brand links must NOT carry q, but MUST carry their own producto/linea and keep ver_todo.
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*line-toggle[^"]*"[^>]*href="[^"]*[?&]q=/', $content);
        $this->assertMatchesRegularExpression('/class="[^"]*line-toggle[^"]*"[^>]*href="[^"]*linea_abierta=LINEA\+A[^"]*ver_todo=1[^"]*"/', $content);
        $this->assertMatchesRegularExpression('/href="[^"]*producto=MARCA\+A[^"]*linea_abierta=LINEA\+A[^"]*ver_todo=1[^"]*"/', $content);
        $this->assertMatchesRegularExpression('/href="[^"]*producto=MARCA\+B[^"]*linea_abierta=LINEA\+B[^"]*ver_todo=1[^"]*"/', $content);
        // "Todos" clears q and filters but keeps ver_todo.
        $this->assertMatchesRegularExpression('/class="all-products"[\s\S]*?href="([^"]*)"[^>]*>\s*Todos\s*<\/a>/s', $content, $mTodos);
        $todosHref = html_entity_decode($mTodos[1], ENT_QUOTES);
        $this->assertStringNotContainsString('q=', $todosHref);
        $this->assertStringContainsString('ver_todo=1', $todosHref);
    }

    public function test_clicking_sidebar_brand_with_active_search_navigates_to_brand_and_clears_q(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A', 'descripcion' => 'JUNTA'));
        $this->insertRepuesto(array('codigo_articulo' => '078-0002', 'marca_producto' => 'MARCA B', 'linea' => 'LINEA B', 'descripcion' => 'OTRA'));

        // Page rendered while searching "JUNTA"
        $page = $this->get('/?q=JUNTA&ver_todo=1');
        $page->assertStatus(200);
        $content = $page->getContent();
        // The brand link for MARCA A must NOT include q and MUST include producto=MARCA+A and ver_todo.
        $this->assertMatchesRegularExpression('/href="([^"]*producto=MARCA\+A[^"]*)"/', $content, $m);
        $brandHref = html_entity_decode($m[1], ENT_QUOTES);
        $this->assertStringNotContainsString('q=', $brandHref);
        $this->assertStringContainsString('producto=MARCA+A', $brandHref);
        $this->assertStringContainsString('ver_todo=1', $brandHref);

        // Following that link shows the brand results and an empty search box.
        $result = $this->get($brandHref);
        $result->assertStatus(200);
        $result->assertSee('078-0001');
        $result->assertDontSee('078-0002');
        $result->assertSee('name="q" value=""', false);
    }

    public function test_clicking_mostrar_todos_line_with_active_search_clears_q_and_filters_by_line(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => '-', 'linea' => 'FRENOS', 'descripcion' => 'JUNTA'));
        $this->insertRepuesto(array('codigo_articulo' => '078-0002', 'marca_producto' => 'BOSCH', 'linea' => 'FRENOS', 'descripcion' => 'JUNTA'));
        $this->insertRepuesto(array('codigo_articulo' => '078-0003', 'marca_producto' => 'MONROE', 'linea' => 'SUSPENSION', 'descripcion' => 'JUNTA'));

        $page = $this->get('/?q=JUNTA&ver_todo=1&linea_abierta=FRENOS');
        $page->assertStatus(200);
        $content = $page->getContent();
        // "Mostrar todos" for FRENOS must carry producto=-&linea=FRENOS and no q.
        $this->assertMatchesRegularExpression('/href="([^"]*producto=-(?:&|&amp;)linea=FRENOS[^"]*)"/', $content, $m);
        $href = html_entity_decode($m[1], ENT_QUOTES);
        $this->assertStringNotContainsString('q=', $href);
        $this->assertStringContainsString('ver_todo=1', $href);

        $result = $this->get($href);
        $result->assertStatus(200);
        $result->assertSee('078-0001');
        $result->assertSee('078-0002');
        $result->assertDontSee('078-0003');
        $result->assertSee('name="q" value=""', false);
    }

    public function test_todos_link_clears_q_and_keeps_ver_todo_when_search_active(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A', 'descripcion' => 'JUNTA'));

        $response = $this->get('/?q=JUNTA&producto=MARCA+A&linea=LINEA+A&ver_todo=1');

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertMatchesRegularExpression('/class="all-products"[\s\S]*?href="([^"]*)"[^>]*>\s*Todos\s*<\/a>/s', $content, $m);
        $href = html_entity_decode($m[1], ENT_QUOTES);
        $this->assertStringNotContainsString('q=', $href);
        $this->assertStringNotContainsString('producto=', $href);
        $this->assertStringNotContainsString('linea=', $href);
        $this->assertStringContainsString('ver_todo=1', $href);
    }

    public function test_search_url_with_producto_still_ignores_producto_defense_s6(): void
    {
        $this->insertRepuesto(array(
            'codigo_articulo' => '078-1111',
            'descripcion' => 'JUNTA ESPECIAL',
            'marca_producto' => 'MARCA A',
            'linea' => 'LINEA A',
        ));
        $this->insertRepuesto(array(
            'codigo_articulo' => '078-2222',
            'descripcion' => 'JUNTA ESPECIAL',
            'marca_producto' => 'MARCA B',
            'linea' => 'LINEA B',
        ));

        // Hand-crafted URL with both q and producto: q must win (S6 controller defense).
        $response = $this->get('/?q=JUNTA+ESPECIAL&producto=MARCA+A&linea=LINEA+A');

        $response->assertStatus(200);
        $response->assertSee('078-1111');
        $response->assertSee('078-2222');
        $response->assertSee('name="q" value="JUNTA ESPECIAL"', false);
    }
}
