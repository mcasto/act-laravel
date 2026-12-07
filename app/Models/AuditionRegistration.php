<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Someone who registered to audition on the audition page. One per email
 * per audition (unique index): registering again updates the row, and
 * restores it if the director had removed it. Removing only soft-deletes.
 *
 * token is the registrant's own key (kept in their browser) for seeing the
 * scripts/sides links again; never shown to directors or admins.
 */
class AuditionRegistration extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'audition_id',
        'first_name',
        'last_name',
        'email',
        'phone',
    ];

    protected $hidden = ['token'];

    protected static function booted()
    {
        static::creating(function (AuditionRegistration $registration) {
            $registration->token ??= (string) Str::uuid();
        });
    }

    public function audition()
    {
        return $this->belongsTo(Audition::class);
    }

    public function getNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
