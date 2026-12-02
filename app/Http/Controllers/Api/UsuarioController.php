<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\UsuarioResource;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Gestión de usuarios del sistema (solo Administrador).
 */
class UsuarioController extends ApiController
{
    public function index(): JsonResponse
    {
        $usuarios = Usuario::with(['persona', 'rol'])->orderBy('id_usuario')->get();

        return $this->ok($usuarios->map(fn (Usuario $usuario): array => $this->formatear($usuario))->all());
    }

    public function roles(): JsonResponse
    {
        return $this->ok(Rol::orderBy('id_rol')->get(['id_rol', 'nombre'])->toArray());
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'correo' => ['required', 'email', 'max:255', 'unique:people,correo'],
            'password' => ['required', 'string', 'min:6'],
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
        ], [
            'correo.unique' => 'El correo ya está registrado.',
            'password.min' => 'La contraseña debe tener mínimo 6 caracteres.',
            'id_rol.exists' => 'El rol seleccionado no es válido.',
        ]);

        try {
            $usuario = DB::transaction(function () use ($datos): Usuario {
                $persona = Persona::create([
                    'nombre' => trim($datos['nombre']),
                    'telefono' => trim((string) ($datos['telefono'] ?? '')),
                    'correo' => trim($datos['correo']),
                    'estado' => 1,
                ]);

                return Usuario::create([
                    'id_persona' => $persona->id_persona,
                    'id_rol' => (int) $datos['id_rol'],
                    'contraseña' => Hash::make($datos['password']),
                    'estado' => 1,
                ]);
            });
        } catch (Throwable) {
            return $this->error('No se pudo crear el usuario.', 500);
        }

        return $this->ok($this->formatear($usuario->load(['persona', 'rol'])), 'Usuario creado correctamente.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $usuario = Usuario::with('persona')->find($id);

        if (! $usuario) {
            return $this->noEncontrado('El usuario no existe.');
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
            'password' => ['nullable', 'string', 'min:6'],
        ], [
            'id_rol.exists' => 'El rol no es válido.',
            'password.min' => 'La contraseña debe tener mínimo 6 caracteres.',
        ]);

        if ((int) $usuario->id_usuario === (int) $this->usuario($request)->id_usuario
            && (int) $datos['id_rol'] !== (int) $usuario->id_rol) {
            return $this->error('No puedes cambiar tu propio rol.');
        }

        if ($usuario->persona) {
            $usuario->persona->nombre = trim($datos['nombre']);
            $usuario->persona->telefono = trim((string) ($datos['telefono'] ?? ''));
            $usuario->persona->save();
        }

        $usuario->id_rol = (int) $datos['id_rol'];

        if (! empty($datos['password'])) {
            $usuario->contraseña = Hash::make($datos['password']);
        }

        $usuario->save();

        return $this->ok($this->formatear($usuario->load(['persona', 'rol'])), 'Usuario actualizado correctamente.');
    }

    public function toggleEstado(Request $request, int $id): JsonResponse
    {
        $usuario = Usuario::find($id);

        if (! $usuario) {
            return $this->noEncontrado('El usuario no existe.');
        }

        if ((int) $usuario->id_usuario === (int) $this->usuario($request)->id_usuario) {
            return $this->error('No puedes desactivar tu propia cuenta.');
        }

        $usuario->estado = (int) $usuario->estado === 1 ? 0 : 1;
        $usuario->save();

        if ((int) $usuario->estado === 0) {
            $usuario->tokens()->delete();
        }

        return $this->ok(
            ['estado' => (int) $usuario->estado === 1],
            (int) $usuario->estado === 1 ? 'Usuario activado.' : 'Usuario desactivado.'
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $usuario = Usuario::find($id);

        if (! $usuario) {
            return $this->noEncontrado('El usuario no existe.');
        }

        if ((int) $usuario->id_usuario === (int) $this->usuario($request)->id_usuario) {
            return $this->error('No puedes eliminar tu propia cuenta.');
        }

        try {
            $usuario->tokens()->delete();
            $usuario->delete();
        } catch (Throwable) {
            return $this->error('No se puede eliminar el usuario porque tiene registros asociados. Puedes desactivarlo.');
        }

        return $this->ok(null, 'Usuario eliminado correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(Usuario $usuario): array
    {
        return [
            ...(new UsuarioResource($usuario))->resolve(),
            'id_rol' => (int) $usuario->id_rol,
            'estado' => (int) $usuario->estado === 1,
        ];
    }
}
