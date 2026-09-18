<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * De vaste gebruikers van deze API.
     *
     * @var list<string>
     */
    protected array $names = [
        'Coen',
        'Thijs',
        'Joost',
        'Fred',
        'Anja',
    ];

    /**
     * Maak elke gebruiker aan die er nog niet is. Bestaande gebruikers houden
     * hun user_token, zodat opnieuw seeden niemand buitensluit.
     */
    public function run(): void
    {
        foreach ($this->names as $name) {
            $user = User::firstOrCreate(
                ['name' => $name],
                ['user_token' => User::generateUserToken()],
            );

            $this->command?->line(
                ($user->wasRecentlyCreated ? '  aangemaakt: ' : '   bestond al: ')
                .str_pad($name, 12).'  '.$user->user_token
            );
        }
    }
}
