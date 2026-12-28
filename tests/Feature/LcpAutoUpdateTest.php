<?php

namespace Tests\Feature;

use App\Models\LcpRun;
use App\Models\User;
use App\Services\LcpCatalogLock;
use App\Services\LcpCatalogXlsxWriter;
use App\Services\LcpScheduleService;
use App\Services\LcpXlsxImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LcpAutoUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'import.lcp.username' => 'dummy-user',
            'import.lcp.password' => 'dummy-password',
            'import.lcp.login_url' => 'https://paliers.azurewebsites.net/api/auth/login',
            'import.lcp.refresh_url' => 'https://paliers.azurewebsites.net/api/auth/refresh',
            'import.lcp.download_url' => 'https://paliers.azurewebsites.net/api/producto/GetWithLoadOptions',
            'import.lcp.access_token_field' => 'accessToken',
        ]);
    }

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'admin@test.local'], ['name' => 'Admin', 'password' => Hash::make('safe-password')]);
    }

    public function test_does_nothing_when_disabled_or_not_due(): void
    {
        Http::fake();

        $this->artisan('lcp:auto-update')->assertExitCode(0);
        $this->assertDatabaseCount('lcp_runs', 0);

        app(LcpScheduleService::class)->setAutoUpdateAt(now()->addHour()->format('Y-m-d H:i:s'));
        $this->artisan('lcp:auto-update')->assertExitCode(0);
        $this->assertDatabaseCount('lcp_runs', 0);
        Http::assertNothingSent();
    }

    public function test_due_run_downloads_imports_marks_missing_and_clears_schedule_once(): void
    {
        $this->fakePortalResponse([
            ['codigo' => '001-A', 'linea' => 'NUEVA A', 'marcaVehiculo' => 'V', 'modeloVehiculo' => 'M', 'nombreMarca' => 'P', 'precio' => 100],
            ['codigo' => '002-B', 'linea' => 'NUEVA B', 'marcaVehiculo' => 'V', 'modeloVehiculo' => 'M', 'nombreMarca' => 'P', 'precio' => 200],
        ]);
        $this->seedRow('001-A', 'VIEJA', 50.00, 'Disponible');
        $this->seedRow('003-C', 'AUSENTE', 300.00, 'Disponible');

        $due = now()->subMinute()->format('Y-m-d H:i:s');
        app(LcpScheduleService::class)->setAutoUpdateAt($due);

        $this->artisan('lcp:auto-update')->assertExitCode(0);

        $updated = DB::table('repuestos')->where('codigo_articulo', '001-A')->first();
        $this->assertEquals(100.00, (float) $updated->precio_costo);
        $this->assertSame('Disponible', $updated->estado);
        $this->assertSame('NUEVA A', $updated->descripcion);

        $created = DB::table('repuestos')->where('codigo_articulo', '002-B')->first();
        $this->assertNotNull($created);
        $this->assertEquals(200.00, (float) $created->precio_costo);
        $this->assertSame('Disponible', $created->estado);

        $missing = DB::table('repuestos')->where('codigo_articulo', '003-C')->first();
        $this->assertNotNull($missing);
        $this->assertEquals(300.00, (float) $missing->precio_costo);
        $this->assertEquals(300.00, (float) $missing->precio_lista);
        $this->assertSame('No se encuentra', $missing->estado);

        $this->assertDatabaseCount('repuestos_snapshots', 1);
        $snapshot = DB::table('repuestos_snapshots')->first();
        $this->assertSame(2, $snapshot->items_count);
        $this->assertEquals(50.00, (float) DB::table('repuestos_snapshot_items')->where('codigo_articulo', '001-A')->value('precio_costo'));
        $this->assertEquals(300.00, (float) DB::table('repuestos_snapshot_items')->where('codigo_articulo', '003-C')->value('precio_costo'));

        $this->assertNull(app(LcpScheduleService::class)->getAutoUpdateAt());
        $this->assertNotNull(app(LcpScheduleService::class)->getLastRunAt());
        $this->assertDatabaseHas('lcp_runs', ['operation' => 'auto_update', 'status' => 'succeeded']);

        Http::fake();
        $this->artisan('lcp:auto-update')->assertExitCode(0);
        $this->assertSame(1, LcpRun::where('operation', 'auto_update')->count());
        Http::assertNothingSent();
    }

    public function test_dry_run_does_not_download_or_modify_database_or_schedule(): void
    {
        Http::fake();
        $due = now()->subMinute()->format('Y-m-d H:i:s');
        app(LcpScheduleService::class)->setAutoUpdateAt($due);
        $this->seedRow('001-A', 'ORIGINAL', 50.00, 'Disponible');

        $this->artisan('lcp:auto-update', ['--dry-run' => true])
            ->expectsOutputToContain('Dry-run')
            ->assertExitCode(0);

        $this->assertSame($due, app(LcpScheduleService::class)->getAutoUpdateAt()->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('repuestos_snapshots', 0);
        $this->assertDatabaseCount('lcp_runs', 0);
        $this->assertEquals(50.00, (float) DB::table('repuestos')->where('codigo_articulo', '001-A')->value('precio_costo'));
        Http::assertNothingSent();
    }

    public function test_shared_lock_prevents_overlap_between_cli_and_panel(): void
    {
        Http::fake();
        $due = now()->subMinute()->format('Y-m-d H:i:s');
        app(LcpScheduleService::class)->setAutoUpdateAt($due);

        $release = app(LcpCatalogLock::class)->acquire();
        $this->assertNotNull($release);

        $this->artisan('lcp:auto-update')->assertExitCode(0);
        $this->actingAs($this->admin())->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '0',
        ])->assertSessionHasErrors('operation');

        $this->assertDatabaseCount('lcp_runs', 0);
        Http::assertNothingSent();

        $release();
        $this->actingAs($this->admin())->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '0',
        ])->assertRedirect()->assertSessionHas('status');
    }

    public function test_download_failure_leaves_data_and_schedule_untouched_and_records_sanitized_run(): void
    {
        config(['import.lcp.username' => 'secret-user', 'import.lcp.password' => 'secret-password']);
        $this->fakePortalResponse('secret-password', 500, ['Content-Type' => 'text/plain']);
        $this->seedRow('001-A', 'ORIGINAL', 50.00, 'Disponible');

        $due = now()->subMinute()->format('Y-m-d H:i:s');
        app(LcpScheduleService::class)->setAutoUpdateAt($due);

        $this->artisan('lcp:auto-update')->assertExitCode(1);

        $this->assertSame($due, app(LcpScheduleService::class)->getAutoUpdateAt()->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('repuestos_snapshots', 0);
        $this->assertEquals(50.00, (float) DB::table('repuestos')->where('codigo_articulo', '001-A')->value('precio_costo'));
        $run = LcpRun::firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertStringNotContainsString('secret-password', (string) $run->error);
        $this->assertStringNotContainsString('secret-user', json_encode($run->toArray()));
    }

    public function test_row_error_rolls_back_snapshot_and_all_changes_in_auto_update(): void
    {
        $this->fakePortalResponse([
            ['codigo' => '001-A', 'linea' => 'CAMBIADA', 'marcaVehiculo' => 'V', 'modeloVehiculo' => 'M', 'nombreMarca' => 'P', 'precio' => 999],
            ['codigo' => '002-B', 'linea' => 'NUEVA', 'marcaVehiculo' => 'V', 'modeloVehiculo' => 'M', 'nombreMarca' => 'P', 'precio' => 200],
        ]);
        $this->seedRow('001-A', 'ORIGINAL', 50.00, 'Disponible');
        DB::statement("CREATE TRIGGER test_abort_update BEFORE UPDATE ON repuestos WHEN NEW.precio_costo > 500 BEGIN SELECT RAISE(ABORT, 'forced-update-error'); END");

        $due = now()->subMinute()->format('Y-m-d H:i:s');
        app(LcpScheduleService::class)->setAutoUpdateAt($due);

        $this->artisan('lcp:auto-update')->assertExitCode(1);

        $this->assertSame($due, app(LcpScheduleService::class)->getAutoUpdateAt()->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('repuestos_snapshots', 0);
        $this->assertDatabaseCount('repuestos_snapshot_items', 0);
        $this->assertDatabaseCount('repuestos', 1);
        $this->assertEquals(50.00, (float) DB::table('repuestos')->where('codigo_articulo', '001-A')->value('precio_costo'));
        $this->assertDatabaseHas('lcp_runs', ['operation' => 'auto_update', 'status' => 'failed']);
    }

    private function seedRow(string $codigo, string $linea, float $precio, string $estado): void
    {
        DB::table('repuestos')->insert([
            'proveedor' => 'La Casa del Palier',
            'codigo_articulo' => $codigo,
            'descripcion' => $linea,
            'linea' => $linea,
            'precio_lista' => $precio,
            'precio_costo' => $precio,
            'estado' => $estado,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function fakePortalResponse(mixed $data, int $status = 200, array $headers = []): void
    {
        Http::fake([
            'paliers.azurewebsites.net/api/auth/login' => Http::response(['accessToken' => 'opaque-login-token'], 200, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Set-Cookie' => 'paliers.refresh=opaque-refresh-value; HttpOnly; Secure; Path=/; Domain=paliers.azurewebsites.net',
            ]),
            'paliers.azurewebsites.net/api/auth/refresh' => Http::response(['accessToken' => 'opaque-bearer-token', 'expiresIn' => 3600], 200, [
                'Content-Type' => 'application/json; charset=utf-8',
            ]),
            'paliers.azurewebsites.net/api/producto/GetWithLoadOptions' => Http::response(
                is_string($data) ? $data : json_encode(['data' => $data]),
                $status,
                $headers !== [] ? $headers : ['Content-Type' => 'application/json; charset=utf-8']
            ),
        ]);
    }
}
