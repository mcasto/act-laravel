<?php

namespace App\Http\Controllers;

use App\Helpers\PatronMail;
use App\Mail\AuditionContactDirectorMailer;
use App\Mail\AuditionRegistrationConfirmationMailer;
use App\Mail\AuditionRegistrationNoticeMailer;
use App\Models\Audition;
use App\Models\AuditionFile;
use App\Models\AuditionRegistration;
use App\Support\AuditionEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public side of on-site audition registration (replaces the Google Form):
 * registering, the "Contact the director" form, and downloading the
 * scripts/sides. Registering and contacting only work while the audition is
 * live (within its display dates); both have a honeypot field, "website",
 * that people never see and bots fill in.
 */
class AuditionRegistrationController extends Controller
{
    /**
     * Register to audition. One registration per email per audition:
     * registering again updates the name/phone (and restores a registration
     * the director removed). The registrant gets a confirmation with the
     * details and scripts/sides; the director gets a notice.
     *
     * @return JsonResponse {status: 'success', registration: {first_name, last_name, email}, updated} | {status: 'error', message}
     *
     * @source Database Model: AuditionRegistration (creates/updates/restores)
     */
    public function register(Request $request, Audition $audition): JsonResponse
    {
        if ($rejection = self::rejectIfClosed($audition, 'Registration for these auditions is closed.')) {
            return $rejection;
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-.\s]*[0-9][0-9+()\-.\s]*$/'],
        ], [
            'phone.regex' => 'Enter a valid WhatsApp / phone number.',
        ], [
            'first_name' => 'first name',
            'last_name' => 'last name',
            'phone' => 'WhatsApp / phone',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => $validator->errors()->first()]);
        }

        $data = collect($validator->validated())->map(fn ($v) => trim(preg_replace('/\s+/', ' ', $v)))->all();

        if (self::isBot($request)) {
            return self::registered($data, false);
        }

        // The column's collation is case-insensitive, so this also finds
        // "Jo@Example.com" for "jo@example.com".
        $registration = AuditionRegistration::withTrashed()
            ->where('audition_id', $audition->id)
            ->where('email', $data['email'])
            ->first();

        $updated = $registration !== null && ! $registration->trashed();

        if ($registration) {
            $registration->restore();
            $registration->update($data);
        } else {
            $registration = AuditionRegistration::create($data + ['audition_id' => $audition->id]);
        }

        self::sendRegistrationEmails($audition, $registration, $updated);

        return self::registered($data, $updated);
    }

    /**
     * The "Contact the director" form: emails the director, Reply-To the sender.
     *
     * @return JsonResponse {status: 'success'} | {status: 'error', message}
     *
     * @source None (sends mail only)
     */
    public function contactDirector(Request $request, Audition $audition): JsonResponse
    {
        if ($rejection = self::rejectIfClosed($audition, 'These auditions are over, so the director can\'t be contacted here anymore.')) {
            return $rejection;
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:200',
            'email' => 'required|email|max:255',
            'subject' => 'required|string|max:200',
            'message' => 'required|string|max:5000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => $validator->errors()->first()]);
        }

        if (self::isBot($request)) {
            return response()->json(['status' => 'success']);
        }

        $data = $validator->validated();
        $audition->loadMissing('show');

        try {
            Mail::to($audition->directorRecipients())->send(new AuditionContactDirectorMailer([
                'show_name' => $audition->show->name,
                'name' => trim($data['name']),
                'email' => trim($data['email']),
                'subject' => trim($data['subject']),
                'body_text' => trim($data['message']),
            ]));
        } catch (\Throwable $e) {
            logger()->error('Audition contact-director email failed', ['error' => $e->getMessage(), 'audition_id' => $audition->id]);

            return response()->json(['status' => 'error', 'message' => 'Sorry, your message couldn\'t be sent. Please try again in a few minutes.']);
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Download a script/sides file. PDFs open in the browser's viewer
     * (easier on phones, and they can be saved from there); anything else
     * downloads.
     *
     * @source Database Model: AuditionFile (reads)
     */
    public function downloadFile(string $token): Response
    {
        $file = AuditionFile::where('token', $token)->whereHas('audition')->first();

        if (! $file || ! Storage::disk('local')->exists($file->path)) {
            abort(404);
        }

        $disposition = $file->mime === 'application/pdf' ? 'inline' : 'attachment';

        return Storage::disk('local')->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=300',
        ], $disposition);
    }

    private static function rejectIfClosed(Audition $audition, string $message): ?JsonResponse
    {
        return $audition->isLive() ? null : response()->json(['status' => 'error', 'message' => $message]);
    }

    /** The honeypot: a field hidden from people that bots fill in. */
    private static function isBot(Request $request): bool
    {
        return filled($request->input('website'));
    }

    private static function registered(array $data, bool $updated): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'registration' => collect($data)->only(['first_name', 'last_name', 'email'])->all(),
            'updated' => $updated,
        ]);
    }

    /** Failures are logged, never shown: the registration itself is saved. */
    private static function sendRegistrationEmails(Audition $audition, AuditionRegistration $registration, bool $updated): void
    {
        $audition->loadMissing('show');

        try {
            PatronMail::to($registration->email, ccAdmin: false)->send(
                new AuditionRegistrationConfirmationMailer(AuditionEmails::confirmation($audition, $registration->first_name))
            );
        } catch (\Throwable $e) {
            logger()->error('Audition registration confirmation failed', ['error' => $e->getMessage(), 'registration_id' => $registration->id]);
        }

        try {
            Mail::to($audition->directorRecipients())->send(new AuditionRegistrationNoticeMailer([
                'show_name' => $audition->show->name,
                'name' => $registration->name,
                'email' => $registration->email,
                'phone' => $registration->phone,
                'updated' => $updated,
                'total' => $audition->registrations()->count(),
                'director_url' => AuditionEmails::directorUrl($audition),
            ]));
        } catch (\Throwable $e) {
            logger()->error('Audition registration notice failed', ['error' => $e->getMessage(), 'registration_id' => $registration->id]);
        }
    }
}
