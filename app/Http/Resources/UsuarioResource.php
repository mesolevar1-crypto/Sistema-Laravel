<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_usuario' => $this->id_usuario,
            'nombre' => $this->persona?->nombre,
            'telefono' => $this->persona?->telefono,
            'correo' => $this->persona?->correo,
            'rol' => $this->rol?->nombre,
        ];
    }
}
