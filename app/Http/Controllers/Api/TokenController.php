<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenController extends Controller
{
    /**
     * Wissel een user_token in voor een API-token.
     *
     * Deze route heeft zelf geen API-token nodig: de telefoon stuurt eenmalig
     * de persoonlijke user_token en bewaart het API-token dat terugkomt.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_token' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);

        $user = User::where('user_token', User::normalizeUserToken($data['user_token']))->first();

        if (! $user) {
            return response()->json(['message' => 'Onbekende user_token.'], 401);
        }

        $deviceName = $data['device_name'] ?? 'telefoon';

        // Eén geldig token per apparaat: een nieuwe aanvraag vervangt de oude.
        $user->tokens()->where('name', $deviceName)->delete();

        return response()->json([
            'api_token' => $user->createToken($deviceName)->plainTextToken,
            'token_type' => 'Bearer',
            'user' => UserResource::make($user),
        ]);
    }

    /**
     * De ingelogde gebruiker bij het meegestuurde API-token.
     */
    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user());
    }

    /**
     * Trek het API-token in waarmee dit verzoek is gedaan (uitloggen).
     */
    public function destroy(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'API-token ingetrokken.']);
    }
}
