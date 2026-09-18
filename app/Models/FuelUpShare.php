<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Het deel van een tankbeurt dat op naam van één gebruiker komt.
 */
#[Fillable(['user_id', 'kilometers', 'amount_cents'])]
class FuelUpShare extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kilometers' => 'integer',
            'amount_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FuelUp, $this>
     */
    public function fuelUp(): BelongsTo
    {
        return $this->belongsTo(FuelUp::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
