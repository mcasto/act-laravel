<?php

namespace App\Http\Controllers;

use App\Models\DirectorLoginLink;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Signing in / out of the director page with the link an admin emails from
 * Production Team Access (ShowAccessGrantController::sendLink()). People can
 * also ask for a link themselves — see DirectorEmailLoginController.
 */
class DirectorLinkLoginController extends Controller
{
    /**
     * Exchange an emailed link's token for a director-only token. A POST made
     * by the page, so a mail scanner merely fetching the URL does nothing.
     *
     * The token carries only the 'director' ability, so EnsureAdminToken /
     * CheckSectionPermission keep it off every regular admin route, and is
     * named after the device so it can be listed and revoked individually.
     *
     * @return JsonResponse {token, user: {id, name}} or 422 if the link no longer works
     *
     * @source Database Model: DirectorLoginLink (reads), personal_access_tokens (creates)
     */
    public function signIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token'       => ['required', 'string', 'max:100'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = DirectorLoginLink::userFor($validated['token']);

        if (! $user) {
            return response()->json([
                'status'  => 'error',
                'message' => 'This link has expired or no longer works',
            ], 422);
        }

        return response()->json([
            'token' => $user->createToken(trim($validated['device_name']), [User::APP_TOKEN_ABILITY])->plainTextToken,
            'user'  => ['id' => $user->id, 'name' => $user->name],
        ]);
    }

    /**
     * Sign this device out: delete the calling director token only
     *
     * @source Database: personal_access_tokens (deletes current token)
     */
    public function signOut(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        // tokenCan('director') is also true for '*' tokens, so test for
        // the absence of '*' instead — web logins must use /logout.
        if ($request->user()->tokenCan('*') || ! method_exists($token, 'delete')) {
            return response()->json(['status' => 'error', 'message' => 'Not a director-page token'], 403);
        }

        $token->delete();

        return response()->json(['status' => 'success']);
    }
}
