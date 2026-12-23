<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TodoList;
use App\Models\User;
use ErgiAliko\PowerSync\Auth\TokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * DEMO ONLY: anyone can sign in as anyone. The demo client has no login screen; it makes up a user id and sends it here.
 */
class DemoTokenController
{
    public function __invoke(Request $request, TokenIssuer $issuer): JsonResponse
    {
        $id = $request->validate(['user_id' => ['required', 'uuid']])['user_id'];

        $user = User::query()->firstOrCreate(
            ['email' => "{$id}@example.com"],
            ['name' => 'Demo user', 'password' => Str::random(40)],
        );

        if ($user->wasRecentlyCreated) {
            $list = new TodoList;
            $list->name = 'Getting started';
            $list->owner_id = $user->id;
            $list->save();
        }

        // Signing in again would replace the session while an upload may be using it.
        if (Auth::id() !== $user->id) {
            Auth::login($user);
        }

        return new JsonResponse(['token' => $issuer->issue($user)]);
    }
}
