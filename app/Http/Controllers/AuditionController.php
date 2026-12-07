<?php

namespace App\Http\Controllers;

use App\Helpers\LocalTime;
use App\Models\Audition;
use App\Models\AuditionPreview;
use App\Models\Show;
use App\Services\GeminiAuditionGenerator;
use App\Support\AuditionForm;
use App\Support\AuditionNotice;
use App\Support\AuditionPageBuilder;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AuditionController extends Controller
{
    /**
     * Get audition information for a specific show
     *
     * @param int $id The show ID to retrieve audition information for
     * @return array Status and audition data
     *
     * @source Database Model: Audition (reads)
     */
    public function show(int $id)
    {
        $show = Show::find($id);

        if (!$show) {
            return ['status' => 'error', 'message' => 'Show not found'];
        }

        $audition = Audition::with(['sessions', 'callbacks', 'roles'])
            ->where('show_id', $id)
            ->first();

        return [
            'status' => 'success',
            'audition' => $audition ? AuditionForm::present($audition) : null,
            'defaults' => AuditionNotice::defaults($show),
            'ai_available' => GeminiAuditionGenerator::configured(),
            'preview_uid' => AuditionPreview::forShow($id)->uid,
        ];
    }

    /**
     * Create a new audition record
     *
     * Validates the incoming request data and creates a new audition
     * using the model's custom createWithHtml method which handles
     * HTML content storage.
     *
     * @param Request $request Contains display_date, end_display_date, html, show_id
     * @return array Status and created audition or error message
     *
     * @source Database Model: Audition (creates)
     */
    public function store(Request $request)
    {
        $validator = AuditionForm::validator($request->all());

        if ($validator->fails()) {
            return ['status' => 'error', 'message' => $validator->errors()->first()];
        }

        try {
            $audition = AuditionForm::save(null, $validator->validated());

            return ['status' => 'success', 'audition' => AuditionForm::present($audition)];
        } catch (Exception $e) {
            logger()->error($e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to create audition record'];
        }
    }

    /**
     * Update an existing audition record
     *
     * Validates the incoming request data and updates the audition
     * using the model's custom updateWithHtml method which handles
     * HTML content storage.
     *
     * @param Request $request Contains display_date, end_display_date, html, show_id
     * @param int $id The audition ID to update
     * @return array Status and updated audition or error message
     *
     * @source Database Model: Audition (updates)
     */
    public function update(Request $request, int $id)
    {
        $validator = AuditionForm::validator($request->all());

        if ($validator->fails()) {
            return ['status' => 'error', 'message' => $validator->errors()->first()];
        }

        try {
            $audition = Audition::find($id);

            if (!$audition) {
                return ['status' => 'error', 'message' => 'Audition not found'];
            }

            $audition = AuditionForm::save($audition, $validator->validated());

            return ['status' => 'success', 'audition' => AuditionForm::present($audition)];
        } catch (Exception $e) {
            logger()->error($e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to update audition record'];
        }
    }

    /**
     * Build the audition page's HTML from the form's current (unsaved)
     * values. engine "ai" restyles it with Gemini from the poster; "plain"
     * is the Blade template alone. Nothing is saved — the HTML goes into the
     * editor, and Save stores it.
     *
     * "plain" answers at once. "ai" answers {status: 'pending', token}; poll
     * generationStatus(token). Gemini being overloaded (503 etc., already
     * retried) ends as status "error" with code "busy".
     *
     * @return array {status, html} | {status: 'pending', token} | {status: 'error', code, message}
     */
    public function generateHtml(Request $request)
    {
        $validator = AuditionForm::validator($request->all(), [
            'engine' => 'required|in:ai,plain',
        ]);

        if ($validator->fails()) {
            return ['status' => 'error', 'code' => 'invalid', 'message' => $validator->errors()->first()];
        }

        $data = $validator->validated();
        $show = Show::find($data['show_id']);

        if (!$show) {
            return ['status' => 'error', 'code' => 'invalid', 'message' => 'Show not found'];
        }

        $plain = AuditionPageBuilder::plain($data, $show);

        if ($data['engine'] === 'plain') {
            return ['status' => 'success', 'html' => $plain['html']];
        }

        // The AI version runs after this response is sent; the page polls
        // generationStatus() for the result.
        $token = (string) Str::uuid();
        Cache::put(self::generationKey($token), ['status' => 'pending'], now()->addMinutes(30));

        AuditionPageBuilder::afterResponse($plain, function (array $result) use ($token) {
            Cache::put(self::generationKey($token), $result, now()->addMinutes(30));
        });

        return ['status' => 'pending', 'token' => $token];
    }

    /**
     * Poll an AI generation started by generateHtml().
     *
     * @return array {status: 'pending'} | {status: 'success', html} | {status: 'error', code, message}
     */
    public function generationStatus(string $token)
    {
        return Cache::get(self::generationKey($token))
            ?? ['status' => 'error', 'code' => 'failed', 'message' => 'That generation has expired. Try again.'];
    }

    private static function generationKey(string $token): string
    {
        return 'audition-ai:' . $token;
    }

    /**
     * Get the currently active audition
     *
     * Retrieves auditions that are currently within their display date range
     * (between display_date and end_display_date), including the related show data.
     *
     * @return JsonResponse The current audition with show relationship, files and registration_open, or null
     *
     * @source Database Model: Audition (reads with Show relationship)
     */
    public function current(): JsonResponse
    {
        $currentAudition = Audition::with(['show', 'files'])
            ->where('display_date', '<=', LocalTime::todayString())
            ->where('end_display_date', '>=', LocalTime::todayString())
            ->first();

        return response()->json($currentAudition ? self::forPublic($currentAudition, registrationOpen: true) : null);
    }

    /**
     * A show's saved audition, by its preview link's uid, ignoring the
     * display dates — backs the public /audition/preview/{uid} page.
     *
     * @return JsonResponse The audition with show relationship, or null for
     *                      an unknown uid or a show with no audition saved yet
     *
     * @source Database Models: AuditionPreview, Audition (reads with Show relationship)
     */
    public function preview(string $uid): JsonResponse
    {
        $preview = AuditionPreview::where('uid', $uid)->first();

        $audition = $preview ? Audition::with(['show', 'files'])->where('show_id', $preview->show_id)->first() : null;

        // The forms are shown but disabled on a preview, so staff checking
        // the page can't register or email the director by mistake.
        return response()->json($audition ? self::forPublic($audition, registrationOpen: false) : null);
    }

    /**
     * The audition as the public page gets it: the model (with its show and
     * HTML) plus registration_open and the scripts/sides as
     * [{name, size, url}]. Never registrations.
     */
    private static function forPublic(Audition $audition, bool $registrationOpen): array
    {
        return [
            ...$audition->toArray(),
            'registration_open' => $registrationOpen,
            'files' => $audition->files->map->forPublic()->values()->all(),
        ];
    }
}
