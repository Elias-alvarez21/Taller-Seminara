<?php

namespace Tests\Feature;

use App\Models\LcpRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LcpSchedulePanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'admin@test.local'], ['name' => 'Admin', 'password' => Hash::make('safe-password')]);
    }

    public function test_guest_cannot_configure_schedule(): void
    {
        $this->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '1',
            'auto_update_date' => now()->addDay()->format('Y-m-d'),
            'auto_update_hour' => '8',
            'auto_update_minute' => '30',
        ])->assertRedirect('/admin/login');

        $this->assertDatabaseCount('lcp_settings', 0);
        $this->assertDatabaseCount('lcp_runs', 0);
    }

    public function test_admin_can_enable_future_date_and_later_disable_it(): void
    {
        config(['app.timezone' => 'Europe/Madrid']);
        $future = now()->addDay()->startOfDay();
        $date = $future->format('Y-m-d');

        $this->actingAs($this->admin())->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '1',
            'auto_update_date' => $date,
            'auto_update_hour' => '8',
            'auto_update_minute' => '30',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(
            $date . ' 08:30:00',
            DB::table('lcp_settings')->where('key', 'auto_update_at')->value('value')
        );
        $this->assertDatabaseHas('lcp_runs', ['operation' => 'schedule', 'status' => 'succeeded']);

        $this->get('/admin')
            ->assertOk()
            ->assertSee($date)
            ->assertSee('08:30')
            ->assertSee('name="auto_update_date"', false)
            ->assertSee('<input type="text"', false)
            ->assertSee('<select', false)
            ->assertDontSee('datetime-local');

        $this->actingAs($this->admin())->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '0',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertNull(DB::table('lcp_settings')->where('key', 'auto_update_at')->value('value'));
        $this->assertSame(2, LcpRun::where('operation', 'schedule')->where('status', 'succeeded')->count());
    }

    public function test_schedule_rejects_past_or_invalid_date_without_running_operation(): void
    {
        $admin = $this->admin();
        $past = now()->subDay()->format('Y-m-d');

        $this->actingAs($admin)->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '1',
            'auto_update_date' => $past,
            'auto_update_hour' => '8',
            'auto_update_minute' => '30',
        ])->assertSessionHasErrors('auto_update_date');

        $this->actingAs($admin)->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '1',
        ])->assertSessionHasErrors('auto_update_date');

        $this->actingAs($admin)->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '1',
            'auto_update_date' => 'no-es-fecha',
            'auto_update_hour' => '8',
            'auto_update_minute' => '30',
        ])->assertSessionHasErrors('auto_update_date');

        $this->assertDatabaseCount('lcp_settings', 0);
        $this->assertDatabaseCount('lcp_runs', 0);
    }

    public function test_schedule_does_not_expose_credentials_in_panel_or_runs(): void
    {
        config(['import.lcp.username' => 'hidden-user', 'import.lcp.password' => 'hidden-password']);
        $future = now()->addDay()->format('Y-m-d');

        $this->actingAs($this->admin())->post('/admin/lcp/schedule', [
            'auto_update_enabled' => '1',
            'auto_update_date' => $future,
            'auto_update_hour' => '9',
            'auto_update_minute' => '0',
        ])->assertRedirect();

        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('hidden-user')
            ->assertDontSee('hidden-password')
            ->assertDontSee('LCP_PASSWORD');

        $run = LcpRun::firstOrFail();
        $this->assertStringNotContainsString('hidden-password', json_encode($run->toArray()));
    }
}
