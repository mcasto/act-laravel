<?php

namespace App\Support;

use App\Models\Audition;
use App\Models\AuditionRole;
use App\Models\AuditionSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The structured audition form's server side, shared by the admin Auditions
 * page (AuditionController) and the director page (DirectorAuditionController):
 * validation, saving the audition with its sessions/callbacks/roles, and the
 * shape the form edits.
 */
class AuditionForm
{
    /** A validator for the form's input, with readable field names. */
    public static function validator(array $input, array $extraRules = []): \Illuminate\Validation\Validator
    {
        return Validator::make($input, self::rules() + $extraRules, [], self::attributeNames());
    }

    /**
     * Create ($audition null) or update an audition from validated data, with
     * its sessions, callbacks and roles, in one transaction. HTML is saved only
     * when $data has a non-null 'html'.
     */
    public static function save(?Audition $audition, array $data): Audition
    {
        return DB::transaction(function () use ($audition, $data) {
            if ($audition) {
                $audition->updateWithHtml(self::auditionAttributes($data));
            } else {
                $audition = Audition::createWithHtml(self::auditionAttributes($data));
            }

            self::syncChildren($audition, $data);

            return $audition->fresh(['sessions', 'callbacks', 'roles']);
        });
    }

    /** Validation shared by the admin's store/update/generate-html and the director's save. */
    public static function rules(): array
    {
        return [
            'show_id' => 'required|integer|exists:shows,id',
            'display_date' => 'required|date',
            'end_display_date' => 'required|date|after_or_equal:display_date',
            'html' => 'nullable|string',
            'what_to_expect' => 'nullable|string',
            'location' => 'nullable|string|max:2000',
            'registration_url' => 'nullable|url|max:500',
            'registration_note' => 'nullable|string|max:500',
            'script_url' => 'nullable|url|max:500',
            'rehearsal_start' => 'nullable|date',
            'rehearsal_schedule' => 'nullable|string',
            'contacts' => 'nullable|array',
            'contacts.*.name' => 'nullable|string|max:255',
            'contacts.*.title' => 'nullable|string|max:255',
            'contacts.*.phone' => 'nullable|string|max:255',
            'contacts.*.email' => 'nullable|email|max:255',
            'sessions' => 'nullable|array',
            'sessions.*.id' => 'nullable|integer',
            'sessions.*.date' => 'required|date_format:Y-m-d',
            'sessions.*.start_time' => 'required|date_format:H:i:s',
            'sessions.*.end_time' => 'nullable|date_format:H:i:s|after:sessions.*.start_time',
            'sessions.*.note' => 'nullable|string|max:500',
            'callbacks' => 'nullable|array',
            'callbacks.*.id' => 'nullable|integer',
            'callbacks.*.date' => 'required|date_format:Y-m-d',
            'callbacks.*.start_time' => 'required|date_format:H:i:s',
            'callbacks.*.end_time' => 'nullable|date_format:H:i:s|after:callbacks.*.start_time',
            'callbacks.*.note' => 'nullable|string|max:500',
            'roles' => 'nullable|array',
            'roles.*.id' => 'nullable|integer',
            'roles.*.name' => 'required|string|max:255',
            'roles.*.gender_age' => 'nullable|string|max:255',
            'roles.*.notes' => 'nullable|string',
        ];
    }

    /** Readable field names for validation messages ("audition end time", not "sessions.0.end_time"). */
    public static function attributeNames(): array
    {
        return [
            'sessions.*.date' => 'audition date',
            'sessions.*.start_time' => 'audition start time',
            'sessions.*.end_time' => 'audition end time',
            'callbacks.*.date' => 'callback date',
            'callbacks.*.start_time' => 'callback start time',
            'callbacks.*.end_time' => 'callback end time',
            'roles.*.name' => 'role name',
            'contacts.*.email' => 'contact email',
            'end_display_date' => 'end display date',
            'registration_url' => 'registration form URL',
            'script_url' => 'script/excerpts URL',
        ];
    }

