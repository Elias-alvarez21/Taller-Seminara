<?php

namespace Tests\Feature;

use App\Models\LcpRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminLcpPanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('safe-password')]);
    }

    public function test_guest_cannot_view_or_start_lcp_operations(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/lcp/download', ['mode' => 'validate'])->assertRedirect('/admin/login');
        $this->assertDatabaseCount('lcp_runs', 0);
    }

    public function test_authenticated_admin_can_validate_and_dashboard_shows_history_without_secrets(): void
    {
        config(['import.lcp.username' => 'hidden-user', 'import.lcp.password' => 'hidden-password']);
        $this->fakePortalResponse(
            json_encode(['data' => [['codigo' => 'A', 'linea' => 'B', 'marcaVehiculo' => 'C', 'modeloVehiculo' => 'D', 'nombreMarca' => 'E', 'precio' => 1]]]),
            200,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
        $this->actingAs($this->admin())->post('/admin/lcp/download', ['mode' => 'validate'])->assertRedirect();
        $this->assertDatabaseHas('lcp_runs', ['operation' => 'validate', 'status' => 'succeeded']);
        $page = $this->get('/admin')->assertOk()->assertSee('Validar descarga remota')->assertSee('Catálogo validado');
        $page->assertDontSee('hidden-user')->assertDontSee('hidden-password')->assertDontSee('LCP_USERNAME')->assertDontSee('LCP_PASSWORD');
    }

    public function test_failed_operation_records_sanitized_error_and_never_secret_message(): void
    {
        config(['import.lcp.username' => 'secret-user', 'import.lcp.password' => 'secret-password']);
        $this->fakePortalResponse('secret-password', 500, ['Content-Type' => 'text/plain']);
        $this->actingAs($this->admin())->post('/admin/lcp/download', ['mode' => 'download'])->assertRedirect();
        $run = LcpRun::firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertStringNotContainsString('secret-password', $run->error);
        $this->assertStringNotContainsString('secret-user', json_encode($run->toArray()));
        $this->get('/admin')->assertDontSee('secret-password')->assertDontSee('secret-user');
    }

    public function test_download_action_requires_valid_mode(): void
    {
        $this->actingAs($this->admin())->post('/admin/lcp/download', ['mode' => 'other'])->assertSessionHasErrors('mode');
        $this->assertDatabaseCount('lcp_runs', 0);
    }

    private function fakePortalResponse(string $body, int $status, array $headers): void
    {
        Http::fake([
            'paliers.azurewebsites.net/api/auth/login' => Http::response(['accessToken' => 'opaque-login-token'], 200, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Set-Cookie' => 'paliers.refresh=opaque-refresh-value; HttpOnly; Secure; Path=/; Domain=paliers.azurewebsites.net',
            ]),
            'paliers.azurewebsites.net/api/auth/refresh' => Http::response(['accessToken' => 'opaque-bearer-token', 'expiresIn' => 3600], 200, [
                'Content-Type' => 'application/json; charset=utf-8',
            ]),
            'paliers.azurewebsites.net/api/producto/GetWithLoadOptions' => Http::response($body, $status, $headers),
        ]);
    }
}
