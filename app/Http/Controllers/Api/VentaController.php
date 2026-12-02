<?php

namespace App\Http\Controllers\Api;

use App\Models\Venta;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ventas. Administrador: todas. Vendedor: solo las suyas.
 *
 * Igual que en la web, el servidor recalcula precios, descuentos y
 * stock con el modelo Venta; nunca confía en totales del cliente.
 */
class VentaController extends ApiController
{
    private const ENTEROS_VENTA = ['id_venta', 'id_usuario', 'estado'];

    private const DECIMALES_VENTA = ['total', 'ganancia', 'factura_subtotal', 'factura_descuento'];

    public function index(Request $request): JsonResponse
    {
        $idUsuario = $this->filtroUsuario($request);
        $ventas = $this->tipar(Venta::obtenerTodas($idUsuario), self::ENTEROS_VENTA, self::DECIMALES_VENTA);

        if (! $this->esAdministrador($request)) {
            $ventas = array_map(function (array $venta): array {
                unset($venta['ganancia']);

                return $venta;
            }, $ventas);
        }

        $resumen = $this->tiparFila(
            Venta::obtenerResumen($idUsuario),
            ['total_ventas', 'ventas_hoy'],
            ['ingresos_total', 'ingresos_hoy']
        );

        return $this->ok([
            'resumen' => $resumen,
            'ventas' => $ventas,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $venta = Venta::obtenerVentaCompleta($id);

        if (! $venta) {
            return $this->noEncontrado('Venta no encontrada.');
        }

        if (! $this->puedeOperar($request, $venta['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No tienes permiso para ver esta venta.');
        }

        $detalle = $this->tipar(
            Venta::obtenerDetalle($id),
            ['id_detalle', 'id_producto', 'cantidad', 'cantidad_por_unidad'],
            ['precio_venta', 'descuento_porcentaje', 'descuento_valor', 'subtotal', 'costo_unitario', 'ganancia_linea']
        );

        if (! $this->esAdministrador($request)) {
            $detalle = array_map(function (array $linea): array {
                unset($linea['costo_unitario'], $linea['ganancia_linea']);

                return $linea;
            }, $detalle);
        }

        return $this->ok([
            'venta' => $this->tiparFila($venta, self::ENTEROS_VENTA, self::DECIMALES_VENTA),
            'detalle' => $detalle,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'id_cliente' => ['required', 'integer', 'min:1'],
            'metodo_pago' => ['required', 'string', 'in:efectivo,tarjeta,transferencia'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_producto' => ['required', 'integer', 'min:1'],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio_venta' => ['required', 'numeric', 'gt:0'],
            'items.*.descuento_porcentaje' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.id_unidad' => ['required', 'integer', 'exists:units,id_unidad'],
            'items.*.cantidad_por_unidad' => ['nullable', 'integer', 'min:1'],
            'items.*.id_unidad_contenido' => ['nullable', 'integer', 'exists:units,id_unidad'],
        ], [
            'id_cliente.required' => 'Debes seleccionar un cliente.',
            'items.required' => 'Debes agregar al menos un producto.',
            'items.min' => 'Debes agregar al menos un producto.',
            'items.*.id_unidad.required' => 'Debes seleccionar la unidad de venta de cada producto.',
        ]);

        $items = array_map(fn (array $item): array => [
            'id_producto' => (int) $item['id_producto'],
            'cantidad' => (int) $item['cantidad'],
            'precio_venta' => (float) $item['precio_venta'],
            'descuento_porcentaje' => (float) ($item['descuento_porcentaje'] ?? 0),
            'id_unidad' => (int) $item['id_unidad'],
            'cantidad_por_unidad' => isset($item['cantidad_por_unidad']) ? (int) $item['cantidad_por_unidad'] : 1,
            'id_unidad_contenido' => isset($item['id_unidad_contenido']) ? (int) $item['id_unidad_contenido'] : null,
        ], $datos['items']);

        $bloqueados = $this->productosBloqueadosPorStock($items);

        if ($bloqueados !== []) {
            return $this->error('No se pueden vender: '.implode(', ', $bloqueados).'. Debes comprar stock primero.');
        }

        $resultado = Venta::registrar(
            (int) $this->usuario($request)->id_usuario,
            (int) $datos['id_cliente'],
            $datos['metodo_pago'],
            $items
        );

        if (is_array($resultado)) {
            return $this->ok(
                ['id_venta' => (int) $resultado['id_venta'], 'numero_factura' => $resultado['numero_factura']],
                'Venta registrada. Factura: '.$resultado['numero_factura'],
                201
            );
        }

        return $this->error(is_string($resultado) ? $resultado : 'No fue posible registrar la venta.');
    }

    public function anular(Request $request, int $id): JsonResponse
    {
        $respuesta = $this->validarAcceso($request, $id, 'No puedes anular una venta que no es tuya.');

        return $respuesta ?? $this->resultado(Venta::eliminar($id), 'La venta fue anulada y el inventario fue restaurado.');
    }

    public function reactivar(Request $request, int $id): JsonResponse
    {
        $respuesta = $this->validarAcceso($request, $id, 'No puedes reactivar una venta que no es tuya.');

        return $respuesta ?? $this->resultado(Venta::reactivar($id), 'La venta fue reactivada y el inventario fue descontado nuevamente.');
    }

    /**
     * Comprobante en PDF (mismo diseño que la descarga de la web).
     */
    public function pdf(Request $request, int $id): Response
    {
        $venta = Venta::obtenerVentaCompleta($id);

        if (! $venta) {
            return $this->noEncontrado('Venta no encontrada.');
        }

        if (! $this->puedeOperar($request, $venta['id_usuario'] ?? 0)) {
            return $this->sinPermiso('No tienes permiso para ver esta factura.');
        }

        $detalle = Venta::obtenerDetalle($id);

        $altoPagina = 660 + (count($detalle) * 36) + ($venta['estado'] ? 0 : 40) + 60;

        $numero = $venta['numero_factura'] ?? ('VENTA-'.$venta['id_venta']);

        return Pdf::loadView('vista_admin.comprobante_pdf', compact('venta', 'detalle'))
            ->setPaper([0, 0, 420, $altoPagina], 'portrait')
            ->download("Comprobante_{$numero}.pdf");
    }

    /**
     * Productos agotados o con stock en el mínimo (alerta global).
     */
    public function alertasStock(): JsonResponse
    {
        $criticos = [];

        foreach (Venta::obtenerProductosDisponibles() as $producto) {
            $stock = (int) ($producto['stock'] ?? 0);
            $minimo = (int) ($producto['stock_minimo'] ?? 0);

            if ($stock > $minimo) {
                continue;
            }

            $criticos[] = [
                'id_producto' => (int) $producto['id_producto'],
                'nombre' => (string) $producto['nombre'],
                'stock' => $stock,
                'stock_minimo' => $minimo,
                'estado' => $stock <= 0 ? 'agotado' : 'bajo',
            ];
        }

        return $this->ok($criticos);
    }

    private function validarAcceso(Request $request, int $id, string $mensajeSinPermiso): ?JsonResponse
    {
        $venta = Venta::obtenerVentaCompleta($id);

        if (! $venta) {
            return $this->noEncontrado('Venta no encontrada.');
        }

        if (! $this->puedeOperar($request, $venta['id_usuario'] ?? 0)) {
            return $this->sinPermiso($mensajeSinPermiso);
        }

        return null;
    }

    /**
     * Nombres de los productos agotados o con stock <= mínimo (misma regla que la web).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, string>
     */
    private function productosBloqueadosPorStock(array $items): array
    {
        $catalogo = [];

        foreach (Venta::obtenerProductosDisponibles() as $producto) {
            $catalogo[(int) $producto['id_producto']] = $producto;
        }

        $bloqueados = [];

        foreach ($items as $item) {
            $producto = $catalogo[$item['id_producto']] ?? null;

            if ($producto === null) {
                continue;
            }

            if ((int) $producto['stock'] <= 0 || (int) $producto['stock'] <= (int) $producto['stock_minimo']) {
                $bloqueados[] = (string) $producto['nombre'];
            }
        }

        return array_values(array_unique($bloqueados));
    }
}
