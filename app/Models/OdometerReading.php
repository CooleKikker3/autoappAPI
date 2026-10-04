<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\OdometerReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['kilometers'])]
class OdometerReading extends Model
{
    /** @use HasFactory<OdometerReadingFactory> */
    use HasFactory;

    /**
     * De hoogste stand die je kunt doorgeven. Zes cijfers: de teller gaat
     * binnenkort over de 99.999 heen en moet daarna nog een tijd mee.
     */
    public const MAX_KILOMETERS = 999999;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kilometers' => 'integer',
        ];
    }

    /**
     * Wie deze stand heeft doorgegeven.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * De laatst doorgegeven stand, of null als er nog nooit een is ingevoerd.
     *
     * Niet `latest()` genoemd: dat is al een methode op de query builder van
     * Eloquent zelf.
     */
    public static function mostRecent(): ?self
    {
        return static::orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /**
     * Een kilometerteller loopt niet terug. Een lagere stand dan de vorige is
     * dus bijna altijd een vergissing, en die houden we tegen.
     *
     * Staat hier op het model omdat er twee wegen naar binnen zijn: het
     * doorgeven van een losse stand, en het doorgeven van een tankbeurt.
     *
     * @throws ValidationException
     */
    /**
     * Dezelfde controle, maar dan voor een stand die ergens tússen de
     * bestaande standen wordt gezet.
     *
     * Een beheerder mag een stand van vorige week alsnog invoeren. Die komt
     * dan niet achteraan maar ertussen, en moet dus aan twee kanten kloppen:
     * niet lager dan de stand ervoor en niet hoger dan de stand erna. Zou dat
     * niet kloppen, dan levert het bij `FuelLedger::legs()` een rit van nul
     * kilometer op en gaat de brandstofverdeling stilletjes scheef.
     *
     * @throws ValidationException
     */
    public static function ensureFitsAt(int $kilometers, CarbonInterface $at): void
    {
        $before = static::where('created_at', '<=', $at)
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        $after = static::where('created_at', '>', $at)
            ->orderBy('created_at')->orderBy('id')->first();

        $problems = [];

        if ($before && $kilometers < $before->kilometers) {
            $problems[] = sprintf(
                'Op %s stond de teller al op %s km.',
                $before->created_at->translatedFormat('j F H:i'),
                number_format($before->kilometers, 0, ',', '.'),
            );
        }

        if ($after && $kilometers > $after->kilometers) {
            $problems[] = sprintf(
                'Op %s stond de teller op %s km.',
                $after->created_at->translatedFormat('j F H:i'),
                number_format($after->kilometers, 0, ',', '.'),
            );
        }

        if ($problems !== []) {
            throw ValidationException::withMessages([
                'kilometers' => implode(' ', $problems).' Een kilometerteller loopt niet terug.',
            ]);
        }
    }

    public static function ensureNotBelowPrevious(int $kilometers): void
    {
        $previous = self::mostRecent();

        if ($previous && $kilometers < $previous->kilometers) {
            throw ValidationException::withMessages([
                'kilometers' => sprintf(
                    'De vorige stand was al %s km. Een kilometerstand kan niet omlaag.',
                    number_format($previous->kilometers, 0, ',', '.'),
                ),
            ]);
        }
    }
}
