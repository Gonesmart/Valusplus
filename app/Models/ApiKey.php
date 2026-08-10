<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A hashed, scoped API credential for the public SMS reseller API. The plaintext
 * secret exists only at creation time (returned once, never stored); the DB
 * holds only its SHA-256 hash. A key spends its owner's existing wallet.
 */
class ApiKey extends Model
{
    /** All scopes the SMS API understands. */
    public const SCOPES = ['sms:read', 'sms:balance', 'sms:purchase', 'sms:cancel'];

    protected $fillable = [
        'user_id', 'name', 'key_hash', 'prefix', 'last_four',
        'scopes', 'rate_limit', 'allowed_ips', 'last_used_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'allowed_ips' => 'array',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /** SHA-256 is right here: the secret is already high-entropy, so a fast
     *  one-way hash gives a constant-time, indexable lookup without bcrypt cost. */
    public static function hashSecret(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * Mint a new key. Returns [ApiKey $model, string $plaintextSecret]; the
     * plaintext is the ONLY time the secret is ever available, surface it once
     * to the owner and never persist it.
     *
     * @param  array<int, string>  $scopes
     * @param  array<int, string>  $allowedIps
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, string $name, array $scopes, ?int $rateLimit = null, array $allowedIps = []): array
    {
        $secret = 'vp_live_'.Str::random(40);

        $scopes = array_values(array_intersect($scopes, self::SCOPES));
        if ($scopes === []) {
            $scopes = self::SCOPES;
        }

        $key = self::create([
            'user_id' => $user->id,
            'name' => $name,
            'key_hash' => self::hashSecret($secret),
            'prefix' => substr($secret, 0, 12),
            'last_four' => substr($secret, -4),
            'scopes' => $scopes,
            'rate_limit' => $rateLimit,
            'allowed_ips' => $allowedIps !== [] ? array_values($allowedIps) : null,
        ]);

        return [$key, $secret];
    }
}
