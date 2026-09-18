<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ColorController extends Controller
{
    /**
     * Het hele kleurenpalet, met per kleur of iemand anders die al heeft. Je
     * eigen kleur staat dus niet als bezet: die mag je houden.
     */
    public function index(Request $request): JsonResponse
    {
        $taken = User::whereNotNull('color')
            ->whereKeyNot($request->user()->id)
            ->pluck('color')
            ->all();

        $colors = array_map(
            fn (array $color) => [...$color, 'taken' => in_array($color['hex'], $taken, true)],
            User::COLORS,
        );

        return response()->json($colors);
    }

    /**
     * Kies je kleur. Twee mensen kunnen dezelfde kleur niet delen.
     */
    public function update(Request $request): UserResource
    {
        $data = $request->validate([
            'color' => ['required', 'string', Rule::in(User::colorOptions())],
        ], [
            'color.in' => 'Deze kleur staat niet in het palet.',
        ]);

        $takenBySomeoneElse = User::where('color', $data['color'])
            ->whereKeyNot($request->user()->id)
            ->exists();

        if ($takenBySomeoneElse) {
            throw ValidationException::withMessages([
                'color' => 'Deze kleur is al van iemand anders.',
            ]);
        }

        $user = $request->user();
        $user->update(['color' => $data['color']]);

        return UserResource::make($user);
    }
}
