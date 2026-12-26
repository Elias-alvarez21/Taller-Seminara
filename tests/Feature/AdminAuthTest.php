<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_redirects_guest_to_login(): void
    {
        $response = $this->get('/admin');

        $response->assertRedirect('/admin/login');
    }

    public function test_login_page_is_accessible(): void
    {
        $response = $this->get('/admin/login');

        $response->assertStatus(200);
        $response->assertSee('Ingreso al area administrativa');
    }

    public function test_admin_can_login_with_valid_credentials(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@local.test',
            'password' => Hash::make('clave-segura-123'),
        ]);

        $response = $this->post('/admin/login', [
            'email' => 'admin@local.test',
            'password' => 'clave-segura-123',
        ]);

        $response->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);

        $admin = $this->get('/admin');
        $admin->assertStatus(200);
        $admin->assertSee('Area administrativa');
        $admin->assertSee('admin@local.test');
    }

    public function test_login_rejects_invalid_password(): void
    {
        User::create([
            'name' => 'Admin',
            'email' => 'admin@local.test',
            'password' => Hash::make('clave-segura-123'),
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => 'admin@local.test',
            'password' => 'incorrecta',
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_limited_after_five_attempts(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/admin/login')->post('/admin/login', [
                'email' => 'admin@local.test',
                'password' => 'incorrecta',
            ])->assertRedirect('/admin/login');
        }

        $this->post('/admin/login', [
            'email' => 'admin@local.test',
            'password' => 'incorrecta',
        ])->assertTooManyRequests();
    }

    public function test_logout_clears_session(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@local.test',
            'password' => Hash::make('clave-segura-123'),
        ]);

        $this->actingAs($user);
        $response = $this->post('/admin/logout');

        $response->assertRedirect('/admin/login');
        $this->assertGuest();
    }
}
