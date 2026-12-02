<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PDO;
use Tests\TestCase;

class ApiModulosTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $administrador;

    private Usuario $vendedor;

    private Usuario $otroVendedor;

    private int $idCategoria;

    private int $idUnidad;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrarFuncionesMysqlEnSqlite();

        $rolAdmin = Rol::create(['nombre' => 'Administrador']);
        $rolVendedor = Rol::create(['nombre' => 'Vendedor']);

        $this->administrador = $this->crearUsuario('admin@example.com', $rolAdmin);
        $this->vendedor = $this->crearUsuario('vendedor@example.com', $rolVendedor);
        $this->otroVendedor = $this->crearUsuario('otro@example.com', $rolVendedor);

        $this->idCategoria = DB::table('categories')->insertGetId(['tipo' => 'Fruta'], 'id_categoria');
        $this->idUnidad = DB::table('units')->insertGetId(['nombre' => 'Kilogramo'], 'id_unidad');
    }

    public function test_las_rutas_protegidas_exigen_token(): void
    {
        $this->getJson('/api/clientes')->assertUnauthorized();
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_el_vendedor_no_puede_usar_rutas_de_administrador(): void
    {
        Sanctum::actingAs($this->vendedor);

        $this->getJson('/api/proveedores')->assertForbidden();
        $this->getJson('/api/compras')->assertForbidden();
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/reportes/resumen')->assertForbidden();
    }

    public function test_una_cuenta_desactivada_no_puede_usar_su_token(): void
    {
        $this->vendedor->update(['estado' => 0]);
        Sanctum::actingAs($this->vendedor);

        $this->getJson('/api/clientes')
            ->assertForbidden()
            ->assertJsonPath('message', 'La cuenta está inactiva.');
    }

    public function test_crud_de_clientes_respeta_al_dueno(): void
    {
        Sanctum::actingAs($this->vendedor);

        $this->postJson('/api/clientes', [
            'nombre' => 'Cliente Uno',
            'telefono' => '3001112233',
            'correo' => 'cliente1@example.com',
        ])->assertCreated();

        $idCliente = (int) DB::table('customers')->value('id_cliente');

        $this->getJson('/api/clientes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Cliente Uno')
            ->assertJsonPath('data.0.id_usuario', $this->vendedor->id_usuario);

        $this->putJson("/api/clientes/{$idCliente}", [
            'nombre' => 'Cliente Editado',
            'telefono' => '3001112233',
            'correo' => 'cliente1@example.com',
        ])->assertOk();

        $this->patchJson("/api/clientes/{$idCliente}/estado")
            ->assertOk()
            ->assertJsonPath('data.estado', 'inactivo');

        Sanctum::actingAs($this->otroVendedor);

        $this->getJson('/api/clientes')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/clientes/{$idCliente}", [
            'nombre' => 'Robo',
            'correo' => 'robo@example.com',
        ])->assertForbidden();
        $this->deleteJson("/api/clientes/{$idCliente}")->assertForbidden();

        Sanctum::actingAs($this->administrador);

        $this->getJson('/api/clientes')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/clientes/{$idCliente}")->assertOk();
        $this->assertDatabaseMissing('customers', ['id_cliente' => $idCliente]);
    }

    public function test_el_cliente_exige_correo_valido_y_unico(): void
    {
        Sanctum::actingAs($this->vendedor);

        $this->postJson('/api/clientes', ['nombre' => '', 'correo' => 'no-es-correo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'correo']);

        $this->postJson('/api/clientes', ['nombre' => 'Duplicado', 'correo' => 'vendedor@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['correo']);
    }

    public function test_productos_y_categorias(): void
    {
        Sanctum::actingAs($this->vendedor);

        $this->postJson('/api/categorias', ['tipo' => 'Verdura'])->assertCreated();
        $this->postJson('/api/categorias', ['tipo' => 'Verdura'])->assertUnprocessable();

        $this->postJson('/api/productos', [
            'nombre' => 'Mango',
            'id_categoria' => $this->idCategoria,
        ])->assertCreated()
            ->assertJsonPath('data.nombre', 'Mango')
            ->assertJsonPath('data.estado', true)
            ->assertJsonPath('data.id_usuario', $this->vendedor->id_usuario);

        $idProducto = (int) DB::table('products')->value('id_producto');

        $this->postJson('/api/productos', ['nombre' => 'Mango', 'id_categoria' => $this->idCategoria])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ya existe un producto registrado con ese nombre.');

        $this->postJson("/api/productos/{$idProducto}", [
            'nombre' => 'Mango Tommy',
            'descripcion' => 'Maduro',
            'id_categoria' => $this->idCategoria,
        ])->assertOk()->assertJsonPath('data.nombre', 'Mango Tommy');

        $this->patchJson("/api/productos/{$idProducto}/estado")->assertOk()->assertJsonPath('data.estado', false);

        $this->deleteJson("/api/categorias/{$this->idCategoria}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'No se puede eliminar la categoría porque tiene productos asociados.');

        Sanctum::actingAs($this->otroVendedor);

        $this->getJson('/api/productos')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/productos/{$idProducto}")->assertForbidden();
    }

    public function test_inventario_solo_muestra_y_edita_productos_propios(): void
    {
        $propio = $this->crearProducto('Banano', $this->vendedor, 10, 2);
        $ajeno = $this->crearProducto('Pera', $this->otroVendedor, 0, 2);

        Sanctum::actingAs($this->vendedor);

        $this->getJson('/api/inventario')
            ->assertOk()
            ->assertJsonCount(1, 'data.inventario')
            ->assertJsonPath('data.inventario.0.producto', 'Banano')
            ->assertJsonPath('data.inventario.0.estado_stock', 'disponible');

        $this->putJson("/api/inventario/{$propio}", ['stock_actual' => 5, 'stock_minimo' => 1])->assertOk();
        $this->assertDatabaseHas('inventories', ['id_producto' => $propio, 'stock_actual' => 5, 'stock_minimo' => 1]);

        $this->putJson("/api/inventario/{$ajeno}", ['stock_actual' => 5, 'stock_minimo' => 1])->assertForbidden();
        $this->putJson("/api/inventario/{$propio}", ['stock_actual' => -1, 'stock_minimo' => 0])->assertUnprocessable();

        Sanctum::actingAs($this->administrador);

        $this->getJson('/api/inventario?estado=agotado')
            ->assertOk()
            ->assertJsonPath('data.inventario.0.producto', 'Pera')
            ->assertJsonPath('data.resumen.agotados', 1);
    }

    public function test_compra_venta_anulacion_y_reactivacion_mueven_el_stock(): void
    {
        $idProducto = $this->crearProducto('Fresa', $this->administrador, 0, 2);
        $idProveedor = $this->crearProveedor();

        Sanctum::actingAs($this->administrador);

        $this->postJson('/api/compras', [
            'id_proveedor' => $idProveedor,
            'items' => [[
                'id_producto' => $idProducto,
                'cantidad' => 2,
                'precio_compra' => 10000,
                'id_unidad' => $this->idUnidad,
                'cantidad_por_unidad' => 10,
                'id_unidad_contenido' => $this->idUnidad,
            ]],
        ])->assertCreated();

        $this->assertSame(20, $this->stock($idProducto));

        $this->getJson('/api/compras')
            ->assertOk()
            ->assertJsonPath('data.compras.0.total', 20000)
            ->assertJsonPath('data.resumen.total_compras', 1);

        Sanctum::actingAs($this->vendedor);

        $idCliente = $this->crearCliente($this->vendedor);

        $venta = $this->postJson('/api/ventas', [
            'id_cliente' => $idCliente,
            'metodo_pago' => 'efectivo',
            'items' => [[
                'id_producto' => $idProducto,
                'cantidad' => 3,
                'precio_venta' => 2000,
                'descuento_porcentaje' => 10,
                'id_unidad' => $this->idUnidad,
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.numero_factura', 'FAC-000001');

        $idVenta = (int) $venta->json('data.id_venta');

        $this->assertSame(17, $this->stock($idProducto));

        $this->getJson("/api/ventas/{$idVenta}")
            ->assertOk()
            ->assertJsonPath('data.venta.total', 5400)
            ->assertJsonPath('data.detalle.0.cantidad', 3)
            ->assertJsonMissingPath('data.detalle.0.costo_unitario');

        $this->getJson('/api/ventas')
            ->assertOk()
            ->assertJsonCount(1, 'data.ventas')
            ->assertJsonMissingPath('data.ventas.0.ganancia');

        $this->postJson("/api/ventas/{$idVenta}/anular")->assertOk();
        $this->assertSame(20, $this->stock($idProducto));

        $this->postJson("/api/ventas/{$idVenta}/anular")->assertUnprocessable();

        $this->postJson("/api/ventas/{$idVenta}/reactivar")->assertOk();
        $this->assertSame(17, $this->stock($idProducto));

        Sanctum::actingAs($this->otroVendedor);

        $this->getJson("/api/ventas/{$idVenta}")->assertForbidden();
        $this->postJson("/api/ventas/{$idVenta}/anular")->assertForbidden();
        $this->getJson('/api/ventas')->assertOk()->assertJsonCount(0, 'data.ventas');

        Sanctum::actingAs($this->administrador);

        $this->getJson("/api/ventas/{$idVenta}")
            ->assertOk()
            ->assertJsonPath('data.detalle.0.costo_unitario', 1000);
    }

    public function test_no_se_vende_un_producto_en_el_stock_minimo(): void
    {
        $idProducto = $this->crearProducto('Uva', $this->vendedor, 2, 2);

        Sanctum::actingAs($this->vendedor);

        $this->postJson('/api/ventas', [
            'id_cliente' => $this->crearCliente($this->vendedor),
            'metodo_pago' => 'efectivo',
            'items' => [['id_producto' => $idProducto, 'cantidad' => 1, 'precio_venta' => 1000, 'id_unidad' => $this->idUnidad]],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'No se pueden vender: Uva. Debes comprar stock primero.');

        $this->getJson('/api/stock-alertas')
            ->assertOk()
            ->assertJsonPath('data.0.nombre', 'Uva')
            ->assertJsonPath('data.0.estado', 'bajo');
    }

    public function test_la_venta_valida_metodo_de_pago_e_items(): void
    {
        Sanctum::actingAs($this->vendedor);

        $this->postJson('/api/ventas', ['id_cliente' => 1, 'metodo_pago' => 'bitcoin', 'items' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['metodo_pago', 'items']);
    }

    public function test_proveedores_crud_para_administrador(): void
    {
        Sanctum::actingAs($this->administrador);

        $this->postJson('/api/proveedores', [
            'nombre' => 'Finca La Esperanza',
            'telefono' => '3100000000',
            'correo' => 'finca@example.com',
            'frecuencia_entrega' => 'Semanal',
        ])->assertCreated();

        $idProveedor = (int) DB::table('suppliers')->value('id_proveedor');

        $this->getJson('/api/proveedores')
            ->assertOk()
            ->assertJsonPath('data.0.nombre', 'Finca La Esperanza')
            ->assertJsonPath('data.0.estado', 'activo');

        $this->putJson("/api/proveedores/{$idProveedor}", [
            'nombre' => 'Finca Nueva',
            'correo' => 'finca@example.com',
            'frecuencia_entrega' => 'Diaria',
        ])->assertOk();

        $this->patchJson("/api/proveedores/{$idProveedor}/estado")->assertOk()->assertJsonPath('data.estado', 'inactivo');
        $this->deleteJson("/api/proveedores/{$idProveedor}")->assertOk();
    }

    public function test_gestion_de_usuarios_por_el_administrador(): void
    {
        Sanctum::actingAs($this->administrador);

        $idRolVendedor = (int) Rol::where('nombre', 'Vendedor')->value('id_rol');

        $this->getJson('/api/roles')->assertOk()->assertJsonCount(2, 'data');

        $creado = $this->postJson('/api/usuarios', [
            'nombre' => 'Nuevo Vendedor',
            'telefono' => '3000000000',
            'correo' => 'nuevo@example.com',
            'password' => 'secret123',
            'id_rol' => $idRolVendedor,
        ])->assertCreated()
            ->assertJsonPath('data.rol', 'Vendedor')
            ->assertJsonPath('data.estado', true);

        $idUsuario = (int) $creado->json('data.id_usuario');

        $this->putJson("/api/usuarios/{$idUsuario}", [
            'nombre' => 'Vendedor Editado',
            'id_rol' => $idRolVendedor,
            'password' => 'otraclave1',
        ])->assertOk()->assertJsonPath('data.nombre', 'Vendedor Editado');

        $this->assertTrue(Hash::check('otraclave1', Usuario::find($idUsuario)->contraseña));

        $this->patchJson("/api/usuarios/{$idUsuario}/estado")->assertOk()->assertJsonPath('data.estado', false);
        $this->patchJson("/api/usuarios/{$this->administrador->id_usuario}/estado")->assertUnprocessable();
        $this->deleteJson("/api/usuarios/{$this->administrador->id_usuario}")->assertUnprocessable();
        $this->deleteJson("/api/usuarios/{$idUsuario}")->assertOk();
    }

    public function test_dashboard_catalogos_y_reportes(): void
    {
        $idProducto = $this->crearProducto('Kiwi', $this->vendedor, 50, 5);
        $this->crearCliente($this->vendedor);
        $this->crearProveedor();

        Sanctum::actingAs($this->vendedor);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.rol', 'Vendedor')
            ->assertJsonMissingPath('data.ganancias_semana');

        $this->getJson('/api/catalogos')
            ->assertOk()
            ->assertJsonPath('data.productos_venta.0.id_producto', $idProducto)
            ->assertJsonPath('data.productos_venta.0.vendible', true)
            ->assertJsonCount(1, 'data.clientes')
            ->assertJsonMissingPath('data.proveedores');

        $this->getJson('/api/reportes/ventas?id_usuario='.$this->otroVendedor->id_usuario)
            ->assertOk()
            ->assertJsonPath('data.filtros.id_usuario', $this->vendedor->id_usuario);

        Sanctum::actingAs($this->administrador);

        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.rol', 'Administrador');
        $this->getJson('/api/catalogos')->assertOk()->assertJsonCount(1, 'data.proveedores');
        $this->getJson('/api/reportes/resumen')->assertOk()->assertJsonPath('data.stock_bajo', 0);
        $this->getJson('/api/reportes/compras')->assertOk()->assertJsonPath('data.totales.registros', 0);
        $this->getJson('/api/reportes/inventario')->assertOk()->assertJsonPath('data.totales.unidades', 50);
        $this->getJson('/api/reportes/ventas?desde=2026-13-01')->assertUnprocessable();
    }

    private function crearUsuario(string $correo, Rol $rol): Usuario
    {
        $persona = Persona::create([
            'nombre' => 'Usuario '.$correo,
            'telefono' => '3001234567',
            'correo' => $correo,
            'estado' => 1,
        ]);

        return Usuario::create([
            'id_persona' => $persona->id_persona,
            'id_rol' => $rol->id_rol,
            'contraseña' => Hash::make('secret123'),
            'estado' => 1,
        ]);
    }

    private function crearProducto(string $nombre, Usuario $dueno, int $stock, int $minimo): int
    {
        $idProducto = DB::table('products')->insertGetId([
            'nombre' => $nombre,
            'id_categoria' => $this->idCategoria,
            'id_usuario' => $dueno->id_usuario,
            'estado' => 1,
        ], 'id_producto');

        DB::table('inventories')->insert([
            'id_producto' => $idProducto,
            'stock_actual' => $stock,
            'stock_minimo' => $minimo,
            'fecha_actualizacion' => now(),
        ]);

        return $idProducto;
    }

    private function crearCliente(Usuario $dueno): int
    {
        $persona = Persona::create([
            'nombre' => 'Cliente de '.$dueno->id_usuario,
            'telefono' => '3009998877',
            'correo' => 'cliente'.$dueno->id_usuario.'@example.com',
            'estado' => 1,
        ]);

        return DB::table('customers')->insertGetId([
            'id_persona' => $persona->id_persona,
            'id_usuario' => $dueno->id_usuario,
            'fecha_registro' => now()->toDateString(),
            'estado' => 1,
        ], 'id_cliente');
    }

    private function crearProveedor(): int
    {
        $persona = Persona::create([
            'nombre' => 'Proveedor Central',
            'telefono' => '3200000000',
            'correo' => 'proveedor@example.com',
            'estado' => 1,
        ]);

        return DB::table('suppliers')->insertGetId([
            'id_persona' => $persona->id_persona,
            'frecuencia_entrega' => 'Semanal',
        ], 'id_proveedor');
    }

    private function stock(int $idProducto): int
    {
        return (int) DB::table('inventories')->where('id_producto', $idProducto)->value('stock_actual');
    }

    /**
     * Los modelos usan funciones de MySQL (CURDATE, YEAR, MONTH, DATE_FORMAT);
     * se emulan en la base SQLite en memoria de los tests.
     */
    private function registrarFuncionesMysqlEnSqlite(): void
    {
        $pdo = DB::connection()->getPdo();

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            return;
        }

        $funciones = [
            'CURDATE' => [fn (): string => now()->toDateString(), 0],
            'YEAR' => [fn (?string $fecha): ?int => $fecha ? (int) substr($fecha, 0, 4) : null, 1],
            'MONTH' => [fn (?string $fecha): ?int => $fecha ? (int) substr($fecha, 5, 2) : null, 1],
            'DATE_FORMAT' => [fn (?string $fecha, string $formato): ?string => $fecha
                ? date(strtr($formato, ['%Y' => 'Y', '%m' => 'm', '%d' => 'd', '%M' => 'F']), strtotime($fecha))
                : null, 2],
        ];

        foreach ($funciones as $nombre => [$callback, $argumentos]) {
            if (method_exists($pdo, 'createFunction')) {
                $pdo->createFunction($nombre, $callback, $argumentos);
            } else {
                $pdo->sqliteCreateFunction($nombre, $callback, $argumentos);
            }
        }
    }
}
