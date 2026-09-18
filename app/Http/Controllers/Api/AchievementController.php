<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Achievements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AchievementController extends Controller
{
    /**
     * Alle prestaties met de stand van de ingelogde gebruiker erbij. Je ziet
     * dus je eigen voortgang, niet die van de anderen.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json(Achievements::forUser($request->user()));
    }
}
