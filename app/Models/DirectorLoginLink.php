<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A sign-in link an admin emailed to a production-team member
 * (ShowAccessGrantController::sendLink()). Opening it signs that browser in
 * to the director page — see DirectorLinkLoginController.
 *
 * It can be opened more than once until it expires, so the same email works
 * on a phone and a computer, and an email scanner that opens links first
 * can't use it up.
 */
class DirectorLoginLink extends Model
{
    public const LIFETIME_DAYS = 7;

    protected $fillable = [
        'show_access_grant_id',
        'token_hash',
        'expires_at',
        'created_by',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function grant()
    {
        return $this->belongsTo(ShowAccessGrant::class, 'show_access_grant_id');
    }

    /**
     * @return array{0: self, 1: string} [link, plain token (only ever in the email)]
     */
    public static function issueFor(ShowAccessGrant $grant, ?User $issuedBy = null): array
    {
        $token = Str::random(48);

        $link = static::create([
            'show_access_grant_id' => $grant->id,
            'token_hash'           => hash('sha256', $token),
            'expires_at'           => now()->addDays(self::LIFETIME_DAYS),
            'created_by'           => $issuedBy?->id,
        ]);

        return [$link, $token];
    }

    /** The person this link signs in, or null if it no longer works. */
    public static function userFor(string $token): ?User
    {
        $grant = static::where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first()
            ?->grant;

        return $grant && ! $grant->hasEnded() ? $grant->user : null;
    }

    /** Stops every outstanding link for a user (e.g. when a device is revoked). */
    public static function expireAllFor(User $user): void
    {
        static::whereHas('grant', fn ($q) => $q->where('user_id', $user->id))
            ->where('expires_at', '>', now())
            ->update(['expires_at' => now()]);
    }
}
