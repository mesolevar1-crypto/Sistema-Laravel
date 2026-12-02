<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Guardado y borrado de imágenes de productos en public/uploads/productos.
 * Lo usan el panel web y la API móvil, para que ambos apliquen las
 * mismas reglas (máx. 2 MB; jpg, png, gif o webp).
 */
class ImagenProducto
{
    private const CARPETA = 'uploads/productos';

    private const TAMANO_MAXIMO = 2 * 1024 * 1024;

    /** @var array<string, string> */
    private const TIPOS_PERMITIDOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    /**
     * Guarda el archivo y devuelve su ruta relativa, o false si no es válido.
     */
    public static function guardar(?UploadedFile $archivo): string|false
    {
        if (! $archivo || ! $archivo->isValid()) {
            return false;
        }

        if ($archivo->getSize() > self::TAMANO_MAXIMO) {
            return false;
        }

        $extension = self::TIPOS_PERMITIDOS[$archivo->getMimeType()] ?? null;

        if ($extension === null) {
            return false;
        }

        $directorio = public_path(self::CARPETA);

        if (! is_dir($directorio) && ! mkdir($directorio, 0755, true) && ! is_dir($directorio)) {
            return false;
        }

        $nombreArchivo = 'producto_'.now()->format('YmdHis').'_'.Str::random(10).'.'.$extension;

        $archivo->move($directorio, $nombreArchivo);

        return self::CARPETA.'/'.$nombreArchivo;
    }

    /**
     * Borra la imagen anterior del disco, salvo que sea la misma que la nueva.
     */
    public static function eliminar(?string $imagenAnterior, ?string $imagenNueva = null): void
    {
        if (empty($imagenAnterior) || ! str_starts_with($imagenAnterior, self::CARPETA.'/')) {
            return;
        }

        $rutaAnterior = public_path($imagenAnterior);
        $rutaNueva = $imagenNueva ? public_path($imagenNueva) : null;

        if (is_file($rutaAnterior) && $rutaAnterior !== $rutaNueva) {
            @unlink($rutaAnterior);
        }
    }

    public static function url(?string $imagen): ?string
    {
        return empty($imagen) ? null : asset($imagen);
    }
}
