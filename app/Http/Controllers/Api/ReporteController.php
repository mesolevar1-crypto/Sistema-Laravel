<?php

namespace App\Http\Controllers\Api;

use App\Models\Reporte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reportes. Resumen, compras e inventario: solo Administrador.
 * Ventas: el Administrador puede filtrar por vendedor; el Vendedor
 * solo ve las suyas (el id_usuario nunca se toma del request).
 */
class ReporteController extends ApiController
{
    public function resumen(): JsonResponse
    {
        return $this->ok([
            'ventas_hoy' => $this->tiparFila(Reporte::ventasHoy(), ['cantidad'], ['valor']),
            'ventas_mes' => $this->tiparFila(Reporte::ventasMes(), ['cantidad'], ['valor']),
            'compras_mes' => $this->tiparFila(Reporte::comprasMes(), ['cantidad'], ['valor']),
            'ganancias_mes' => $this->tiparFila(Reporte::gananciasMes(), [], ['valor']),
            'stock_bajo' => Reporte::contarStockBajo(),
            'agotados' => Reporte::contarAgotados(),
        ]);
    }

    public function ventas(Request $request): JsonResponse
    {
        [$desde, $hasta, $agrupacion] = $this->rango($request);

        $idUsuario = $this->esAdministrador($request)
            ? (int) $request->input('id_usuario', 0)
            : (int) $this->usuario($request)->id_usuario;

        $ventas = $this->tipar(Reporte::reporteVentas($desde, $hasta, $idUsuario), ['id_venta'], ['total', 'ganancia']);
        $periodos = $this->tipar(
            Reporte::gananciasPorPeriodo($desde, $hasta, $agrupacion, $idUsuario),
            ['cantidad'],
            ['total_vendido', 'ganancia']
        );

        $totalVendido = array_sum(array_column($ventas, 'total'));
        $totalGanancia = array_sum(array_column($ventas, 'ganancia'));

        return $this->ok([
            'filtros' => ['desde' => $desde, 'hasta' => $hasta, 'agrupacion' => $agrupacion, 'id_usuario' => $idUsuario],
            'totales' => [
                'registros' => count($ventas),
                'vendido' => round($totalVendido, 2),
                'ganancia' => round($totalGanancia, 2),
                'margen' => $totalVendido > 0 ? round(($totalGanancia / $totalVendido) * 100, 1) : 0,
            ],
            'periodos' => $periodos,
            'ventas' => $ventas,
            'usuarios' => $this->esAdministrador($request) ? $this->tipar(Reporte::listaUsuarios(), ['id_usuario']) : [],
        ]);
    }

    public function compras(Request $request): JsonResponse
    {
        [$desde, $hasta] = $this->rango($request);
        $idProveedor = (int) $request->input('id_proveedor', 0);

        $compras = $this->tipar(Reporte::reporteCompras($desde, $hasta, $idProveedor), ['id_compra'], ['total']);
        $totalComprado = array_sum(array_column($compras, 'total'));

        return $this->ok([
            'filtros' => ['desde' => $desde, 'hasta' => $hasta, 'id_proveedor' => $idProveedor],
            'totales' => [
                'registros' => count($compras),
                'comprado' => round($totalComprado, 2),
                'promedio' => count($compras) > 0 ? round($totalComprado / count($compras), 2) : 0,
                'proveedores' => count(array_unique(array_filter(array_column($compras, 'proveedor')))),
            ],
            'compras' => $compras,
            'proveedores' => $this->tipar(Reporte::listaProveedores(), ['id_proveedor']),
        ]);
    }

    public function inventario(Request $request): JsonResponse
    {
        $inventario = $this->tipar(
            Reporte::reporteInventario(
                trim((string) $request->input('buscar', '')),
                (int) $request->input('id_categoria', 0),
                trim((string) $request->input('estado', ''))
            ),
            ['id_producto', 'stock_actual', 'stock_minimo']
        );

        return $this->ok([
            'totales' => [
                'productos' => count($inventario),
                'unidades' => array_sum(array_column($inventario, 'stock_actual')),
                'bajo' => count(array_filter($inventario, fn (array $f): bool => $f['stock_actual'] > 0 && $f['stock_actual'] <= $f['stock_minimo'])),
                'agotados' => count(array_filter($inventario, fn (array $f): bool => $f['stock_actual'] === 0)),
            ],
            'inventario' => $inventario,
            'categorias' => $this->tipar(Reporte::listaCategorias(), ['id_categoria']),
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function rango(Request $request): array
    {
        $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'agrupacion' => ['nullable', 'in:dia,semana,mes'],
        ]);

        $desde = (string) $request->input('desde', now()->startOfMonth()->toDateString());
        $hasta = (string) $request->input('hasta', now()->toDateString());

        if ($desde > $hasta) {
            $desde = $hasta;
        }

        return [$desde, $hasta, (string) $request->input('agrupacion', 'dia')];
    }
}
