<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class UserList extends Command
{
    protected $signature = 'user:list';

    protected $description = 'Toon alle gebruikers met hun user_token en aantal actieve API-tokens';

    public function handle(): int
    {
        $users = User::withCount('tokens')->get();

        if ($users->isEmpty()) {
            $this->warn('Nog geen gebruikers. Maak er een met: php artisan user:create "Naam"');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Naam', 'user_token', 'API-tokens'],
            $users->map(fn (User $user) => [
                $user->id,
                $user->name,
                $user->user_token,
                $user->tokens_count,
            ]),
        );

        return self::SUCCESS;
    }
}
