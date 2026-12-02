<?php

namespace App\Http\Controllers\Api;

use App\Models\Inventario;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Inventario. Administrador: todo. Vendedor: solo el de sus productos.
 */
class InventarioController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $buscar = trim((string) $request->input('buscar', ''));
        $estado = trim((string) $request->input('estado', ''));

        $filas = Inventario::obtenerTodos($buscar, $estado);
        $idUsuario = $this->filtroUsuario($request);

        if ($idUsuario !== null) {
            $propios = array_column(Producto::obtenerTodos($idUsuario), 'id_producto');
            $propios = array_flip(array_map('intval', $propios));
            $filas = array_filter($filas, fn (array $fila): bool => isset($propios[(int) $fila['id_producto']]));
        }

        $filas = array_map(function (array $fila): array {
            $fila['estado_stock'] = $this->estadoStock((int) $fila['stock_actual'], (int) $fila['stock_minimo']);

            return $fila;
        }, $this->tipar($filas, ['id_producto', 'id_inventario', 'stock_actual', 'stock_minimo']));

        return $this->ok([
            'resumen' => [
                'total_productos' => count($filas),
                'total_unidades' => array_sum(array_column($filas, 'stock_actual')),
                'stock_bajo' => count(array_filter($filas, fn (array $f): bool => $f['estado_stock'] === 'bajo')),
                'agotados' => count(array_filter($filas, fn (array $f): bool => $f['estado_stock'] === 'agotado')),
            ],
            'inventario' => $filas,
        ]);
    }

    public function update(Request $request, int $idProducto): JsonResponse
    {
        $producto = Producto::obtenerPorId($idProducto);

        if (! $producto) {
            return $this->noEncontrado('Producto no encontrado.');
        }

        if (! $this->puedeOperar($request, $producto['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No puedes actualizar el inventario de un producto que no es tuyo.');
        }

        $datos = $request->validate([
            'stock_actual' => ['required', 'integer', 'min:0'],
            'stock_minimo' => ['required', 'integer', 'min:0'],
        ], [
            'stock_actual.min' => 'El stock no puede ser negativo.',
            'stock_minimo.min' => 'El stock mínimo no puede ser negativo.',
        ]);

        $resultado = Inventario::actualizarStock($idProducto, (int) $datos['stock_actual'], (int) $datos['stock_minimo']);

        return $this->resultado($resultado, 'Inventario actualizado correctamente.');
    }

    private function estadoStock(int $stockActual, int $stockMinimo): string
    {
        if ($stockActual <= 0) {
            return 'agotado';
        }

        return $stockActual <= $stockMinimo ? 'bajo' : 'disponible';
    }
}
