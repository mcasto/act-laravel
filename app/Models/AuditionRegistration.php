<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Someone who registered to audition on the audition page. One per email
 * per audition (unique index): registering again updates the row, and
 * restores it if the director had removed it. Removing only soft-deletes.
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

    public function audition()
    {
        return $this->belongsTo(Audition::class);
    }

    public function getNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
