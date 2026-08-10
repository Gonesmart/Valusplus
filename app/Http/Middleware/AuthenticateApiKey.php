<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a public-API request by its API key. The key arrives as
 * `Authorization: Bearer <key>` or `X-API-Key: <key>`; we hash it and look up
 * the (non-revoked) ApiKey. On success the owning User is bound as the request
 * user and the ApiKey is stashed on the request for scope/rate-limit checks.
 * The raw key is never logged. All failures return the standard JSON error
 * envelope, never a redirect (this is an API surface).
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->token($request);

        if ($token === null || $token === '') {
            return $this->error('UNAUTHENTICATED', 'API key missing. Send it as a Bearer token or X-API-Key header.', 401);
        }

        $apiKey = ApiKey::query()
            ->where('key_hash', ApiKey::hashSecret($token))
            ->whereNull('revoked_at')
            ->first();

        if ($apiKey === null) {
            return $this->error('UNAUTHENTICATED', 'Invalid or revoked API key.', 401);
        }

        if (! empty($apiKey->allowed_ips) && ! in_array($request->ip(), $apiKey->allowed_ips, true)) {
            return $this->error('IP_NOT_ALLOWED', 'This API key is not permitted from your IP address.', 403);
        }

        // Throttled last-used stamp: avoid a DB write on every single request.
        if ($apiKey->last_used_at === null || $apiKey->last_used_at->lt(now()->subMinute())) {
            $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $request->setUserResolver(fn () => $apiKey->user);
        $request->attributes->set('api_key', $apiKey);

        return $next($request);
    }

    private function token(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');

        if (Str::startsWith($header, 'Bearer ')) {
            return trim(substr($header, 7));
        }

        return $request->header('X-API-Key');
    }

    private function error(string $code, string $message, int $status): Response
    {
        return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
