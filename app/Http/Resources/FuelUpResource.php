<?php

namespace App\Http\Resources;

use App\Models\FuelUp;
use App\Models\FuelUpShare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FuelUp
 */
class FuelUpResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount_cents' => $this->amount_cents,
            // De kilometers die over de deelnemers verdeeld zijn.
            'kilometers' => $this->kilometers,
            'at' => $this->created_at->toIso8601String(),
            // Wie er heeft getankt en dus het bedrag heeft voorgeschoten.
            'user' => UserResource::make($this->user),
            'shares' => $this->shares
                ->sortByDesc('amount_cents')
                ->values()
                ->map(fn (FuelUpShare $share) => [
                    'user' => UserResource::make($share->user),
                    'kilometers' => $share->kilometers,
                    'amount_cents' => $share->amount_cents,
                ]),
        ];
    }
}
