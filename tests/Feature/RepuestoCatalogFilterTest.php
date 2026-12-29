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

    private function extractHref(string $content, string $pattern): string
    {
        $matched = preg_match($pattern, $content, $matches);
        $this->assertSame(1, $matched, 'Expected link was not found in the rendered page.');

        return html_entity_decode($matches[1], ENT_QUOTES);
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

    public function test_comma_search_uses_numeric_segment_before_comma_and_supports_text_after_it(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-180942', 'descripcion' => 'PASTILLA DE FRENO'));
        $this->insertRepuesto(array('codigo_articulo' => '078-180943', 'descripcion' => 'DISCO DE FRENO'));

        foreach (array('0078,', '0078,,', '78') as $query) {
            $response = $this->get('/?q=' . urlencode($query));
            $response->assertStatus(200);
            $response->assertSee('078-180942');
            $response->assertSee('078-180943');
        }

        $response = $this->get('/?q=' . urlencode('0078, pastilla'));
        $response->assertStatus(200);
        $response->assertSee('078-180942');
        $response->assertDontSee('078-180943');

        $response = $this->get('/?q=pastilla');
        $response->assertStatus(200);
        $response->assertSee('078-180942');
    }

    public function test_results_are_paginated_in_stable_order_and_keep_query_string(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->insertRepuesto(array(
                'codigo_articulo' => '078-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'descripcion' => 'PAGINABLE',
            ));
        }

        $firstPage = $this->get('/?q=PAGINABLE&ver_todo=1&linea_abierta=FRENOS');
        $firstPage->assertStatus(200);
        $firstPage->assertSee('Resultados: 1–25 de 30');
        $firstPage->assertSee('078-00001');
        $firstPage->assertSee('078-00025');
        $firstPage->assertDontSee('078-00026');
        $firstContent = $firstPage->getContent();
        $this->assertLessThan(strpos($firstContent, '078-00025'), strpos($firstContent, '078-00001'));
        $firstPage->assertSee('q=PAGINABLE', false);
        $firstPage->assertSee('ver_todo=1', false);
        $firstPage->assertSee('linea_abierta=FRENOS', false);

        $secondPage = $this->get('/?q=PAGINABLE&ver_todo=1&linea_abierta=FRENOS&page=2');
        $secondPage->assertStatus(200);
        $secondPage->assertSee('Resultados: 26–30 de 30');
        $secondPage->assertSee('078-00026');
        $secondPage->assertSee('078-00030');
        $secondPage->assertDontSee('078-00025');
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

    public function test_catalog_mode_links_appear_by_heading_with_active_state_and_preserve_filters(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A'));

        $responseDefault = $this->get('/');
        $responseDefault->assertStatus(200);
        $responseDefault->assertSee('class="catalog-heading"', false);
        $responseDefault->assertSee('class="catalog-switch"', false);
        $responseDefault->assertSee('Cat&aacute;logo del due&ntilde;o', false);
        $responseDefault->assertSee('Ver cat&aacute;logo completo', false);
        $contentDefault = $responseDefault->getContent();
        $this->assertMatchesRegularExpression('/<div class="catalog-switch">[\s\S]*?<a class="active"[^>]*>Cat&aacute;logo del due&ntilde;o<\/a>[\s\S]*?<a[^>]*>Ver cat&aacute;logo completo<\/a>/s', $contentDefault);
        $this->assertStringNotContainsString('catalog-switch', substr($contentDefault, 0, strpos($contentDefault, 'catalog-main')));

        $responseAll = $this->get('/?ver_todo=1&producto=MARCA+A&linea=LINEA+A&linea_abierta=LINEA+A');
        $responseAll->assertStatus(200);
        $contentAll = $responseAll->getContent();
        $this->assertMatchesRegularExpression('/<div class="catalog-switch">[\s\S]*?<a[^>]*>Cat&aacute;logo del due&ntilde;o<\/a>[\s\S]*?<a class="active"[^>]*>Ver cat&aacute;logo completo<\/a>/s', $contentAll);
        $decoded = html_entity_decode($contentAll, ENT_QUOTES);
        $this->assertStringContainsString('producto=MARCA+A', $decoded);
        $this->assertStringContainsString('linea=LINEA+A', $decoded);
        $this->assertStringContainsString('linea_abierta=LINEA+A', $decoded);
        $this->assertStringContainsString('ver_todo=1', $decoded);
    }

    public function test_main_note_shows_consistent_mode_text_and_links(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A', 'descripcion' => 'JUNTA'));

        $responseDefault = $this->get('/?q=JUNTA');
        $responseDefault->assertStatus(200);
        $responseDefault->assertSee('Mostrando catalogo del dueno.');
        $responseDefault->assertSee('Ver cat&aacute;logo completo', false);
        $responseDefault->assertDontSee('Ver todo el catalogo');

        $responseAll = $this->get('/?q=JUNTA&ver_todo=1');
        $responseAll->assertStatus(200);
        $responseAll->assertSee('Mostrando catalogo completo.');
        $responseAll->assertSee('Cat&aacute;logo del due&ntilde;o', false);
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

        $response = $this->get('/?q=JUNTA&ver_todo=1');

        $response->assertStatus(200);
        $content = $response->getContent();
        // Opening a line from a search clears q and keeps the complete-catalog mode.
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*line-toggle[^"]*"[^>]*href="[^"]*[?&]q=/', $content);
        $lineHref = $this->extractHref($content, '/class="line-toggle[^"]*" href="([^"]*linea_abierta=LINEA\+A[^"]*)"/');
        $this->assertStringNotContainsString('q=', $lineHref);
        $this->assertStringContainsString('ver_todo=1', $lineHref);
        $expanded = $this->get($lineHref);
        $expanded->assertStatus(200);
        $expanded->assertSee('name="q" value=""', false);
        $expandedContent = $expanded->getContent();
        $this->assertStringContainsString('producto=MARCA+A', $expandedContent);
        $this->assertStringContainsString('ver_todo=1', $expandedContent);
        $lineBPage = $this->get('/?linea_abierta=LINEA+B&ver_todo=1');
        $lineBPage->assertStatus(200);
        $this->assertStringContainsString('producto=MARCA+B', $lineBPage->getContent());
        // "Todos" clears q and filters but keeps ver_todo.
        $todosHref = $this->extractHref($content, '/class="all-products"[\s\S]*?href="([^"]*)"[^>]*>\s*Todos\s*<\/a>/s');
        $this->assertStringNotContainsString('q=', $todosHref);
        $this->assertStringContainsString('ver_todo=1', $todosHref);
    }

    public function test_clicking_sidebar_brand_with_active_search_navigates_to_brand_and_clears_q(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => 'MARCA A', 'linea' => 'LINEA A', 'descripcion' => 'JUNTA'));
        $this->insertRepuesto(array('codigo_articulo' => '078-0002', 'marca_producto' => 'MARCA B', 'linea' => 'LINEA B', 'descripcion' => 'OTRA'));

        // Open the line from the search page, then choose a brand from the expanded sidebar.
        $page = $this->get('/?q=JUNTA&ver_todo=1');
        $page->assertStatus(200);
        $lineHref = $this->extractHref($page->getContent(), '/class="line-toggle[^"]*" href="([^"]*linea_abierta=LINEA\+A[^"]*)"/');
        $linePage = $this->get($lineHref);
        $linePage->assertStatus(200);
        $content = $linePage->getContent();
        // The brand link for MARCA A must NOT include q and MUST include producto=MARCA+A and ver_todo.
        $brandHref = $this->extractHref($content, '/href="([^"]*producto=MARCA\+A[^"]*)"/');
        $this->assertStringNotContainsString('q=', $brandHref);
        $this->assertStringContainsString('producto=MARCA+A', $brandHref);
        $this->assertStringContainsString('ver_todo=1', $brandHref);

        // Following that link shows the brand results and an empty search box.
        $result = $this->get($brandHref);
        $result->assertStatus(200);
        $result->assertSee('078-0001');
        $result->assertDontSee('078-0002');
        $result->assertSee('name="q" value=""', false);

        // The same navigation keeps the owner-catalog mode when ver_todo is absent.
        $ownerPage = $this->get('/?q=JUNTA');
        $ownerLineHref = $this->extractHref($ownerPage->getContent(), '/class="line-toggle[^"]*" href="([^"]*linea_abierta=LINEA\+A[^"]*)"/');
        $this->assertStringNotContainsString('ver_todo=1', $ownerLineHref);
        $ownerLinePage = $this->get($ownerLineHref);
        $ownerBrandHref = $this->extractHref($ownerLinePage->getContent(), '/href="([^"]*producto=MARCA\+A[^"]*)"/');
        $this->assertStringNotContainsString('ver_todo=1', $ownerBrandHref);
        $ownerResult = $this->get($ownerBrandHref);
        $ownerResult->assertStatus(200);
        $ownerResult->assertSee('078-0001');
        $ownerResult->assertDontSee('078-0002');
        $ownerResult->assertSee('name="q" value=""', false);
    }

    public function test_clicking_mostrar_todos_line_with_active_search_clears_q_and_filters_by_line(): void
    {
        $this->insertRepuesto(array('codigo_articulo' => '078-0001', 'marca_producto' => '-', 'linea' => 'FRENOS', 'descripcion' => 'JUNTA'));
        $this->insertRepuesto(array('codigo_articulo' => '078-0002', 'marca_producto' => 'BOSCH', 'linea' => 'FRENOS', 'descripcion' => 'JUNTA'));
        $this->insertRepuesto(array('codigo_articulo' => '078-0003', 'marca_producto' => 'MONROE', 'linea' => 'SUSPENSION', 'descripcion' => 'JUNTA'));

        $page = $this->get('/?q=JUNTA&ver_todo=1');
        $page->assertStatus(200);
        $lineToggleHref = $this->extractHref($page->getContent(), '/class="line-toggle[^"]*" href="([^"]*linea_abierta=FRENOS[^"]*)"/');
        $linePage = $this->get($lineToggleHref);
        $linePage->assertStatus(200);
        $content = $linePage->getContent();
        // "Mostrar todos" for FRENOS must carry producto=-&linea=FRENOS and no q.
        $href = $this->extractHref($content, '/href="([^"]*producto=-(?:&|&amp;)linea=FRENOS[^"]*)"/');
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
        $href = $this->extractHref($content, '/class="all-products"[\s\S]*?href="([^"]*)"[^>]*>\s*Todos\s*<\/a>/s');
        $this->assertStringNotContainsString('q=', $href);
        $this->assertStringNotContainsString('producto=', $href);
        $this->assertStringNotContainsString('linea=', $href);
        $this->assertStringContainsString('ver_todo=1', $href);

        $result = $this->get($href);
        $result->assertStatus(200);
        $result->assertSee('078-0001');
        $result->assertSee('name="q" value=""', false);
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
