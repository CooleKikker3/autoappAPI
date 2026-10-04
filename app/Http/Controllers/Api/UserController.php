<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    /**
     * Iedereen die de auto deelt, op volgorde van aanmaken.
     *
     * Niet alleen voor de beheerder: namen en kleuren zie je toch al bij de
     * reserveringen en in het klassement. De `user_token` blijft verborgen,
     * die staat in `Hidden` op het model.
     */
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::orderBy('id')->get());
    }
}
