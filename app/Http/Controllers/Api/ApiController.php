<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Base de los controladores de la API móvil.
 *
 * El alcance de los datos se decide por el ROL del usuario del token
 * (no por el nombre de la ruta, como en la web):
 *   - Administrador -> ve y opera sobre todo.
 *   - Vendedor      -> solo sobre lo que él registró (id_usuario).
 *
 * Los modelos del proyecto devuelven `true` cuando todo sale bien o un
 * string con el mensaje de error; resultado() convierte eso a JSON.
 */
abstract class ApiController extends Controller
{
    protected function usuario(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $usuario->loadMissing('rol');

        return $usuario;
    }

    protected function esAdministrador(Request $request): bool
    {
        return mb_strtolower(trim((string) $this->usuario($request)->rol?->nombre)) === 'administrador';
    }

    /**
     * id_usuario para filtrar listados: null para el administrador (ve todo).
     */
    protected function filtroUsuario(Request $request): ?int
    {
        return $this->esAdministrador($request) ? null : (int) $this->usuario($request)->id_usuario;
    }

    /**
     * ¿El registro (con su id_usuario dueño) puede ser operado por quien llama?
     */
    protected function puedeOperar(Request $request, mixed $idUsuarioDueno): bool
    {
        return $this->esAdministrador($request)
            || (int) $idUsuarioDueno === (int) $this->usuario($request)->id_usuario;
    }

    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        $cuerpo = ['message' => $message];

        if ($data !== null) {
            $cuerpo['data'] = $data;
        }

        return response()->json($cuerpo, $status);
    }

    protected function error(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }

    protected function noEncontrado(string $message = 'Registro no encontrado.'): JsonResponse
    {
        return $this->error($message, 404);
    }

    protected function sinPermiso(string $message = 'No tienes permiso sobre este registro.'): JsonResponse
    {
        return $this->error($message, 403);
    }

    /**
     * Convierte el `true | string` que devuelven los modelos en una respuesta JSON.
     */
    protected function resultado(mixed $resultado, string $mensajeExito, int $status = 200, mixed $data = null): JsonResponse
    {
        if ($resultado === true || (is_int($resultado) && $resultado > 0) || is_array($resultado)) {
            return $this->ok($data, $mensajeExito, $status);
        }

        return $this->error(is_string($resultado) ? $resultado : 'No fue posible completar la operación.');
    }

    /**
     * Normaliza tipos numéricos que la BD devuelve como string.
     *
     * @param  array<int, array<string, mixed>>  $filas
     * @param  array<int, string>  $enteros
     * @param  array<int, string>  $decimales
     * @return array<int, array<string, mixed>>
     */
    protected function tipar(array $filas, array $enteros = [], array $decimales = []): array
    {
        return array_map(fn (array $fila): array => $this->tiparFila($fila, $enteros, $decimales), array_values($filas));
    }

    /**
     * @param  array<string, mixed>  $fila
     * @param  array<int, string>  $enteros
     * @param  array<int, string>  $decimales
     * @return array<string, mixed>
     */
    protected function tiparFila(array $fila, array $enteros = [], array $decimales = []): array
    {
        foreach ($enteros as $campo) {
            if (array_key_exists($campo, $fila) && $fila[$campo] !== null) {
                $fila[$campo] = (int) $fila[$campo];
            }
        }

        foreach ($decimales as $campo) {
            if (array_key_exists($campo, $fila) && $fila[$campo] !== null) {
                $fila[$campo] = (float) $fila[$campo];
            }
        }

        return $fila;
    }
}
