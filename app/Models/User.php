<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'user_token', 'color'])]
#[Hidden(['user_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
        ];
    }

    /**
     * De kleuren waaruit gekozen kan worden. Elke gebruiker heeft er precies
     * één en niemand deelt dezelfde, zodat je in de agenda meteen ziet van wie
     * een reservering is.
     *
     * @var list<array{hex: string, name: string}>
     */
    public const COLORS = [
        ['hex' => '#C8384A', 'name' => 'Rood'],
        ['hex' => '#C2650B', 'name' => 'Oranje'],
        ['hex' => '#9A7B0A', 'name' => 'Mosterd'],
        ['hex' => '#2F7A46', 'name' => 'Groen'],
        ['hex' => '#12797F', 'name' => 'Turquoise'],
        ['hex' => '#2B5FA8', 'name' => 'Blauw'],
        ['hex' => '#6B4C9A', 'name' => 'Paars'],
        ['hex' => '#B03E77', 'name' => 'Roze'],
    ];

    /**
     * Lengte van de user_token: kort genoeg om over te typen.
     */
    public const USER_TOKEN_LENGTH = 5;

    /**
     * Tekens waaruit een user_token bestaat. Zonder I, O, 0 en 1, zodat een
     * code niet verkeerd wordt overgenomen.
     */
    public const USER_TOKEN_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * De kleuren uit het palet, als losse waarden.
     *
     * @return list<string>
     */
    public static function colorOptions(): array
    {
        return array_column(self::COLORS, 'hex');
    }

    /**
     * De reserveringen die deze gebruiker heeft gemaakt.
     *
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Maak een user_token die nog niet in gebruik is.
     */
    public static function generateUserToken(): string
    {
        do {
            $token = '';

            for ($i = 0; $i < self::USER_TOKEN_LENGTH; $i++) {
                $token .= self::USER_TOKEN_ALPHABET[random_int(0, strlen(self::USER_TOKEN_ALPHABET) - 1)];
            }
        } while (static::where('user_token', $token)->exists());

        return $token;
    }

    /**
     * Maak een ingetypte code vergelijkbaar met wat er is opgeslagen:
     * hoofdletters, zonder spaties of streepjes.
     */
    public static function normalizeUserToken(string $token): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $token) ?? '');
    }
}
