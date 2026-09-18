<?php

namespace App\Providers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Geef resources terug zonder omhullende "data"-sleutel.
        JsonResource::withoutWrapping();

        // Accepteer het API-token als "X-API-TOKEN"-header, naast de
        // standaard "Authorization: Bearer <token>".
        Sanctum::getAccessTokenFromRequestUsing(
            fn (Request $request) => $request->header('X-API-TOKEN') ?: $request->bearerToken()
        );
    }
}
