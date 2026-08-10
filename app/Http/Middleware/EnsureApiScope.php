<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates an API route behind a required scope on the authenticated key. Runs
 * after AuthenticateApiKey, which stashes the ApiKey on the request.
 */
class EnsureApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $apiKey = $request->attributes->get('api_key');

        if (! $apiKey instanceof ApiKey || ! $apiKey->hasScope($scope)) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'FORBIDDEN_SCOPE', 'message' => "This API key is missing the required scope: {$scope}."],
            ], 403);
        }

        return $next($request);
    }
}
