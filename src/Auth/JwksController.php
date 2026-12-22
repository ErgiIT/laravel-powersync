<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Auth;

use Illuminate\Http\JsonResponse;

class JwksController
{
    public function __invoke(KeyStore $keys): JsonResponse
    {
        return new JsonResponse($keys->jwks());
    }
}
