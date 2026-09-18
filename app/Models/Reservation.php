<?php

namespace App\Models;

use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['starts_at', 'ends_at', 'description', 'urgency', 'all_day'])]
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Urgentie: hard nodig of niet heel hard nodig.
     */
    public const URGENCY_NORMAL = 0;

    public const URGENCY_HIGH = 1;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'urgency' => self::URGENCY_NORMAL,
        'all_day' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'urgency' => 'integer',
            'all_day' => 'boolean',
        ];
    }

    /**
     * Degene die de auto heeft gereserveerd.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Rek een hele-dagreservering op tot de volledige dag(en): van 00:00:00 op
     * de startdag tot en met 23:59:59 op de einddag. Zo hoeft de app alleen
     * datums te sturen en klopt de periode altijd.
     */
    public function normalizePeriod(): void
    {
        if ($this->all_day) {
            $this->starts_at = $this->starts_at->copy()->startOfDay();
            $this->ends_at = $this->ends_at->copy()->endOfDay();
        }
    }

    /**
     * Een geldige periode eindigt na het startmoment.
     */
    public function hasValidPeriod(): bool
    {
        return $this->ends_at > $this->starts_at;
    }

    /**
     * Hoe lang deze reservering duurt, in seconden.
     *
     * Een hele dag loopt tot 23:59:59. Die laatste seconde tellen we mee,
     * anders is een week van hele dagen 167 uur en 59 minuten en haal je de
     * prestatie "een week of langer" net niet.
     */
    public function durationInSeconds(): int
    {
        $seconds = (int) $this->starts_at->diffInSeconds($this->ends_at, absolute: true);

        return $this->all_day ? $seconds + 1 : $seconds;
    }
}
