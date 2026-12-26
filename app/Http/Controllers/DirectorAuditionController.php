<?php

namespace App\Http\Controllers;

use App\Helpers\EmailHtml;
use App\Helpers\PatronMail;
use App\Mail\AuditionMessageMailer;
use App\Models\Audition;
use App\Models\AuditionFile;
use App\Models\AuditionPreview;
use App\Models\AuditionRegistration;
use App\Models\Show;
use App\Services\ChangeLogger;
use App\Services\GeminiAuditionGenerator;
use App\Support\AuditionEmails;
use App\Support\AuditionForm;
use App\Support\AuditionNotice;
use App\Support\AuditionPageBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The director page's Audition and Registrations tabs: enter the audition
 * details (the page is built from them — directors never edit HTML), upload
 * scripts/sides, and see, email, export or remove registrations.
 *
 * Every route is behind director-show (a director-page token plus an active
 * grant for {show}), which supplies the Show. Responses are built
 * field-by-field and only ever cover that show's audition.
 *
 * The admin Auditions page reuses these methods (AdminAuditionManageController
 * overrides show() to take the show from the route instead).
 */
class DirectorAuditionController extends Controller
{
    /** Scripts/sides: what can be uploaded, and how big (KB). */
    public const FILE_TYPES = 'pdf,doc,docx';

    public const MAX_FILE_KB = 20480;

    /** The show this request is about. */
    protected function show(Request $request): Show
    {
        return $request->attributes->get('director_show');
    }

    protected function audition(Request $request): ?Audition
    {
        return Audition::where('show_id', $this->show($request)->id)->first();
    }

    /**
     * Everything the Audition tab needs.
     *
     * @return JsonResponse {audition: form|null, defaults, show, files, preview_url, page, build, ai_available, limits}
     */
    public function auditionForm(Request $request): JsonResponse
    {
        return response()->json($this->formPayload($request));
    }

