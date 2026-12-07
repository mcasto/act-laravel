<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Helpers\LocalTime;
use App\Support\AuditionNotice;
use Illuminate\Support\Facades\Storage;

class Audition extends Model
{
    /** @use HasFactory<\Database\Factories\AuditionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'show_id',
        'display_date',
        'end_display_date',
        'what_to_expect',
        'location',
        'registration_url',
        'registration_note',
        'script_url',
        'rehearsal_start',
        'rehearsal_schedule',
        'contacts',
    ];

    protected $casts = [
        'rehearsal_start' => 'datetime:Y-m-d H:i:s',
        // Ordered [{name, title, phone, email}]; null = the show's director.
        'contacts' => 'array',
    ];

    protected $appends = ['html'];

    public function show()
    {
        return $this->belongsTo(Show::class);
    }

    /** Audition sessions (not callbacks), in date order. */
    public function sessions()
    {
        return $this->hasMany(AuditionSession::class)->where('is_callback', false)->orderBy('session');
    }

    /** Callback sessions, in date order. */
    public function callbacks()
    {
        return $this->hasMany(AuditionSession::class)->where('is_callback', true)->orderBy('session');
    }

    /** Roles, in the order entered. */
    public function roles()
    {
        return $this->hasMany(AuditionRole::class)->orderBy('sort_order')->orderBy('id');
    }

    /** On-site audition registrations (current ones; removed ones are soft-deleted). */
    public function registrations()
    {
        return $this->hasMany(AuditionRegistration::class)->orderBy('created_at');
    }

    /** Scripts/sides, in the order uploaded. */
    public function files()
    {
        return $this->hasMany(AuditionFile::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Within its display dates, i.e. the public page is live and takes registrations. */
    public function isLive(): bool
    {
        $today = LocalTime::todayString();

        return $this->display_date <= $today && $this->end_display_date >= $today;
    }

    /**
     * Who "the director" is for this audition's emails (new registrations,
     * the Contact the director form): the audition's contacts that have an
     * email — its saved list, else the show's Director grant users — or the
     * admin address when none has one.
     *
     * @return array<int, array{email: string, name: ?string}>
     */
    public function directorRecipients(): array
    {
        $contacts = $this->contacts
            ?? ($this->show ? AuditionNotice::defaultContacts($this->show) : []);

        $recipients = collect($contacts)
            ->filter(fn ($c) => filter_var(trim((string) ($c['email'] ?? '')), FILTER_VALIDATE_EMAIL))
            ->map(fn ($c) => ['email' => trim($c['email']), 'name' => trim((string) ($c['name'] ?? '')) ?: null])
            ->unique(fn ($c) => strtolower($c['email']))
            ->values()
            ->all();

        return $recipients ?: [[
            'email' => config('mail.admin_to.address'),
            'name' => config('mail.admin_to.name'),
        ]];
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        // Create HTML file when model is created
        static::created(function ($model) {
            if (isset($model->attributes['html'])) {
                $model->saveHtmlToFile($model->attributes['html']);
            }
        });

        // Update HTML file when model is updated
        static::updated(function ($model) {
            if (isset($model->attributes['html'])) {
                $model->saveHtmlToFile($model->attributes['html']);
            }
        });

        // Soft deletes don't trigger the DB's ON DELETE CASCADE, so cascade
        // to sessions and roles here.
        static::deleting(function ($model) {
            AuditionSession::where('audition_id', $model->id)->get()->each->delete();
            AuditionRole::where('audition_id', $model->id)->get()->each->delete();
        });

        // Delete HTML file when model is deleted
        static::deleted(function ($model) {
            $model->deleteHtmlFile();
        });
    }

    /**
     * Save HTML content to file.
     *
     * @param string|null $htmlContent
     * @return bool
     */
    public function saveHtmlToFile($htmlContent = null)
    {
        if (!$this->id) {
            return false;
        }

        $filePath = "audition-html/{$this->id}.html";

        if ($htmlContent !== null) {
            $this->attributes['html'] = self::normalizeWhitespace($htmlContent);
        }

        if (isset($this->attributes['html']) && !empty($this->attributes['html'])) {
            return Storage::disk('local')->put($filePath, $this->attributes['html']);
        } else {
            // Delete file if content is empty
            if (Storage::disk('local')->exists($filePath)) {
                return Storage::disk('local')->delete($filePath);
            }
            return true;
        }
    }

    /**
     * Delete the HTML file.
     */
    public function deleteHtmlFile()
    {
        $filePath = "audition-html/{$this->id}.html";
        if (Storage::disk('local')->exists($filePath)) {
            return Storage::disk('local')->delete($filePath);
        }
        return true;
    }

    /**
     * Get the HTML attribute from file.
     *
     * @return string|null
     */
    public function getHtmlAttribute()
    {
        $filePath = "audition-html/{$this->id}.html";

        if (Storage::disk('local')->exists($filePath)) {
            // Also normalized on read so notices saved before the fix work too.
            return self::normalizeWhitespace(Storage::disk('local')->get($filePath));
        }

        return null;
    }

    /**
     * Undo the non-breaking spaces q-editor's source view ("< >") inserts
     * when indented HTML is pasted into it: the contenteditable keeps runs of
     * spaces visible by turning them into alternating U+00A0 / space.
     *
     * - Inside <style> blocks every U+00A0 (or &nbsp;) becomes a plain space.
     *   CSS doesn't treat U+00A0 as whitespace, so "\u00a0 color: red;" is an
     *   invalid declaration and gets dropped — which silently strips most of
     *   a pasted stylesheet.
     * - Between tags, a run made only of whitespace/U+00A0 (pasted
     *   indentation) becomes plain whitespace, so it stops rendering as stray
     *   spaces.
     *
     * Non-breaking spaces inside real text (e.g. "10&nbsp;AM") are kept.
     * This only touches whitespace; nothing else in the HTML changes.
     */
    public static function normalizeWhitespace(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        $nbsp = "\u{00A0}";

        $html = preg_replace_callback(
            '#(<style\b[^>]*>)(.*?)(</style>)#is',
            fn ($m) => $m[1] . str_replace([$nbsp, '&nbsp;', '&#160;', '&#xa0;', '&#xA0;'], ' ', $m[2]) . $m[3],
            $html
        );

        return preg_replace_callback(
            '#>((?:\s|\x{00A0}|&nbsp;)+)<#u',
            fn ($m) => '>' . str_replace([$nbsp, '&nbsp;'], ' ', $m[1]) . '<',
            $html
        );
    }

    /**
     * Set the HTML attribute (doesn't save to database, only to file via events).
     *
     * @param  string  $value
     * @return void
     */
    public function setHtmlAttribute($value)
    {
        $this->attributes['html'] = $value;
    }

    /**
     * Create or update audition with HTML content.
     *
     * @param array $attributes
     * @return static
     */
    public static function createWithHtml(array $attributes)
    {
        $htmlContent = $attributes['html'] ?? null;
        unset($attributes['html']);

        $model = static::create($attributes);

        if ($htmlContent !== null) {
            $model->saveHtmlToFile($htmlContent);
        }

        return $model;
    }

    /**
     * Update audition with HTML content.
     *
     * @param array $attributes
     * @return bool
     */
    public function updateWithHtml(array $attributes)
    {
        $htmlContent = $attributes['html'] ?? null;
        unset($attributes['html']);

        $result = $this->update($attributes);

        if ($htmlContent !== null) {
            $this->saveHtmlToFile($htmlContent);
        }

        return $result;
    }
}
