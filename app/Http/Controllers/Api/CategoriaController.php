<?php

namespace App\Http\Controllers\Api;

use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Categorías: catálogo compartido (sin dueño), igual que en la web.
 */
class CategoriaController extends ApiController
{
    public function index(): JsonResponse
    {
        return $this->ok($this->tipar(Producto::obtenerCategorias(), ['id_categoria']));
    }

    public function store(Request $request): JsonResponse
    {
        $tipo = $this->validar($request);

        if (Producto::existeCategoriaTipo($tipo)) {
            return $this->error('Ya existe una categoría con ese nombre.');
        }

        return $this->resultado(Producto::registrarCategoria(['tipo' => $tipo]), 'Categoría registrada correctamente.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (! DB::table('categories')->where('id_categoria', $id)->exists()) {
            return $this->noEncontrado('Categoría no encontrada.');
        }

        $tipo = $this->validar($request);

        if (Producto::existeCategoriaTipo($tipo, $id)) {
            return $this->error('Ya existe otra categoría con ese nombre.');
        }

        return $this->resultado(Producto::editarCategoria($id, ['tipo' => $tipo]), 'Categoría actualizada correctamente.');
    }

    public function destroy(int $id): JsonResponse
    {
        if (! DB::table('categories')->where('id_categoria', $id)->exists()) {
            return $this->noEncontrado('Categoría no encontrada.');
        }

        if (DB::table('products')->where('id_categoria', $id)->exists()) {
            return $this->error('No se puede eliminar la categoría porque tiene productos asociados.');
        }

        return $this->resultado(Producto::eliminarCategoria($id), 'Categoría eliminada correctamente.');
    }

    private function validar(Request $request): string
    {
        $datos = $request->validate(
            ['tipo' => ['required', 'string', 'max:255']],
            ['tipo.required' => 'Debes ingresar el nombre de la categoría.']
        );

        return trim($datos['tipo']);
    }
}
