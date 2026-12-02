<?php

namespace App\Http\Controllers\Api;

use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Proveedores (solo Administrador).
 */
class ProveedorController extends ApiController
{
    private const ENTEROS = ['id_proveedor', 'id_persona'];

    public function index(): JsonResponse
    {
        return $this->ok($this->tipar(Proveedor::obtenerTodos(), self::ENTEROS));
    }

    public function show(int $id): JsonResponse
    {
        $proveedor = Proveedor::obtenerPorId($id);

        return $proveedor
            ? $this->ok($this->tiparFila($proveedor, self::ENTEROS))
            : $this->noEncontrado('Proveedor no encontrado.');
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request);

        return $this->resultado(Proveedor::registrar($datos), 'Proveedor registrado correctamente.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $proveedor = Proveedor::obtenerPorId($id);

        if (! $proveedor) {
            return $this->noEncontrado('Proveedor no encontrado.');
        }

        $datos = $this->validar($request, (int) $proveedor['id_persona']);

        $resultado = Proveedor::editar($id, $datos['nombre'], $datos['telefono'], $datos['correo'], $datos['frecuencia_entrega']);

        return $this->resultado($resultado, 'Proveedor actualizado correctamente.');
    }

    public function toggleEstado(int $id): JsonResponse
    {
        $proveedor = Proveedor::obtenerPorId($id);

        if (! $proveedor) {
            return $this->noEncontrado('Proveedor no encontrado.');
        }

        $quedaActivo = $proveedor['estado'] !== 'activo';

        return $this->resultado(
            Proveedor::toggleEstado($id),
            'El proveedor fue '.($quedaActivo ? 'activado.' : 'desactivado.'),
            200,
            ['estado' => $quedaActivo ? 'activo' : 'inactivo']
        );
    }

    public function destroy(int $id): JsonResponse
    {
        if (! Proveedor::obtenerPorId($id)) {
            return $this->noEncontrado('Proveedor no encontrado.');
        }

        return $this->resultado(Proveedor::eliminar($id), 'Proveedor eliminado correctamente.');
    }

    /**
     * @return array{nombre: string, telefono: string, correo: string, frecuencia_entrega: string}
     */
    private function validar(Request $request, ?int $idPersona = null): array
    {
        $unico = 'unique:people,correo'.($idPersona ? ','.$idPersona.',id_persona' : '');

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'correo' => ['required', 'email', 'max:255', $unico],
            'frecuencia_entrega' => ['nullable', 'string', 'max:255'],
        ], [
            'nombre.required' => 'El nombre del proveedor es obligatorio.',
            'correo.required' => 'El correo del proveedor es obligatorio.',
            'correo.unique' => 'El correo electrónico ya está registrado.',
        ]);

        return [
            'nombre' => trim($datos['nombre']),
            'telefono' => trim((string) ($datos['telefono'] ?? '')),
            'correo' => trim($datos['correo']),
            'frecuencia_entrega' => trim((string) ($datos['frecuencia_entrega'] ?? '')),
        ];
    }
}
