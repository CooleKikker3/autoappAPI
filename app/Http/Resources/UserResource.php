<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            // Null zolang deze gebruiker nog geen kleur heeft gekozen.
            'color' => $this->color,
            // Mag standen voor een ander invoeren. De app laat daar een extra
            // tabblad voor zien; de API controleert het zelf ook.
            'is_admin' => (bool) $this->is_admin,
        ];
    }
}
