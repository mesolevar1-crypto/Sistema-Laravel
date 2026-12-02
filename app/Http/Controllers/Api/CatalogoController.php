<?php

namespace App\Http\Controllers\Api;

use App\Models\Compra;
use App\Models\Producto;
use App\Models\Venta;
use App\Support\ImagenProducto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Listas para llenar los formularios de la app en una sola llamada:
 * categorías, unidades, clientes activos y productos vendibles.
 * El Administrador recibe además proveedores y productos de compra.
 */
class CatalogoController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        $productos = array_map(function (array $producto): array {
            $producto = $this->tiparFila($producto, ['id_producto', 'stock', 'stock_minimo']);
            $producto['imagen_url'] = ImagenProducto::url($producto['imagen'] ?? null);
            $producto['vendible'] = $producto['stock'] > 0 && $producto['stock'] > $producto['stock_minimo'];

            return $producto;
        }, Venta::obtenerProductosDisponibles());

        $datos = [
            'categorias' => $this->tipar(Producto::obtenerCategorias(), ['id_categoria']),
            'unidades' => $this->tipar(Venta::obtenerUnidades(), ['id_unidad']),
            'clientes' => $this->tipar(Venta::obtenerClientes(), ['id_cliente']),
            'productos_venta' => array_values($productos),
            'metodos_pago' => ['efectivo', 'tarjeta', 'transferencia'],
        ];

        if ($this->esAdministrador($request)) {
            $datos['proveedores'] = $this->tipar(Compra::obtenerProveedores(), ['id_proveedor']);
            $datos['productos_compra'] = $this->tipar(Compra::obtenerProductos(), ['id_producto']);
        }

        return $this->ok($datos);
    }
}