    /**
     * Save the audition details and build its page: the plain page is saved
     * (live within the display dates) at once, then the AI restyle replaces
     * it in the background — poll buildStatus(). The director never sends
     * HTML, and registration is always on-site (registration_url cleared).
     *
     * @return JsonResponse the auditionForm() payload | {status: 'error', message}
     *
     * @source Database Models: Audition, AuditionSession, AuditionRole (create/update)
     */
    public function saveAudition(Request $request): JsonResponse
    {
        $show = $this->show($request);
        $input = collect($request->all())->except(['html', 'registration_url', 'id'])->all();
        $input['show_id'] = $show->id;

        $validator = AuditionForm::validator($input);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => $validator->errors()->first()]);
        }

        $data = $validator->validated() + ['registration_url' => null];

        try {
            $audition = AuditionForm::save($this->audition($request), $data);
            AuditionPageBuilder::buildAndSave($audition);
        } catch (\Throwable $e) {
            logger()->error('Director audition save failed', ['error' => $e->getMessage(), 'show_id' => $show->id]);

            return response()->json(['status' => 'error', 'message' => 'Unable to save the audition. Please try again.']);
        }

        return response()->json(['status' => 'success'] + $this->formPayload($request));
    }

    /**
     * The latest page build: {state: 'styling'|'styled'|'plain', message, …} or null.
     */
    public function buildStatus(Request $request): JsonResponse
    {
        $audition = $this->audition($request);

        return response()->json(['build' => $audition ? AuditionPageBuilder::status($audition->id) : null]);
    }

    /**
     * @return JsonResponse {files: [{id, name, size, url}]}
     */
    public function listFiles(Request $request): JsonResponse
    {
        $audition = $this->audition($request);

        return response()->json(['files' => $audition ? $this->files($audition) : []]);
    }

    /**
     * Upload a script/sides file (multipart field "file"). The audition must
     * be saved first.
     *
     * @return JsonResponse {status: 'success', files} | {status: 'error', message}
     *
     * @source Database Model: AuditionFile (creates)
     */
    public function uploadFile(Request $request): JsonResponse
    {
        $audition = $this->audition($request);

        if (! $audition) {
            return response()->json(['status' => 'error', 'message' => 'Save the audition details first, then add the scripts and sides.']);
        }

        $validator = validator($request->all(), [
            'file' => 'required|file|mimes:' . self::FILE_TYPES . '|max:' . self::MAX_FILE_KB,
        ], [
            'file.mimes' => 'Only PDF and Word files can be added.',
            'file.max' => 'That file is too big (20 MB at most).',
            'file.uploaded' => 'That file didn\'t upload — it may be too big (20 MB at most).',
            // A file over PHP's post_max_size arrives as no file at all.
            'file.required' => 'No file arrived — it may be too big (20 MB at most).',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => $validator->errors()->first()]);
        }

        /** @var UploadedFile $upload */
        $upload = $request->file('file');
        $extension = strtolower($upload->getClientOriginalExtension() ?: $upload->extension());
        $path = $upload->storeAs(AuditionFile::DIRECTORY . '/' . $audition->id, Str::uuid() . '.' . $extension, 'local');

        if (! $path) {
            return response()->json(['status' => 'error', 'message' => 'The file couldn\'t be saved. Please try again.']);
        }

        AuditionFile::create([
            'audition_id' => $audition->id,
            'original_name' => self::cleanFileName($upload->getClientOriginalName(), $extension),
            'path' => $path,
            'mime' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'sort_order' => (int) $audition->files()->max('sort_order') + 1,
        ]);

        return response()->json(['status' => 'success', 'files' => $this->files($audition)]);
    }

    /**
     * @source Database Model: AuditionFile (deletes row and stored file)
     */
    public function deleteFile(Request $request): JsonResponse
    {
        $audition = $this->audition($request);
        $file = $audition?->files()->find((int) $request->route('file'));

        if (! $file) {
            return response()->json(['status' => 'error', 'message' => 'File not found'], 404);
        }

        $file->delete();

        return response()->json(['status' => 'success', 'files' => $this->files($audition)]);
    }

    /**
     * @return JsonResponse {registrations: [{id, first_name, last_name, email, phone, registered_at, updated_at}]}
     *
     * @source Database Model: AuditionRegistration (reads)
     */
    public function registrations(Request $request): JsonResponse
    {
        $audition = $this->audition($request);

        return response()->json([
            'registrations' => $audition
                ? $audition->registrations()->get()->map(fn (AuditionRegistration $r) => self::registrationRow($r))->values()
                : [],
        ]);
    }

    /**
     * Remove a registration (soft delete; registering again restores it).
     *
     * @source Database Model: AuditionRegistration (soft-deletes)
     */
    public function deleteRegistration(Request $request): JsonResponse
    {
        $registration = $this->audition($request)?->registrations()->find((int) $request->route('registration'));

        if (! $registration) {
            return response()->json(['status' => 'error', 'message' => 'Registration not found'], 404);
        }

        $registration->delete();

        return response()->json(['status' => 'success']);
    }

    /**
     * The registrations as a spreadsheet (CSV, with a BOM so Excel reads
     * accents correctly; see csvText()/csvPhone() for formula safety).
     */
    public function registrationsCsv(Request $request): StreamedResponse
    {
        $show = $this->show($request);
        $audition = $this->audition($request);
        $rows = $audition ? $audition->registrations()->get() : collect();

        $filename = Str::slug($show->name) . '-audition-registrations-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            $put = fn (array $row) => fputcsv($out, $row, ',', '"', '');
            fwrite($out, "\xEF\xBB\xBF");
            $put(['First name', 'Last name', 'Email', 'WhatsApp / phone', 'Registered']);

            foreach ($rows as $r) {
                $put([
                    self::csvText($r->first_name),
                    self::csvText($r->last_name),
                    self::csvText($r->email),
                    self::csvPhone($r->phone),
                    $r->created_at?->timezone('America/Guayaquil')->format('Y-m-d H:i'),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Email one, some or all registrants: one email each ("Hello [first
     * name],"), Reply-To the director, not CC'd to the admin address.
     *
     * @return JsonResponse {status: 'success', sent, failed: [email]} | {status: 'error', message}
     */
    public function emailRegistrants(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'registration_ids' => 'required|array|min:1',
            'registration_ids.*' => 'integer',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:50000',
        ]);

        $body = EmailHtml::sanitize($validated['body']);

        if (! EmailHtml::hasText($body)) {
            return response()->json(['status' => 'error', 'message' => 'The message is empty.']);
        }

        $audition = $this->audition($request);

        if (! $audition) {
            return response()->json(['status' => 'error', 'message' => 'There are no registrations yet.']);
        }

        $audition->loadMissing('show');
        // Scoped to this audition, so a stray id can't email anyone else.
        $registrants = $audition->registrations()->whereIn('id', $validated['registration_ids'])->get();
        $director = $this->replyDirector($request, $audition);

        $sent = [];
        $failed = [];

        foreach ($registrants as $registrant) {
            try {
                PatronMail::to($registrant->email, ccAdmin: false)->send(new AuditionMessageMailer([
                    'subject' => $validated['subject'],
                    'body' => $body,
                    'name' => $registrant->first_name,
                    'show_name' => $audition->show->name,
                ] + $director));
                $sent[] = $registrant->email;
            } catch (\Throwable $e) {
                logger()->error('Audition registrant email failed', ['error' => $e->getMessage(), 'registration_id' => $registrant->id]);
                $failed[] = $registrant->email;
            }
        }

        ChangeLogger::record("Emailed audition registrants of {$audition->show->name}", [
            'subject' => $validated['subject'],
            'sent' => $sent,
            'failed' => $failed,
        ]);

        return response()->json(['status' => 'success', 'sent' => count($sent), 'failed' => $failed]);
    }

    /**
     * Who registrants' replies go to. On the director page that's the person
     * sending (they're on the production team); the admin version uses the
     * show's director.
     *
     * @return array{director_name: ?string, director_email: ?string}
     */
    protected function replyDirector(Request $request, Audition $audition): array
    {
        $user = $request->user();

        return filled($user?->email)
            ? ['director_name' => $user->name, 'director_email' => $user->email]
            : AuditionEmails::replyDirector($audition);
    }

    protected function formPayload(Request $request): array
    {
        $show = $this->show($request);
        $audition = Audition::with(['sessions', 'callbacks', 'roles', 'files'])->where('show_id', $show->id)->first();

        return [
            'audition' => $audition ? AuditionForm::present($audition) : null,
            'defaults' => AuditionNotice::defaults($show),
            'show' => [
                'id' => $show->id,
                'name' => $show->name,
                'writer' => $show->writer,
                'director' => $show->director,
                'info' => $show->info,
                'poster_url' => AuditionNotice::posterPath($show),
            ],
            'files' => $audition ? $this->files($audition) : [],
            'preview_url' => '/audition/preview/' . AuditionPreview::forShow($show->id)->uid,
            'page' => self::pageState($audition),
            'build' => $audition ? AuditionPageBuilder::status($audition->id) : null,
            'ai_available' => GeminiAuditionGenerator::configured(),
            'limits' => ['file_types' => self::FILE_TYPES, 'max_file_mb' => (int) (self::MAX_FILE_KB / 1024)],
        ];
    }

    protected function files(Audition $audition): array
    {
        return $audition->files()->get()
            ->map(fn (AuditionFile $f) => ['id' => $f->id] + $f->forPublic())
            ->values()
            ->all();
    }

    /**
     * none (not saved yet) | no_page (saved, no HTML) | scheduled | live | ended
     */
    protected static function pageState(?Audition $audition): array
    {
        if (! $audition) {
            return ['state' => 'none'];
        }

        $today = \App\Helpers\LocalTime::todayString();
        $state = match (true) {
            blank($audition->html) => 'no_page',
            $audition->display_date > $today => 'scheduled',
            $audition->end_display_date < $today => 'ended',
            default => 'live',
        };

        return [
            'state' => $state,
            'display_date' => $audition->display_date,
            'end_display_date' => $audition->end_display_date,
        ];
    }

    protected static function registrationRow(AuditionRegistration $r): array
    {
        return [
            'id' => $r->id,
            'first_name' => $r->first_name,
            'last_name' => $r->last_name,
            'email' => $r->email,
            'phone' => $r->phone,
            'registered_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Text typed by the public, made safe for spreadsheets: a value starting
     * with = + - @ would run as a formula, so it gets a leading apostrophe.
     */
    private static function csvText(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /**
     * A phone as ="…": Excel and Google Sheets show it as text, keeping a
     * leading + or 0 (099…) that they'd otherwise treat as a formula or drop.
     * Quotes inside are doubled, so the value can't break out of the string.
     */
    private static function csvPhone(?string $phone): string
    {
        return '="' . str_replace('"', '""', (string) $phone) . '"';
    }

    /** "Act 1 sides.pdf" — the uploaded name without any path, always with its extension. */
    private static function cleanFileName(string $name, string $extension): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', ' ', basename($name)));
        $name = Str::limit($name, 200, '');

        if ($name === '' || $name === '.' . $extension) {
            $name = 'Script.' . $extension;
        }

        return str_ends_with(strtolower($name), '.' . $extension) ? $name : $name . '.' . $extension;
    }
}
