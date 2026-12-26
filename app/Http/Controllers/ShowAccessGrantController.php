<?php

namespace App\Http\Controllers;

use App\Mail\DirectorInviteMailer;
use App\Models\DirectorLoginLink;
use App\Models\Show;
use App\Models\ShowAccessGrant;
use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Web-admin CRUD for a show's production-team access (who can see the show
 * in the director page, and when). Routes are gated by
 * permission:shows — reads at read-only, writes at full.
 *
 * The grants are the history of who worked each show. Removing a person
 * (entered by mistake, bowed out) deletes their row outright; a grant whose
 * dates simply run out is kept and shows as "ended". Dates are saved exactly as submitted — ShowAccessGrant::defaultWindow()
 * is only offered to the UI as a pre-fill.
 */
class ShowAccessGrantController extends Controller
{
    /**
     * A show's grants, the suggested default window, and the people who can
     * be picked (included here so a Shows-only admin doesn't also need Users
     * access just to fill the picker).
     *
     * @return JsonResponse {grants: [...], default_window: {starts_at, ends_at}, users: [{id, name, email}]}
     *
     * @source Database Models: ShowAccessGrant, Show, User (reads)
     */
    public function index(int $showId): JsonResponse
    {
        $show = Show::findOrFail($showId);

        return response()->json([
            'grants'         => $this->grantsFor($show),
            'default_window' => ShowAccessGrant::defaultWindow($show),
            'users'          => User::orderBy('name')->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email]),
        ]);
    }

    /**
     * Add a person to the show's production team
     *
     * @source Database Model: ShowAccessGrant (creates)
     */
    public function store(Request $request, int $showId): JsonResponse
    {
        $show = Show::findOrFail($showId);

        $validated = $request->validate($this->rules() + [
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereNull('deleted_at'),
                Rule::unique('show_access_grants', 'user_id')->where('show_id', $show->id),
            ],
        ], [
            'user_id.unique' => 'That person is already on this show — edit their existing row instead.',
        ]);

        ShowAccessGrant::create(['show_id' => $show->id] + $validated);

        return response()->json(['status' => 'success', 'grants' => $this->grantsFor($show)]);
    }

    /**
     * Change a grant's role or dates (the person can't be changed)
     *
     * @source Database Model: ShowAccessGrant (updates)
     */
    public function update(Request $request, int $showId, int $grantId): JsonResponse
    {
        $show = Show::findOrFail($showId);
        $grant = ShowAccessGrant::where('show_id', $show->id)->findOrFail($grantId);

        $grant->update($request->validate($this->rules()));

        return response()->json(['status' => 'success', 'grants' => $this->grantsFor($show)]);
    }

    /**
     * Remove a person from the show's production team. The row is deleted
     * outright, so access stops immediately and they drop off the list.
     *
     * @return JsonResponse {status, grants}
     *
     * @source Database Model: ShowAccessGrant (deletes)
     */
    public function destroy(int $showId, int $grantId): JsonResponse
    {
        $show = Show::findOrFail($showId);
        $grant = ShowAccessGrant::where('show_id', $show->id)->findOrFail($grantId);
        $grant->delete();

        return response()->json(['status' => 'success', 'grants' => $this->grantsFor($show)]);
    }

    /**
     * Email a person their sign-in link for the director page. The link is
     * only ever in the email, never in this response.
     *
     * @return JsonResponse {status, message, link_sent_at}
     *
     * @source Database Model: DirectorLoginLink (creates)
     */
    public function sendLink(Request $request, int $showId, int $grantId): JsonResponse
    {
        $show = Show::findOrFail($showId);
        $grant = ShowAccessGrant::where('show_id', $show->id)->with('user')->findOrFail($grantId);
        $user = $grant->user;

        if (! $user?->email) {
            return $this->linkError('This person has no email address on their user account.');
        }
        if ($grant->hasEnded()) {
            return $this->linkError("{$user->name}'s access has ended. Change the end date and save first.");
        }
        // A switched-off template is skipped silently, which would look like success.
        if (! EmailTemplates::isEnabled('director-invite')) {
            return $this->linkError('The "Director page link" email is switched off on the Email Templates page.');
        }

        [$link, $token] = DirectorLoginLink::issueFor($grant, $request->user());

        try {
            Mail::to($user->email, $user->name)->send(new DirectorInviteMailer([
                'name'      => $user->name,
                'show_name' => $show->name,
                'link'      => rtrim(config('app.frontend_url'), '/') . '/director/open/' . $token,
                'days'      => DirectorLoginLink::LIFETIME_DAYS,
            ]));
        } catch (\Throwable $e) {
            $link->delete();
            report($e);

            return $this->linkError("The email to {$user->email} couldn't be sent. Please try again.");
        }

        return response()->json([
            'status'  => 'success',
            'message' => "Link sent to {$user->email}",
            'link_sent_at' => $link->created_at->toIso8601String(),
        ]);
    }

    private function linkError(string $message): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message], 422);
    }

    private function rules(): array
    {
        return [
            'role'      => ['nullable', 'string', 'max:100'],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
        ];
    }

    private function grantsFor(Show $show)
    {
        return ShowAccessGrant::where('show_id', $show->id)
            ->with('user:id,name,email')
            ->withMax('loginLinks as link_sent_at', 'created_at')
            ->get()
            ->map(fn (ShowAccessGrant $g) => [
                'id'         => $g->id,
                'user_id'    => $g->user_id,
                'user_name'  => $g->user?->name ?? '(deleted user)',
                'user_email' => $g->user?->email,
                'role'       => $g->role,
                'starts_at'  => $g->starts_at?->toDateString(),
                'ends_at'    => $g->ends_at?->toDateString(),
                'link_sent_at' => $g->link_sent_at ? Carbon::parse($g->link_sent_at)->toIso8601String() : null,
                'status'     => $g->isActive() ? 'active' : ($g->isUpcoming() ? 'upcoming' : 'ended'),
            ])
            ->sortBy(fn ($g) => [['active' => 0, 'upcoming' => 1, 'ended' => 2][$g['status']], $g['user_name']])
            ->values();
    }
}
