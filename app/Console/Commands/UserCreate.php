<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class UserCreate extends Command
{
    protected $signature = 'user:create {name : Naam van de gebruiker}';

    protected $description = 'Maak een gebruiker aan en toon de bijbehorende user_token';

    public function handle(): int
    {
        $user = User::create([
            'name' => $this->argument('name'),
            'user_token' => User::generateUserToken(),
        ]);

        $this->info("Gebruiker #{$user->id} ({$user->name}) aangemaakt.");
        $this->line('user_token: '.$user->user_token);

        return self::SUCCESS;
    }
}
