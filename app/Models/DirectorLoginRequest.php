<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One "email me a sign-in link" request from the director page — see
 * DirectorEmailLoginController and the migration's notes. Expired rows are
 * kept (history), never used again.
 */
class DirectorLoginRequest extends Model
{
    /** How long the emailed link (and the waiting screen) stay valid. */
    public const LIFETIME_MINUTES = 5;

    /** After approval, how long the waiting screen has to pick up its token. */
    public const CLAIM_MINUTES = 10;

    protected $fillable = [
        'user_id',
        'email',
        'device_name',
        'request_secret_hash',
        'link_token_hash',
        'expires_at',
        'approved_at',
        'claimed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'approved_at' => 'datetime',
        'claimed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * Makes a request, returning it with its two plain secrets (shown once:
     * one to the waiting screen, one in the email).
     *
     * @return array{0: self, 1: string, 2: string} [request, requestSecret, linkToken]
     */
    public static function start(?User $user, string $email, string $deviceName): array
    {
        $requestSecret = Str::random(48);
        $linkToken = Str::random(48);

        $request = static::create([
            'user_id' => $user?->id,
            'email' => $email,
            'device_name' => $deviceName,
            'request_secret_hash' => self::hash($requestSecret),
            'link_token_hash' => self::hash($linkToken),
            'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
        ]);

        return [$request, $requestSecret, $linkToken];
    }

    public static function findByLinkToken(string $token): ?self
    {
        return static::where('link_token_hash', self::hash($token))->first();
    }

    public function secretMatches(string $secret): bool
    {
        return hash_equals($this->request_secret_hash, self::hash($secret));
    }

    /** The link can still be approved: a real user, not expired, not yet used. */
    public function approvable(): bool
    {
        return $this->user_id !== null && $this->approved_at === null && $this->expires_at->isFuture();
    }

    /** Approved and not yet picked up, within the claim window. */
    public function claimable(): bool
    {
        return $this->approved_at !== null
            && $this->claimed_at === null
            && $this->approved_at->gt(now()->subMinutes(self::CLAIM_MINUTES));
    }
}
