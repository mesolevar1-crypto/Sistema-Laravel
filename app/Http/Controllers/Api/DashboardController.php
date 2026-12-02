<?php

namespace App\Http\Controllers\Api;

use App\Models\Inicio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Panel de inicio (KPIs). El Vendedor ve solo sus cifras y nunca
 * las ganancias ni el total de usuarios (exponen costos del negocio).
 */
class DashboardController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        $idUsuario = $this->filtroUsuario($request);

        $ultimos7Dias = [];

        foreach ((array) Inicio::ventasUltimos7Dias($idUsuario) as $dia => $total) {
            $ultimos7Dias[] = ['dia' => (string) $dia, 'total' => (float) $total];
        }

        $masVendidos = array_map(fn (array $fila): array => [
            'nombre' => (string) $fila['nombre'],
            'cantidad_vendida' => (int) $fila['cantidad_vendida'],
        ], (array) Inicio::productosMasVendidos(5, $idUsuario));

        $datos = [
            'rol' => $this->esAdministrador($request) ? 'Administrador' : 'Vendedor',
            'ventas_dia' => (float) Inicio::ventasDia($idUsuario),
            'ventas_mes' => (float) Inicio::ventasMes($idUsuario),
            'total_ingresos' => (float) Inicio::totalIngresos($idUsuario),
            'ticket_promedio' => round((float) Inicio::ticketPromedio($idUsuario), 2),
            'cantidad_ventas_hoy' => (int) Inicio::contarVentasHoy($idUsuario),
            'cantidad_ventas_mes' => (int) Inicio::contarVentasMes($idUsuario),
            'stock_bajo' => (int) Inicio::stockBajo(),
            'total_clientes' => (int) Inicio::totalClientes(),
            'total_productos' => (int) Inicio::totalProductos(),
            'ventas_ultimos_7_dias' => $ultimos7Dias,
            'productos_mas_vendidos' => $masVendidos,
        ];

        if ($idUsuario === null) {
            $datos['ganancias_semana'] = (float) Inicio::gananciasSemana();
            $datos['total_usuarios'] = (int) Inicio::totalUsuarios();
        }

        return $this->ok($datos);
    }
}
