<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UsuarioResource;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['required', 'string', 'max:20'],
            'correo' => ['required', 'email', 'max:255', 'unique:people,correo'],
            'password' => ['required', 'string', 'min:6', 'max:255'],
            'confirmar_password' => ['required', 'same:password'],
            'rol' => ['prohibited'],
            'id_rol' => ['prohibited'],
        ]);

        $rolVendedor = Rol::where('nombre', 'Vendedor')->first();

        if ($rolVendedor === null) {
            abort(500, 'El rol Vendedor no está configurado.');
        }

        $usuario = DB::transaction(function () use ($validated, $rolVendedor): Usuario {
            $persona = Persona::create([
                'nombre' => $validated['nombre'],
                'telefono' => $validated['telefono'],
                'correo' => $validated['correo'],
                'estado' => 1,
            ]);

            return Usuario::create([
                'id_persona' => $persona->id_persona,
                'id_rol' => $rolVendedor->id_rol,
                'contraseña' => Hash::make($validated['password']),
                'estado' => 1,
            ])->load(['persona', 'rol']);
        });

        return $this->authenticatedResponse($request, $usuario, 'Cuenta creada correctamente.', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'correo' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $usuario = Usuario::with(['persona', 'rol'])
            ->whereHas('persona', fn ($query) => $query->where('correo', $validated['correo']))
            ->first();

        if ($usuario === null || ! Hash::check($validated['password'], $usuario->contraseña)) {
            return response()->json(['message' => 'Correo o contraseña incorrectos.'], 401);
        }

        if ((int) $usuario->estado !== 1 || (int) $usuario->persona->estado !== 1) {
            return response()->json(['message' => 'La cuenta está inactiva.'], 403);
        }

        return $this->authenticatedResponse($request, $usuario, 'Inicio de sesión exitoso.', 200);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $usuario->loadMissing(['persona', 'rol']);

        if ((int) $usuario->estado !== 1 || (int) $usuario->persona->estado !== 1) {
            return response()->json(['message' => 'La cuenta está inactiva.'], 403);
        }

        return response()->json([
            'data' => [
                'usuario' => new UsuarioResource($usuario),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $accessToken = $usuario->currentAccessToken();

        if ($accessToken instanceof PersonalAccessToken) {
            $accessToken->delete();
        } elseif ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    private function authenticatedResponse(
        Request $request,
        Usuario $usuario,
        string $message,
        int $status
    ): JsonResponse {
        if ($request->hasSession()) {
            Auth::guard('web')->login($usuario);
            $request->session()->regenerate();

            return response()->json([
                'message' => $message,
                'data' => [
                    'usuario' => new UsuarioResource($usuario),
                ],
            ], $status);
        }

        $token = $usuario->createToken('flutter-mobile', ['*'], now()->addDays(30));

        return response()->json([
            'message' => $message,
            'data' => [
                'usuario' => new UsuarioResource($usuario),
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $token->accessToken->expires_at?->toISOString(),
            ],
        ], $status);
    }
}
