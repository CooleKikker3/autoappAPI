<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class UserAdmin extends Command
{
    protected $signature = 'user:admin {name : Naam van de gebruiker} {--af : Haal het beheerdersrecht juist weg}';

    protected $description = 'Maak iemand beheerder, zodat die kilometerstanden voor een ander mag invoeren';

    public function handle(): int
    {
        $user = User::where('name', $this->argument('name'))->first();

        if (! $user) {
            $this->error("Geen gebruiker gevonden met de naam \"{$this->argument('name')}\".");
            $this->line('Kijk met: php artisan user:list');

            return self::FAILURE;
        }

        $user->is_admin = ! $this->option('af');
        $user->save();

        $this->info($user->is_admin
            ? "{$user->name} is nu beheerder."
            : "{$user->name} is geen beheerder meer.");

        return self::SUCCESS;
    }
}
