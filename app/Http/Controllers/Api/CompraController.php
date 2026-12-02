<?php

namespace App\Http\Controllers\Api;

use App\Models\Compra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Compras a proveedores (solo Administrador). Registrar una compra
 * suma al inventario; eliminarla lo revierte (lo hace el modelo).
 */
class CompraController extends ApiController
{
    public function index(): JsonResponse
    {
        return $this->ok([
            'resumen' => $this->tiparFila(
                Compra::obtenerResumen(),
                ['total_compras', 'compras_hoy'],
                ['gasto_total', 'gasto_hoy']
            ),
            'compras' => $this->tipar(Compra::obtenerTodas(), ['id_compra'], ['total']),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $detalle = Compra::obtenerDetalle($id);

        if ($detalle === []) {
            return $this->noEncontrado('Compra no encontrada.');
        }

        return $this->ok($this->tipar(
            $detalle,
            ['id_detalle', 'cantidad', 'cantidad_por_unidad'],
            ['precio_unitario', 'subtotal']
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'id_proveedor' => ['required', 'integer', 'exists:suppliers,id_proveedor'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_producto' => ['required', 'integer', 'exists:products,id_producto'],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio_compra' => ['required', 'numeric', 'gt:0'],
            'items.*.id_unidad' => ['required', 'integer', 'exists:units,id_unidad'],
            'items.*.cantidad_por_unidad' => ['required', 'integer', 'min:1'],
            'items.*.id_unidad_contenido' => ['required', 'integer', 'exists:units,id_unidad'],
        ], [
            'id_proveedor.required' => 'Debes seleccionar un proveedor activo.',
            'items.required' => 'Debes agregar al menos un producto a la compra.',
            'items.*.precio_compra.gt' => 'Debes escribir el precio de compra de cada producto.',
            'items.*.id_unidad.required' => 'Debes seleccionar en qué unidad compraste cada producto.',
            'items.*.id_unidad_contenido.required' => 'Debes seleccionar en qué unidad se mide el contenido.',
        ]);

        $items = array_map(fn (array $item): array => [
            'id_producto' => (int) $item['id_producto'],
            'cantidad' => (int) $item['cantidad'],
            'precio_compra' => (float) $item['precio_compra'],
            'id_unidad' => (int) $item['id_unidad'],
            'cantidad_por_unidad' => (int) $item['cantidad_por_unidad'],
            'id_unidad_contenido' => (int) $item['id_unidad_contenido'],
        ], $datos['items']);

        $resultado = Compra::registrar((int) $this->usuario($request)->id_usuario, (int) $datos['id_proveedor'], $items);

        return $this->resultado($resultado, 'La compra se registró y el inventario fue actualizado.', 201);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->resultado(Compra::eliminar($id), 'La compra fue eliminada y el inventario fue actualizado.');
    }
}
