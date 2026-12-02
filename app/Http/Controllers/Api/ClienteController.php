<?php

namespace App\Http\Controllers\Api;

use App\Models\Cliente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Clientes. Administrador: todos. Vendedor: solo los que él registró.
 */
class ClienteController extends ApiController
{
    private const ENTEROS = ['id_cliente', 'id_persona', 'id_usuario'];

    public function index(Request $request): JsonResponse
    {
        $clientes = Cliente::obtenerTodos($this->filtroUsuario($request));

        return $this->ok($this->tipar($clientes, self::ENTEROS));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $cliente = Cliente::obtenerPorId($id);

        if (! $cliente) {
            return $this->noEncontrado('Cliente no encontrado.');
        }

        if (! $this->puedeOperar($request, $cliente['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes ver un cliente que no es tuyo.');
        }

        return $this->ok($this->tiparFila($cliente, self::ENTEROS));
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'correo' => ['required', 'email', 'max:255', 'unique:people,correo'],
        ], [
            'nombre.required' => 'El nombre del cliente es obligatorio.',
            'correo.required' => 'El correo del cliente es obligatorio.',
            'correo.unique' => 'El correo electrónico ya está registrado.',
        ]);

        $resultado = Cliente::registrar([
            'nombre' => trim($datos['nombre']),
            'telefono' => trim((string) ($datos['telefono'] ?? '')),
            'correo' => trim($datos['correo']),
        ], (int) $this->usuario($request)->id_usuario);

        return $this->resultado($resultado, 'Cliente registrado correctamente.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $cliente = Cliente::obtenerPorId($id);

        if (! $cliente) {
            return $this->noEncontrado('Cliente no encontrado.');
        }

        if (! $this->puedeOperar($request, $cliente['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes editar un cliente que no es tuyo.');
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'correo' => ['required', 'email', 'max:255', 'unique:people,correo,'.$cliente['id_persona'].',id_persona'],
        ], [
            'nombre.required' => 'El nombre del cliente es obligatorio.',
            'correo.required' => 'El correo del cliente es obligatorio.',
            'correo.unique' => 'El correo electrónico ya está registrado.',
        ]);

        $resultado = Cliente::editarCompleto(
            $id,
            trim($datos['nombre']),
            trim((string) ($datos['telefono'] ?? '')),
            trim($datos['correo'])
        );

        return $this->resultado($resultado, 'Cliente actualizado correctamente.');
    }

    public function toggleEstado(Request $request, int $id): JsonResponse
    {
        $cliente = Cliente::obtenerPorId($id);

        if (! $cliente) {
            return $this->noEncontrado('Cliente no encontrado.');
        }

        if (! $this->puedeOperar($request, $cliente['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes cambiar el estado de un cliente que no es tuyo.');
        }

        $quedaActivo = $cliente['estado'] !== 'activo';

        return $this->resultado(
            Cliente::cambiarEstado($id),
            'El cliente fue '.($quedaActivo ? 'activado.' : 'desactivado.'),
            200,
            ['estado' => $quedaActivo ? 'activo' : 'inactivo']
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $cliente = Cliente::obtenerPorId($id);

        if (! $cliente) {
            return $this->noEncontrado('Cliente no encontrado.');
        }

        if (! $this->puedeOperar($request, $cliente['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes eliminar un cliente que no es tuyo.');
        }

        return $this->resultado(Cliente::eliminarCliente($id), 'Cliente eliminado correctamente.');
    }
}
