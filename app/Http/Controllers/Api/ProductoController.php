<?php

namespace App\Http\Controllers\Api;

use App\Models\Producto;
use App\Support\ImagenProducto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Productos. Administrador: todos. Vendedor: solo los que él registró.
 *
 * Crear y editar reciben multipart/form-data cuando se envía `imagen`.
 * Por eso la edición es POST /productos/{id} (PHP no lee archivos en PUT).
 */
class ProductoController extends ApiController
{
    private const ENTEROS = ['id_producto', 'id_categoria', 'id_usuario', 'stock_actual', 'stock_minimo'];

    public function index(Request $request): JsonResponse
    {
        $productos = array_map(
            fn (array $producto): array => $this->formatear($producto),
            Producto::obtenerTodos($this->filtroUsuario($request))
        );

        return $this->ok(array_values($productos));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $producto = Producto::obtenerPorId($id);

        if (! $producto) {
            return $this->noEncontrado('Producto no encontrado.');
        }

        if (! $this->puedeOperar($request, $producto['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes ver un producto que no es tuyo.');
        }

        return $this->ok($this->formatear($producto));
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request);

        if (Producto::existeNombre($datos['nombre'])) {
            return $this->error('Ya existe un producto registrado con ese nombre.');
        }

        $imagen = null;

        if ($request->hasFile('imagen')) {
            $imagen = ImagenProducto::guardar($request->file('imagen'));

            if ($imagen === false) {
                return $this->error('La imagen no es válida, supera los 2 MB o no se pudo guardar.');
            }
        }

        $resultado = Producto::registrar([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? '',
            'id_categoria' => $datos['id_categoria'],
            'imagen' => $imagen,
            'id_usuario' => (int) $this->usuario($request)->id_usuario,
        ]);

        if (is_int($resultado) && $resultado > 0) {
            return $this->ok($this->formatear(Producto::obtenerPorId($resultado) ?? []), 'Producto registrado correctamente.', 201);
        }

        ImagenProducto::eliminar($imagen ?: null);

        return $this->error(is_string($resultado) ? $resultado : 'No fue posible registrar el producto.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $producto = Producto::obtenerPorId($id);

        if (! $producto) {
            return $this->noEncontrado('Producto no encontrado.');
        }

        if (! $this->puedeOperar($request, $producto['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes editar un producto que no es tuyo.');
        }

        $datos = $this->validar($request);

        if (Producto::existeNombre($datos['nombre'], $id)) {
            return $this->error('Ya existe otro producto con ese nombre.');
        }

        $imagen = null;

        if ($request->hasFile('imagen')) {
            $imagen = ImagenProducto::guardar($request->file('imagen'));

            if ($imagen === false) {
                return $this->error('La nueva imagen no es válida, supera los 2 MB o no se pudo guardar.');
            }
        }

        $cambios = [
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? '',
            'id_categoria' => $datos['id_categoria'],
        ];

        if ($imagen !== null) {
            $cambios['imagen'] = $imagen;
        }

        $resultado = Producto::editar($id, $cambios);

        if ($resultado === true) {
            if ($imagen !== null) {
                ImagenProducto::eliminar($producto['imagen'] ?? null, $imagen);
            }

            return $this->ok($this->formatear(Producto::obtenerPorId($id) ?? []), 'Producto actualizado correctamente.');
        }

        return $this->error(is_string($resultado) ? $resultado : 'No fue posible actualizar el producto.');
    }

    public function toggleEstado(Request $request, int $id): JsonResponse
    {
        $producto = Producto::obtenerPorId($id);

        if (! $producto) {
            return $this->noEncontrado('Producto no encontrado.');
        }

        if (! $this->puedeOperar($request, $producto['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes cambiar el estado de un producto que no es tuyo.');
        }

        $quedaActivo = ! (bool) $producto['estado'];

        return $this->resultado(
            Producto::toggleEstado($id),
            $quedaActivo ? 'Producto activado.' : 'Producto desactivado.',
            200,
            ['estado' => $quedaActivo]
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $producto = Producto::obtenerPorId($id);

        if (! $producto) {
            return $this->noEncontrado('Producto no encontrado.');
        }

        if (! $this->puedeOperar($request, $producto['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes eliminar un producto que no es tuyo.');
        }

        $resultado = Producto::eliminar($id);

        if ($resultado === true) {
            ImagenProducto::eliminar($producto['imagen'] ?? null);
        }

        return $this->resultado($resultado, 'Producto eliminado correctamente.');
    }

    /**
     * @return array{nombre: string, descripcion?: string|null, id_categoria: int}
     */
    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string'],
            'id_categoria' => ['required', 'integer', 'exists:categories,id_categoria'],
            'imagen' => ['nullable', 'file'],
        ], [
            'nombre.required' => 'Debes ingresar el nombre del producto.',
            'id_categoria.required' => 'Debes seleccionar una categoría.',
            'id_categoria.exists' => 'La categoría seleccionada no existe.',
        ]);

        $datos['nombre'] = trim($datos['nombre']);
        $datos['id_categoria'] = (int) $datos['id_categoria'];

        return $datos;
    }

    /**
     * @param  array<string, mixed>  $producto
     * @return array<string, mixed>
     */
    private function formatear(array $producto): array
    {
        $producto = $this->tiparFila($producto, self::ENTEROS);
        $producto['estado'] = (bool) ($producto['estado'] ?? false);
        $producto['imagen_url'] = ImagenProducto::url($producto['imagen'] ?? null);

        return $producto;
    }
}
