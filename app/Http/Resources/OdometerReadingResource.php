<?php

namespace App\Http\Resources;

use App\Models\OdometerReading;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OdometerReading
 */
class OdometerReadingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kilometers' => $this->kilometers,
            // Wanneer de stand is doorgegeven, niet wanneer hij is afgelezen.
            'recorded_at' => $this->created_at->toIso8601String(),
            'user' => UserResource::make($this->user),
        ];
    }
}
