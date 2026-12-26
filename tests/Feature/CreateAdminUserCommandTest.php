<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_create_prompts_for_a_password_and_stores_it_hashed(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Nombre del administrador', 'Admin Local')
            ->expectsQuestion('Correo del administrador', 'admin@local.test')
            ->expectsQuestion('Contraseña del administrador (no se muestra)', 'clave-local-segura-123')
            ->expectsQuestion('Confirme la contraseña', 'clave-local-segura-123')
            ->expectsOutput('Usuario administrador creado.')
            ->assertExitCode(0);

        $user = User::where('email', 'admin@local.test')->firstOrFail();

        $this->assertTrue(Hash::check('clave-local-segura-123', $user->password));
    }

    public function test_admin_create_rejects_a_short_password(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Nombre del administrador', 'Admin Local')
            ->expectsQuestion('Correo del administrador', 'admin@local.test')
            ->expectsQuestion('Contraseña del administrador (no se muestra)', 'corta')
            ->expectsQuestion('Confirme la contraseña', 'corta')
            ->expectsOutput('La contraseña debe tener al menos 12 caracteres.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'admin@local.test']);
    }
}
