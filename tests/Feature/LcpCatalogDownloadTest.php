<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LcpCatalogDownloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['import.lcp.download_url' => 'https://example.test/export', 'import.lcp.username' => 'mock-user', 'import.lcp.password' => 'mock-password']);
    }

    public function test_downloads_valid_csv_with_http_basic_and_saves_to_ignored_import_directory(): void
    {
        $csv = "Codigo,Linea,Marca Vehiculo,Modelo Vehiculo,Marca Producto,Precio de Lista\nA1,Freno,Fiat,Uno,Marca,100.00\n";
        Http::fake(['*' => Http::response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename=catalogo.csv'])]);
        $path = storage_path('app/import/lcp-test.csv');
        @unlink($path);

        $this->artisan('lcp:download', ['--output' => $path])->assertExitCode(0);
        $this->assertSame($csv, file_get_contents($path));
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic ' . base64_encode('mock-user:mock-password')));
        @unlink($path);
    }

    public function test_rejects_non_https_url_without_sending_request(): void
    {
        config(['import.lcp.download_url' => 'http://example.test/export']);
        Http::fake();
        $this->artisan('lcp:download')->expectsOutputToContain('endpoint HTTPS')->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_rejects_csv_with_missing_required_header(): void
    {
        Http::fake(['*' => Http::response("Codigo,Linea\nA1,Freno\n", 200, ['Content-Type' => 'text/csv'])]);
        $this->artisan('lcp:download')->expectsOutputToContain('Falta encabezado requerido')->assertExitCode(1);
    }
}
