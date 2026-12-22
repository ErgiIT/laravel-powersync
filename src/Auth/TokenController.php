<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenController
{
    public function __invoke(Request $request, TokenIssuer $issuer): JsonResponse
    {
        $user = $request->user() ?? abort(401);

        return new JsonResponse([
            'token' => $issuer->issue($user),
            'powersync_url' => config('powersync.url'),
        ]);
    }
}
