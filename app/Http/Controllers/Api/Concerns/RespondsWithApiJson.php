<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Http\JsonResponse;

/**
 * One consistent JSON envelope for the public API:
 *   success: { "success": true, "data": {...} }
 *   failure: { "success": false, "error": { "code": "...", "message": "..." } }
 */
trait RespondsWithApiJson
{
    protected function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data], $status);
    }

    protected function fail(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
