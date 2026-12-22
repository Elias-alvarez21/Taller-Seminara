<?php

namespace Tests\Feature;

use App\Services\LcpXlsxImportService;
use App\Services\SimpleXlsxReader;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LcpCatalogDownloadTest extends TestCase
{
    private const LOGIN_URL = 'https://paliers.azurewebsites.net/api/auth/login';
    private const REFRESH_URL = 'https://paliers.azurewebsites.net/api/auth/refresh';
    private const DOWNLOAD_URL = 'https://paliers.azurewebsites.net/api/producto/GetWithLoadOptions';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'import.lcp.username' => 'dummy-user',
            'import.lcp.password' => 'dummy-password',
            'import.lcp.login_url' => self::LOGIN_URL,
            'import.lcp.refresh_url' => self::REFRESH_URL,
            'import.lcp.download_url' => self::DOWNLOAD_URL,
            'import.lcp.access_token_field' => 'accessToken',
        ]);
    }

    public function test_login_session_bearer_and_json_catalog_generates_xlsx(): void
    {
        $json = $this->validCatalogJson();
        $this->fakePortal($json);

        $path = storage_path('app/import/catalogo-lcp.xlsx');
        @unlink($path);
        try {
            $this->artisan('lcp:download')->assertExitCode(0);
            $this->assertFileExists($path);

            $requests = Http::recorded();
            $this->assertCount(3, $requests);

            [$loginRequest] = $requests[0];
            $this->assertSame('POST', $loginRequest->method());
            $this->assertSame(self::LOGIN_URL, $loginRequest->url());
            $this->assertSame(['userName' => 'dummy-user', 'password' => 'dummy-password'], $loginRequest->data());
            $this->assertArrayNotHasKey('tokenCaptcha', $loginRequest->data());
            $this->assertStringStartsWith('application/json', implode(', ', $loginRequest->header('Content-Type')));

            [$refreshRequest] = $requests[1];
            $this->assertSame('POST', $refreshRequest->method());
            $this->assertSame(self::REFRESH_URL, $refreshRequest->url());
            $this->assertSame('', $refreshRequest->body());
            $this->assertStringContainsString('paliers.refresh=opaque-refresh-value', implode('; ', $refreshRequest->header('Cookie')));

            [$downloadRequest] = $requests[2];
            $this->assertSame('GET', $downloadRequest->method());
            $this->assertSame(self::DOWNLOAD_URL, $downloadRequest->url());
            $this->assertSame('Bearer dummy-bearer-token', implode(', ', $downloadRequest->header('Authorization')));

            [$headers, $rows] = (new SimpleXlsxReader())->read($path);
            $this->assertSame(LcpXlsxImportService::EXPECTED_HEADERS, $headers);
            $rows = iterator_to_array($rows);
            $this->assertCount(2, $rows);
            $this->assertSame(['003-1156', 'CONJUNTO', 'FORD', 'F100', 'INZILLO', '57426.71'], array_map('strval', $rows[0]));

            $importer = new LcpXlsxImportService();
            $this->assertSame([
                'Codigo' => 0,
                'Linea' => 1,
                'Marca Vehiculo' => 2,
                'Modelo Vehiculo' => 3,
                'Marca Producto' => 4,
                'Precio de Lista' => 5,
            ], $importer->mapHeaders($headers));
            $record = $importer->mapRow($rows[0], $importer->mapHeaders($headers), 'La Casa del Palier');
            $this->assertSame('003-1156', $record['codigo_articulo']);
            $this->assertSame('57426.71', $record['precio_lista']);
            $this->assertSame('57426.71', $record['precio_costo']);
        } finally {
            @unlink($path);
        }
    }

    public function test_valid_json_respects_custom_xlsx_output_and_dry_run_writes_nothing(): void
    {
        $this->fakePortal($this->validCatalogJson());
        $path = storage_path('app/import/lcp-custom.xlsx');
        @unlink($path);

        try {
            $this->artisan('lcp:download', ['--output' => $path, '--dry-run' => true])->assertExitCode(0);
            $this->assertFileDoesNotExist($path);
            $this->artisan('lcp:download', ['--output' => $path])->assertExitCode(0);
            $this->assertFileExists($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_rejects_invalid_json_catalog(): void
    {
        $this->fakePortal('{"data": [', 'application/json; charset=utf-8');

        $this->artisan('lcp:download')
            ->expectsOutputToContain('JSON válido')
            ->assertExitCode(1);
        $this->assertFileDoesNotExist(storage_path('app/import/catalogo-lcp.xlsx'));
    }

    public function test_rejects_html_catalog_response(): void
    {
        $this->fakePortal('<html>login</html>', 'text/html');

        $this->artisan('lcp:download')
            ->expectsOutputToContain('JSON')
            ->assertExitCode(1);
    }

    public function test_rejects_pdf_catalog_response(): void
    {
        $this->fakePortal("%PDF-1.5\n%%EOF", 'application/pdf');

        $this->artisan('lcp:download')
            ->expectsOutputToContain('JSON')
            ->assertExitCode(1);
        $this->assertFileDoesNotExist(storage_path('app/import/catalogo-lcp.xlsx'));
    }

    public function test_rejects_json_without_data_list(): void
    {
        $this->fakePortal('{"items": [{"codigo": "A1"}]}');

        $this->artisan('lcp:download')
            ->expectsOutputToContain('clave data')
            ->assertExitCode(1);
    }

    public function test_rejects_json_row_missing_business_field(): void
    {
        $this->fakePortal('{"data": [{"codigo": "A1", "linea": "Freno"}]}');

        $this->artisan('lcp:download')
            ->expectsOutputToContain('campo de negocio')
            ->assertExitCode(1);
    }

    public function test_rejects_non_xlsx_output_extension(): void
    {
        $this->fakePortal($this->validCatalogJson());

        $this->artisan('lcp:download', ['--output' => storage_path('app/import/catalogo.csv')])
            ->expectsOutputToContain('.xlsx')
            ->assertExitCode(1);
    }

    public function test_reports_missing_token_field_without_inventing_it(): void
    {
        config(['import.lcp.access_token_field' => '']);
        $this->fakePortal($this->validCatalogJson());

        $this->artisan('lcp:download')
            ->expectsOutputToContain('LCP_ACCESS_TOKEN_FIELD')
            ->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_reports_unknown_token_field_and_available_json_keys_without_values(): void
    {
        config(['import.lcp.access_token_field' => 'tokenInexistente']);
        $this->fakePortal($this->validCatalogJson());

        $this->artisan('lcp:download')
            ->expectsOutputToContain('claves accessToken, expiresIn; LCP_ACCESS_TOKEN_FIELD=tokenInexistente')
            ->assertExitCode(1);
    }

    public function test_rejects_login_without_refresh_cookie(): void
    {
        Http::fake([
            'paliers.azurewebsites.net/api/auth/login' => Http::response(['accessToken' => 'dummy', 'expiresIn' => 3600], 200, ['Content-Type' => 'application/json; charset=utf-8']),
        ]);

        $this->artisan('lcp:download')
            ->expectsOutputToContain('paliers.refresh')
            ->assertExitCode(1);
        $this->assertCount(1, Http::recorded());
    }

    public function test_rejects_non_json_login_response(): void
    {
        Http::fake([
            'paliers.azurewebsites.net/api/auth/login' => Http::response('<html>error</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->artisan('lcp:download')
            ->expectsOutputToContain('JSON')
            ->assertExitCode(1);
    }

    public function test_rejects_non_json_refresh_response(): void
    {
        Http::fake([
            'paliers.azurewebsites.net/api/auth/login' => Http::response('{}', 200, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Set-Cookie' => 'paliers.refresh=opaque-refresh-value; HttpOnly; Secure; Path=/; Domain=paliers.azurewebsites.net',
            ]),
            'paliers.azurewebsites.net/api/auth/refresh' => Http::response('not-json', 200, ['Content-Type' => 'application/json; charset=utf-8']),
        ]);

        $this->artisan('lcp:download')
            ->expectsOutputToContain('JSON')
            ->assertExitCode(1);
    }

    public function test_rejects_foreign_or_non_confirmed_endpoint_without_sending_request(): void
    {
        config(['import.lcp.download_url' => 'https://vendor.test/export']);
        Http::fake();
        $this->artisan('lcp:download')->expectsOutputToContain('paliers.azurewebsites.net')->assertExitCode(1);

        config(['import.lcp.login_url' => 'http://paliers.azurewebsites.net/api/auth/login']);
        $this->artisan('lcp:download')->assertExitCode(1);

        config([
            'import.lcp.login_url' => self::LOGIN_URL,
            'import.lcp.download_url' => 'https://paliers.azurewebsites.net/api/producto/obtenerArchivoOfertas',
        ]);
        $this->artisan('lcp:download')->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_rejects_missing_credentials_without_sending_request(): void
    {
        config(['import.lcp.password' => '']);
        Http::fake();
        $this->artisan('lcp:download')
            ->expectsOutputToContain('LCP_USERNAME')
            ->assertExitCode(1);
        Http::assertNothingSent();
    }

    private function validCatalogJson(): string
    {
        return json_encode(['data' => [
            [
                'productoId' => 20342,
                'modeloVehiculoId' => 6524,
                'codigo' => '003-1156',
                'nombre' => 'ENGRANAJES PARA DIFERENCIAL',
                'precio' => 57426.71,
                'precioCIVA' => 69486.32,
                'fechaInicio' => null,
                'linea' => 'CONJUNTO',
                'nombreMarca' => 'INZILLO',
                'estanteria' => null,
                'semaforo' => 1,
                'marcaVehiculo' => 'FORD',
                'modeloVehiculo' => 'F100',
            ],
            [
                'productoId' => 34299,
                'modeloVehiculoId' => 6976,
                'codigo' => '011-4237',
                'nombre' => 'JUNTA HOMOCINETICA',
                'precio' => 1.0,
                'precioCIVA' => 1.21,
                'fechaInicio' => '2026-12-04T00:00:00',
                'linea' => 'JUNTA HOMOCINETICA',
                'nombreMarca' => 'ROLL',
                'estanteria' => 296,
                'semaforo' => 3,
                'marcaVehiculo' => 'CHEVROLET',
                'modeloVehiculo' => 'ONIX',
            ],
        ], 'totalCount' => -1, 'groupCount' => -1]);
    }

    private function fakePortal(string $catalogBody, string $mime = 'application/json; charset=utf-8'): void
    {
        Http::fake([
            'paliers.azurewebsites.net/api/auth/login' => Http::response(['accessToken' => 'dummy-login-token', 'expiresIn' => 3600], 200, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Set-Cookie' => 'paliers.refresh=opaque-refresh-value; HttpOnly; Secure; Path=/; Domain=paliers.azurewebsites.net',
            ]),
            'paliers.azurewebsites.net/api/auth/refresh' => Http::response(['accessToken' => 'dummy-bearer-token', 'expiresIn' => 3600], 200, [
                'Content-Type' => 'application/json; charset=utf-8',
            ]),
            'paliers.azurewebsites.net/api/producto/GetWithLoadOptions' => Http::response($catalogBody, 200, [
                'Content-Type' => $mime,
            ]),
        ]);
    }
}