    /**
     * The auditions-table columns from validated input. A location or
     * registration note equal to the default is stored as null ("use the
     * default"), so it follows the default if that ever changes.
     */
    private static function auditionAttributes(array $data): array
    {
        $attrs = collect($data)->only([
            'show_id', 'display_date', 'end_display_date', 'html', 'what_to_expect',
            'location', 'registration_url', 'registration_note', 'script_url',
            'rehearsal_start', 'rehearsal_schedule', 'contacts',
        ])->all();

        foreach (['location' => 'act.address', 'registration_note' => 'act.audition_registration_note'] as $field => $key) {
            if (array_key_exists($field, $attrs) && self::sameText($attrs[$field], config($key))) {
                $attrs[$field] = null;
            }
        }

        return $attrs;
    }

    private static function sameText(?string $a, ?string $b): bool
    {
        $norm = fn ($s) => preg_replace('/\s+/', ' ', trim((string) $s));

        return $norm($a) === '' || $norm($a) === $norm($b);
    }

    /** Upsert sessions, callbacks and roles by id; rows no longer listed are deleted. */
    private static function syncChildren(Audition $audition, array $data): void
    {
        $keepSessions = [];

        foreach (['sessions' => false, 'callbacks' => true] as $key => $isCallback) {
            foreach ($data[$key] ?? [] as $row) {
                $attrs = [
                    'session' => $row['date'] . ' ' . $row['start_time'],
                    'end_time' => $row['end_time'] ?? null,
                    'note' => $row['note'] ?? null,
                    'is_callback' => $isCallback,
                ];

                $session = !empty($row['id'])
                    ? AuditionSession::where('audition_id', $audition->id)->find($row['id'])
                    : null;

                $session
                    ? $session->update($attrs)
                    : $session = AuditionSession::create($attrs + ['audition_id' => $audition->id]);

                $keepSessions[] = $session->id;
            }
        }

        AuditionSession::where('audition_id', $audition->id)
            ->whereNotIn('id', $keepSessions)
            ->get()->each->delete();

        $keepRoles = [];

        foreach (array_values($data['roles'] ?? []) as $i => $row) {
            $attrs = [
                'name' => $row['name'],
                'gender_age' => $row['gender_age'] ?? null,
                'notes' => $row['notes'] ?? null,
                'sort_order' => $i,
            ];

            $role = !empty($row['id'])
                ? AuditionRole::where('audition_id', $audition->id)->find($row['id'])
                : null;

            $role
                ? $role->update($attrs)
                : $role = AuditionRole::create($attrs + ['audition_id' => $audition->id]);

            $keepRoles[] = $role->id;
        }

        AuditionRole::where('audition_id', $audition->id)
            ->whereNotIn('id', $keepRoles)
            ->get()->each->delete();
    }

    /**
     * The audition as the form edits it (sessions split into date + times).
     * Also valid input for AuditionNotice::data(), so a saved audition can be
     * rebuilt into its page.
     */
    public static function present(Audition $audition): array
    {
        $session = fn (AuditionSession $s) => [
            'id' => $s->id,
            'date' => $s->session->format('Y-m-d'),
            'start_time' => $s->session->format('H:i:s'),
            'end_time' => $s->end_time,
            'note' => $s->note,
        ];

        return [
            ...$audition->only([
                'id', 'show_id', 'display_date', 'end_display_date', 'html', 'what_to_expect',
                'location', 'registration_url', 'registration_note', 'script_url',
                'rehearsal_schedule', 'contacts',
            ]),
            'rehearsal_start' => $audition->rehearsal_start?->format('Y-m-d H:i:s'),
            'sessions' => $audition->sessions->map($session)->values()->all(),
            'callbacks' => $audition->callbacks->map($session)->values()->all(),
            'roles' => $audition->roles->map(fn (AuditionRole $r) => $r->only(['id', 'name', 'gender_age', 'notes']))->values()->all(),
        ];
    }
}
