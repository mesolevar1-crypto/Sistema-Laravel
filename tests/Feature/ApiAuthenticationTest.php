<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private Rol $administrador;

    private Rol $vendedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrador = Rol::create(['nombre' => 'Administrador']);
        $this->vendedor = Rol::create(['nombre' => 'Vendedor']);
    }

    public function test_public_registration_creates_a_vendedor_with_a_hashed_password(): void
    {
        $response = $this->postJson('/api/register', [
            'nombre' => 'Ana Vendedor',
            'telefono' => '3001234567',
            'correo' => 'ana@example.com',
            'password' => 'secret123',
            'confirmar_password' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.usuario.nombre', 'Ana Vendedor')
            ->assertJsonPath('data.usuario.correo', 'ana@example.com')
            ->assertJsonPath('data.usuario.rol', 'Vendedor')
            ->assertJsonPath('data.token_type', 'Bearer');

        $persona = Persona::where('correo', 'ana@example.com')->firstOrFail();
        $usuario = Usuario::where('id_persona', $persona->id_persona)->firstOrFail();

        $this->assertSame($this->vendedor->id_rol, $usuario->id_rol);
        $this->assertTrue(Hash::check('secret123', $usuario->contraseña));
    }

    public function test_existing_web_registration_still_creates_a_vendedor(): void
    {
        $this->post('/registro', [
            'nombre' => 'Vendedor Web',
            'telefono' => '3001234567',
            'correo' => 'web-register@example.com',
            'password' => 'secret123',
            'confirmar_password' => 'secret123',
            'terminos' => 'on',
            'rol' => 'Administrador',
            'id_rol' => $this->administrador->id_rol,
        ])->assertRedirect(route('registro'))
            ->assertSessionHas('registro_alert.title', 'Cuenta creada');

        $persona = Persona::where('correo', 'web-register@example.com')->firstOrFail();
        $usuario = Usuario::where('id_persona', $persona->id_persona)->firstOrFail();

        $this->assertSame($this->vendedor->id_rol, $usuario->id_rol);
    }

    public function test_registration_rejects_role_assignment_from_the_client(): void
    {
        $this->postJson('/api/register', [
            'nombre' => 'Intento Admin',
            'telefono' => '3001234567',
            'correo' => 'attacker@example.com',
            'password' => 'secret123',
            'confirmar_password' => 'secret123',
            'rol' => 'Administrador',
            'id_rol' => $this->administrador->id_rol,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['rol', 'id_rol']);

        $this->assertDatabaseMissing('people', ['correo' => 'attacker@example.com']);
    }

    public function test_registration_returns_field_errors_for_invalid_input(): void
    {
        $this->postJson('/api/register', [
            'nombre' => '',
            'telefono' => '3001234567',
            'correo' => 'no-es-correo',
            'password' => 'secret123',
            'confirmar_password' => 'different',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'correo', 'confirmar_password']);
    }

    public function test_login_me_and_logout_use_a_revocable_bearer_token(): void
    {
        $usuario = $this->createUsuario('login@example.com', 'secret123', $this->vendedor);

        $login = $this->postJson('/api/login', [
            'correo' => 'login@example.com',
            'password' => 'secret123',
        ]);

        $login->assertOk()
            ->assertJsonPath('data.usuario.rol', 'Vendedor')
            ->assertJsonPath('data.token_type', 'Bearer');

        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.usuario.correo', 'login@example.com');

        $this->withToken($token)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Sesión cerrada correctamente.');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $usuario->id_usuario]);
    }

    public function test_login_returns_unauthorized_for_incorrect_credentials(): void
    {
        $this->createUsuario('login@example.com', 'secret123', $this->vendedor);

        $this->postJson('/api/login', [
            'correo' => 'login@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Correo o contraseña incorrectos.');
    }

    public function test_first_party_web_login_uses_a_session_instead_of_returning_a_token(): void
    {
        $usuario = $this->createUsuario('web@example.com', 'secret123', $this->vendedor);

        $response = $this->withHeaders(['Origin' => 'http://localhost'])
            ->postJson('/api/login', [
                'correo' => 'web@example.com',
                'password' => 'secret123',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.usuario.correo', 'web@example.com');
        $this->assertArrayNotHasKey('token', $response->json('data'));
        $this->assertAuthenticatedAs($usuario);

        $this->withHeaders(['Origin' => 'http://localhost'])->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.usuario.correo', 'web@example.com');

        $this->withHeaders(['Origin' => 'http://localhost'])->postJson('/api/logout')
            ->assertOk();
        $this->assertGuest('web');
    }

    public function test_only_administrators_can_open_administrative_routes(): void
    {
        $vendedor = $this->createUsuario('seller@example.com', 'secret123', $this->vendedor);
        $administrador = $this->createUsuario('admin@example.com', 'secret123', $this->administrador);

        $this->actingAs($vendedor)->get('/admin')->assertForbidden();
        $this->actingAs($vendedor)->get('/admin/usuarios')->assertForbidden();
        $this->actingAs($administrador)->get('/admin')->assertOk();
    }

    private function createUsuario(string $correo, string $password, Rol $rol): Usuario
    {
        $persona = Persona::create([
            'nombre' => 'Usuario de prueba',
            'telefono' => '3001234567',
            'correo' => $correo,
            'estado' => 1,
        ]);

        return Usuario::create([
            'id_persona' => $persona->id_persona,
            'id_rol' => $rol->id_rol,
            'contraseña' => Hash::make($password),
            'estado' => 1,
        ]);
    }
}
