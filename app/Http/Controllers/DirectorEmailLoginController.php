<?php

namespace App\Http\Controllers;

use App\Helpers\LocalTime;
use App\Mail\DirectorLoginMailer;
use App\Models\DirectorLoginRequest;
use App\Models\ShowAccessGrant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Email sign-in for the director page — nobody types a code:
 *
 * 1. start(): the director enters their email. The answer is always the
 *    same ({request_id, secret}); only someone on a production team whose
 *    access hasn't ended gets an email.
 * 2. The email's button opens /director/login/{token} in any browser;
 *    linkInfo() shows which device asked, approve() approves it.
 * 3. claim(): the screen that asked has been polling with its secret; once
 *    approved it receives a 'director' token, like the one from an admin's
 *    emailed link (DirectorLinkLoginController::signIn()).
 */
class DirectorEmailLoginController extends Controller
{
    /** Emails per address per 10 minutes, so the form can't be used to flood someone. */
    private const EMAILS_PER_ADDRESS = 3;

    /**
     * @return JsonResponse {request_id, secret, expires_at}
     *
     * @source Database Model: DirectorLoginRequest (creates)
     */
    public function start(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = self::eligibleUser($email);

        [$login, $secret, $linkToken] = DirectorLoginRequest::start($user, $email, trim($validated['device_name']));

        if ($user && RateLimiter::attempt('director-login-email:' . $email, self::EMAILS_PER_ADDRESS, fn () => true, 600)) {
            try {
                Mail::to($user->email, $user->name)->send(new DirectorLoginMailer([
                    'name' => $user->name,
                    'device_name' => $login->device_name,
                    'link' => url('/director/login/' . $linkToken),
                    'minutes' => DirectorLoginRequest::LIFETIME_MINUTES,
                ]));
            } catch (\Throwable $e) {
                logger()->error('Director sign-in email failed', ['error' => $e->getMessage(), 'user_id' => $user->id]);
            }
        }

        return response()->json([
            'request_id' => $login->id,
            'secret' => $secret,
            'expires_at' => $login->expires_at->toIso8601String(),
        ]);
    }

    /**
     * What the link page shows before approving.
     *
     * @return JsonResponse {valid, reason?: 'expired'|'used'|'invalid', request_id?, device_name?, requested_at?}
     */
    public function linkInfo(string $token): JsonResponse
    {
        $login = DirectorLoginRequest::findByLinkToken($token);

        if (! $login || $login->user_id === null) {
            return response()->json(['valid' => false, 'reason' => 'invalid']);
        }

        return response()->json([
            'valid' => $login->approvable(),
            'reason' => $login->approvable() ? null : ($login->approved_at ? 'used' : 'expired'),
            'request_id' => $login->id,
            'device_name' => $login->device_name,
            'requested_at' => $login->created_at->toIso8601String(),
        ]);
    }

    /**
     * Approve the sign-in (single use, while the link is valid).
     *
     * @return JsonResponse {status: 'success', request_id} | {status: 'error', reason, message}
     *
     * @source Database Model: DirectorLoginRequest (updates approved_at)
     */
    public function approve(string $token): JsonResponse
    {
        $login = DirectorLoginRequest::findByLinkToken($token);

        if (! $login || ! $login->approvable()) {
            $reason = ! $login || $login->user_id === null ? 'invalid' : ($login->approved_at ? 'used' : 'expired');

            return response()->json(['status' => 'error', 'reason' => $reason, 'message' => self::linkMessage($reason)]);
        }

        // Atomic, so two taps can't both approve.
        $approved = DirectorLoginRequest::where('id', $login->id)->whereNull('approved_at')
            ->update(['approved_at' => now()]);

        return $approved === 1
            ? response()->json(['status' => 'success', 'request_id' => $login->id])
            : response()->json(['status' => 'error', 'reason' => 'used', 'message' => self::linkMessage('used')]);
    }

    /**
     * The waiting screen's poll.
     *
     * @return JsonResponse {status: 'pending'} | {status: 'expired'} | {status: 'success', token, user: {id, name}}
     *
     * @source Database: DirectorLoginRequest (updates claimed_at), personal_access_tokens (creates)
     */
    public function claim(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'request_id' => ['required', 'integer'],
            'secret' => ['required', 'string', 'max:100'],
        ]);

        $login = DirectorLoginRequest::find($validated['request_id']);

        if (! $login || ! $login->secretMatches($validated['secret'])) {
            return response()->json(['status' => 'expired']);
        }

        if ($login->approved_at === null) {
            return response()->json(['status' => $login->expires_at->isFuture() ? 'pending' : 'expired']);
        }

        if (! $login->claimable()) {
            return response()->json(['status' => 'expired']);
        }

        return DB::transaction(function () use ($login) {
            $claimed = DirectorLoginRequest::where('id', $login->id)->whereNull('claimed_at')
                ->update(['claimed_at' => now()]);
            $user = $login->user;

            if ($claimed !== 1 || ! $user) {
                return response()->json(['status' => 'expired']);
            }

            $token = $user->createToken($login->device_name, [User::APP_TOKEN_ABILITY])->plainTextToken;

            return response()->json([
                'status' => 'success',
                'token' => $token,
                'user' => ['id' => $user->id, 'name' => $user->name],
            ]);
        });
    }

    /**
     * The user with this email if they're on a production team whose access
     * hasn't ended (an upcoming grant counts: they'll see "starts on …").
     */
    private static function eligibleUser(string $email): ?User
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            return null;
        }

        $today = LocalTime::todayString();
        $hasGrant = ShowAccessGrant::where('user_id', $user->id)
            ->whereHas('show')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $today))
            ->exists();

        return $hasGrant ? $user : null;
    }

    private static function linkMessage(string $reason): string
    {
        return match ($reason) {
            'used' => 'This link was already used. If you still need to sign in, ask for a new one on the director page.',
            'expired' => 'This link has expired (they last ' . DirectorLoginRequest::LIFETIME_MINUTES . ' minutes). Ask for a new one on the director page.',
            default => 'This link isn\'t valid. Ask for a new one on the director page.',
        };
    }
}
