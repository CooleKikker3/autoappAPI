<?php

namespace App\Models;

use Database\Factories\FuelUpFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['amount_cents', 'kilometers', 'last_reading_id'])]
class FuelUp extends Model
{
    /** @use HasFactory<FuelUpFactory> */
    use HasFactory;

    /**
     * Het hoogste bedrag dat je kunt doorgeven, in centen. Een tank van een
     * up! kost geen duizend euro; dit houdt een verdraaid rolletje tegen.
     */
    public const MAX_AMOUNT_CENTS = 99999;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'kilometers' => 'integer',
            'last_reading_id' => 'integer',
        ];
    }

    /**
     * Wie er heeft getankt en het bedrag heeft voorgeschoten.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Wat ieder van deze tankbeurt moest betalen.
     *
     * @return HasMany<FuelUpShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(FuelUpShare::class);
    }

    /**
     * De laatste tankbeurt, of null als er nog nooit is getankt.
     */
    public static function mostRecent(): ?self
    {
        return static::orderByDesc('created_at')->orderByDesc('id')->first();
    }
}
