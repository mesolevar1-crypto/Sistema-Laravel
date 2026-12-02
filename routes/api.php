<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\CompraController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AUTENTICACIÓN (pública, con límite de intentos)
|--------------------------------------------------------------------------
*/

Route::middleware('throttle:10,1')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->name('api.login');
    Route::post('/register', [AuthController::class, 'register'])->name('api.register');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
});

/*
|--------------------------------------------------------------------------
| ADMINISTRADOR Y VENDEDOR
| El Vendedor solo ve y opera sobre sus propios clientes, productos,
| inventario y ventas (lo valida cada controlador según el rol).
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'activo'])->name('api.')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/catalogos', CatalogoController::class)->name('catalogos');
    Route::get('/stock-alertas', [VentaController::class, 'alertasStock'])->name('stock.alertas');

    Route::get('/clientes', [ClienteController::class, 'index'])->name('clientes.index');
    Route::post('/clientes', [ClienteController::class, 'store'])->name('clientes.store');
    Route::get('/clientes/{id}', [ClienteController::class, 'show'])->whereNumber('id')->name('clientes.show');
    Route::put('/clientes/{id}', [ClienteController::class, 'update'])->whereNumber('id')->name('clientes.update');
    Route::patch('/clientes/{id}/estado', [ClienteController::class, 'toggleEstado'])->whereNumber('id')->name('clientes.estado');
    Route::delete('/clientes/{id}', [ClienteController::class, 'destroy'])->whereNumber('id')->name('clientes.destroy');

    Route::get('/productos', [ProductoController::class, 'index'])->name('productos.index');
    Route::post('/productos', [ProductoController::class, 'store'])->name('productos.store');
    Route::get('/productos/{id}', [ProductoController::class, 'show'])->whereNumber('id')->name('productos.show');
    Route::post('/productos/{id}', [ProductoController::class, 'update'])->whereNumber('id')->name('productos.update');
    Route::patch('/productos/{id}/estado', [ProductoController::class, 'toggleEstado'])->whereNumber('id')->name('productos.estado');
    Route::delete('/productos/{id}', [ProductoController::class, 'destroy'])->whereNumber('id')->name('productos.destroy');

    Route::get('/categorias', [CategoriaController::class, 'index'])->name('categorias.index');
    Route::post('/categorias', [CategoriaController::class, 'store'])->name('categorias.store');
    Route::put('/categorias/{id}', [CategoriaController::class, 'update'])->whereNumber('id')->name('categorias.update');
    Route::delete('/categorias/{id}', [CategoriaController::class, 'destroy'])->whereNumber('id')->name('categorias.destroy');

    Route::get('/inventario', [InventarioController::class, 'index'])->name('inventario.index');
    Route::put('/inventario/{idProducto}', [InventarioController::class, 'update'])->whereNumber('idProducto')->name('inventario.update');

    Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
    Route::get('/ventas/{id}', [VentaController::class, 'show'])->whereNumber('id')->name('ventas.show');
    Route::post('/ventas/{id}/anular', [VentaController::class, 'anular'])->whereNumber('id')->name('ventas.anular');
    Route::post('/ventas/{id}/reactivar', [VentaController::class, 'reactivar'])->whereNumber('id')->name('ventas.reactivar');
    Route::get('/ventas/{id}/pdf', [VentaController::class, 'pdf'])->whereNumber('id')->name('ventas.pdf');

    Route::get('/reportes/ventas', [ReporteController::class, 'ventas'])->name('reportes.ventas');
});

/*
|--------------------------------------------------------------------------
| SOLO ADMINISTRADOR
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'activo', 'role:Administrador'])->name('api.')->group(function () {
    Route::get('/proveedores', [ProveedorController::class, 'index'])->name('proveedores.index');
    Route::post('/proveedores', [ProveedorController::class, 'store'])->name('proveedores.store');
    Route::get('/proveedores/{id}', [ProveedorController::class, 'show'])->whereNumber('id')->name('proveedores.show');
    Route::put('/proveedores/{id}', [ProveedorController::class, 'update'])->whereNumber('id')->name('proveedores.update');
    Route::patch('/proveedores/{id}/estado', [ProveedorController::class, 'toggleEstado'])->whereNumber('id')->name('proveedores.estado');
    Route::delete('/proveedores/{id}', [ProveedorController::class, 'destroy'])->whereNumber('id')->name('proveedores.destroy');

    Route::get('/compras', [CompraController::class, 'index'])->name('compras.index');
    Route::post('/compras', [CompraController::class, 'store'])->name('compras.store');
    Route::get('/compras/{id}', [CompraController::class, 'show'])->whereNumber('id')->name('compras.show');
    Route::delete('/compras/{id}', [CompraController::class, 'destroy'])->whereNumber('id')->name('compras.destroy');

    Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
    Route::get('/roles', [UsuarioController::class, 'roles'])->name('roles.index');
    Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
    Route::put('/usuarios/{id}', [UsuarioController::class, 'update'])->whereNumber('id')->name('usuarios.update');
    Route::patch('/usuarios/{id}/estado', [UsuarioController::class, 'toggleEstado'])->whereNumber('id')->name('usuarios.estado');
    Route::delete('/usuarios/{id}', [UsuarioController::class, 'destroy'])->whereNumber('id')->name('usuarios.destroy');

    Route::get('/reportes/resumen', [ReporteController::class, 'resumen'])->name('reportes.resumen');
    Route::get('/reportes/compras', [ReporteController::class, 'compras'])->name('reportes.compras');
    Route::get('/reportes/inventario', [ReporteController::class, 'inventario'])->name('reportes.inventario');
});
