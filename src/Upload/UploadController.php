<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UploadController
{
    public function __invoke(Request $request, UploadProcessor $processor): JsonResponse
    {
        $user = $request->user() ?? abort(401);

        // The raw body, not $request->input(): Laravel's middleware trims strings and turns '' into null.
        $body = json_decode($request->getContent(), true);
        $batch = is_array($body) ? ($body['batch'] ?? null) : null;

        if (! is_array($batch) || ! array_is_list($batch)) {
            return new JsonResponse(['message' => 'The body must be JSON with a "batch" array.'], 422);
        }

        $processor->process($batch, $user);

        return new JsonResponse;
    }
}
