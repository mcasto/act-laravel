<?php

namespace App\Support;

use App\Exceptions\AuditionAiException;
use App\Models\Audition;
use App\Models\Show;
use App\Services\GeminiAuditionGenerator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Builds an audition's page HTML from the structured form.
 *
 * - plain(): the Blade template (resources/views/auditions/notice.blade.php),
 *   colored from the poster — instant, never fails.
 * - afterResponse(): Gemini restyles the plain page from the poster. It runs
 *   after the HTTP response is sent (Gemini is slow and its 503s take about a
 *   minute; shared hosting has no queue workers and would time the request
 *   out), so callers poll for the result.
 * - buildAndSave(): the director's "Save & build page" — the plain page is
 *   saved (and so live, within the display dates) at once, then Gemini's
 *   version replaces it when it arrives. If Gemini is busy or fails, the plain
 *   page simply stays.
 */
class AuditionPageBuilder
{
    /** How long a build's status is kept for polling. */
    private const STATUS_TTL_HOURS = 24;

    /**
     * @param array $input Form data (validated input, or AuditionForm::present())
     * @return array{html: string, notice: array, poster_file: ?string}
     */
    public static function plain(array $input, Show $show): array
    {
        $notice = AuditionNotice::data($input, $show);
        $posterFile = AuditionNotice::posterFile($show);

        $html = view('auditions.notice', $notice + ['palette' => PosterPalette::fromFile($posterFile)])->render();

        return [
            'html' => GeminiAuditionGenerator::clean($html),
            'notice' => $notice,
            'poster_file' => $posterFile,
        ];
    }

    /**
     * Runs Gemini on a plain page once the current response has been sent,
     * then calls $done with {status: 'success', html} or
     * {status: 'error', code, message} (code 'busy' = Gemini overloaded).
     */
    public static function afterResponse(array $plain, callable $done): void
    {
        app()->terminating(function () use ($plain, $done) {
            set_time_limit(600);
            ignore_user_abort(true);

            try {
                $result = [
                    'status' => 'success',
                    'html' => app(GeminiAuditionGenerator::class)->generate($plain['html'], $plain['notice'], $plain['poster_file']),
                ];
            } catch (AuditionAiException $e) {
                $result = ['status' => 'error', 'code' => $e->kind, 'message' => $e->getMessage()];
            } catch (\Throwable $e) {
                logger()->error('Audition AI generation failed: ' . $e->getMessage());
                $result = ['status' => 'error', 'code' => 'failed', 'message' => 'Something went wrong generating the page. Try again, or use "Build without AI".'];
            }

            $done($result);
        });
    }

    /**
     * Saves the audition's plain page now and, when Gemini is configured,
     * starts the AI restyle. Returns the build status (see status()).
     *
     * A newer build supersedes an older one still waiting on Gemini: the
     * older result is dropped, so a slow first answer can't overwrite the
     * page built from the director's later edits.
     */
    public static function buildAndSave(Audition $audition): array
    {
        $audition->loadMissing(['show', 'sessions', 'callbacks', 'roles']);

        $plain = self::plain(AuditionForm::present($audition), $audition->show);
        $audition->saveHtmlToFile($plain['html']);

        $buildId = (string) Str::uuid();
        $aiAvailable = GeminiAuditionGenerator::configured();

        $status = self::putStatus($audition->id, [
            'id' => $buildId,
            'state' => $aiAvailable ? 'styling' : 'plain',
            'message' => $aiAvailable ? null : 'The AI styling isn\'t set up, so the page uses the plain design.',
            'started_at' => now()->toIso8601String(),
        ]);

        if ($aiAvailable) {
            $auditionId = $audition->id;

            self::afterResponse($plain, function (array $result) use ($auditionId, $buildId) {
                if ((self::status($auditionId)['id'] ?? null) !== $buildId) {
                    return; // superseded by a newer build
                }

                $audition = Audition::find($auditionId);

                if ($result['status'] === 'success' && $audition) {
                    $audition->saveHtmlToFile($result['html']);
                    $update = ['state' => 'styled', 'message' => null];
                } else {
                    $update = [
                        'state' => 'plain',
                        'message' => ($result['code'] ?? null) === 'busy'
                            ? 'Google\'s AI was too busy to restyle the page, so it uses the plain design. Save again later to retry.'
                            : 'The AI styling didn\'t work this time, so the page uses the plain design. Save again later to retry.',
                    ];
                }

                self::putStatus($auditionId, $update + self::status($auditionId));
            });
        }

        return $status;
    }

    /**
     * The latest build of an audition's page, or null if none was started
     * recently: {id, state, message, started_at, finished_at}.
     * state: 'styling' (plain page live, Gemini working), 'styled' (Gemini's
     * page live), 'plain' (plain page live; message says why).
     */
    public static function status(int $auditionId): ?array
    {
        return Cache::get(self::statusKey($auditionId));
    }

    private static function putStatus(int $auditionId, array $status): array
    {
        $status['finished_at'] = $status['state'] === 'styling' ? null : now()->toIso8601String();
        Cache::put(self::statusKey($auditionId), $status, now()->addHours(self::STATUS_TTL_HOURS));

        return $status;
    }

    private static function statusKey(int $auditionId): string
    {
        return 'audition-build:' . $auditionId;
    }
}
