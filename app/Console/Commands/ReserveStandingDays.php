<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ReserveStandingDays extends Command
{
    protected $signature = 'reservations:standing
        {--user= : Voor wie de vaste dagen zijn; standaard Anja}
        {--month= : Voor welke maand, als 2026-10; standaard de maand over een maand}';

    protected $description = 'Zet de vaste dagen klaar (ma t/m do, 08:00–17:30) voor een maand verderop';

    /**
     * Wie deze vaste afspraak heeft.
     */
    public const USER = 'Anja';

    /**
     * Op welke dagen, als ISO-dagnummers: 1 is maandag, dus dit is maandag tot
     * en met donderdag.
     *
     * @var list<int>
     */
    public const DAYS = [1, 2, 3, 4];

    public const STARTS_AT = '08:00';

    public const ENDS_AT = '17:30';

    /**
     * Komt als omschrijving in de agenda te staan, zodat iedereen ziet dat dit
     * de vaste afspraak is en niet een losse reservering.
     */
    public const DESCRIPTION = 'Werken';

    public function handle(): int
    {
        $name = $this->option('user') ?: self::USER;
        $user = User::where('name', $name)->first();

        if (! $user) {
            $this->error("Er is geen gebruiker met de naam {$name}.");

            return self::FAILURE;
        }

        $month = $this->month();

        if (! $month) {
            $this->error('Geef de maand op als jaar-maand, bijvoorbeeld --month=2026-10.');

            return self::FAILURE;
        }

        $this->line(sprintf(
            'Vaste dagen van %s voor %s (ma t/m do, %s–%s).',
            $user->name,
            $month->locale('nl')->translatedFormat('F Y'),
            self::STARTS_AT,
            self::ENDS_AT,
        ));

        $made = 0;
        $skipped = 0;
        $day = $month->copy()->startOfMonth();
        $lastDay = $month->copy()->endOfMonth();

        while ($day <= $lastDay) {
            if (in_array($day->dayOfWeekIso, self::DAYS, true)) {
                $this->reserve($user, $day) ? $made++ : $skipped++;
            }

            $day->addDay();
        }

        $this->info("{$made} gezet, {$skipped} overgeslagen.");

        if ($skipped > 0) {
            $this->line('Overgeslagen dagen stonden er al, of zijn geannuleerd en blijven dat.');
        }

        if ($user->color === null) {
            $this->warn("{$user->name} heeft nog geen kleur gekozen; haar blokken zijn zolang grijs in de agenda.");
        }

        return self::SUCCESS;
    }

    /**
     * Zet één vaste dag klaar. Geeft false terug als die dag al is geregeld.
     */
    protected function reserve(User $user, Carbon $day): bool
    {
        $startsAt = $day->copy()->setTimeFromTimeString(self::STARTS_AT);

        // Ook geannuleerde reserveringen tellen mee. Zegt iemand een vaste dag
        // af, dan hoort die niet de volgende nacht weer terug te staan.
        $alreadyArranged = Reservation::withTrashed()
            ->where('user_id', $user->id)
            ->where('starts_at', $startsAt)
            ->exists();

        if ($alreadyArranged) {
            return false;
        }

        $reservation = new Reservation([
            'starts_at' => $startsAt,
            'ends_at' => $day->copy()->setTimeFromTimeString(self::ENDS_AT),
            'description' => self::DESCRIPTION,
            'urgency' => Reservation::URGENCY_NORMAL,
            'all_day' => false,
        ]);

        $reservation->user()->associate($user);
        $reservation->save();

        return true;
    }

    /**
     * De maand waarvoor we reserveren: standaard de maand over een maand, dus
     * in januari regel je februari. Met --month kies je er zelf een.
     */
    protected function month(): ?Carbon
    {
        $given = $this->option('month');

        if (! $given) {
            return now()->startOfMonth()->addMonth();
        }

        if (preg_match('/^\d{4}-\d{2}$/', $given) !== 1) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', "{$given}-01")->startOfMonth();
    }
}
