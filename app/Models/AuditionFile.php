<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A script/sides file for an audition. The file lives on the private
 * ('local') disk under audition-files/ and is downloaded through
 * /api/audition-files/{token}; deleting the row deletes the file.
 */
class AuditionFile extends Model
{
    public const DIRECTORY = 'audition-files';

    protected $fillable = [
        'audition_id',
        'original_name',
        'path',
        'mime',
        'size',
        'sort_order',
    ];

    protected $hidden = ['path'];

    protected $casts = [
        'size' => 'integer',
        'sort_order' => 'integer',
    ];

    protected static function booted()
    {
        static::creating(function (AuditionFile $file) {
            $file->token ??= (string) Str::uuid();
        });

        static::deleted(function (AuditionFile $file) {
            Storage::disk('local')->delete($file->path);
        });
    }

    public function audition()
    {
        return $this->belongsTo(Audition::class);
    }

    /** Relative, like the rest of the site's links. */
    public function downloadPath(): string
    {
        return '/api/audition-files/' . $this->token;
    }

    /** Absolute, for emails. */
    public function downloadUrl(): string
    {
        return url($this->downloadPath());
    }

    /** {name, size, url} — what the public audition page lists. */
    public function forPublic(): array
    {
        return [
            'name' => $this->original_name,
            'size' => $this->size,
            'url' => $this->downloadPath(),
        ];
    }
}
