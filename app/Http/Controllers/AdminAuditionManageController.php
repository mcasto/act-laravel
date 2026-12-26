<?php

namespace App\Http\Controllers;

use App\Models\Audition;
use App\Models\Show;
use App\Support\AuditionEmails;
use Illuminate\Http\Request;

/**
 * The admin Auditions page's scripts/sides and registrations — the same
 * endpoints as the director page's (DirectorAuditionController), gated by
 * permission:auditions instead (read-only admins can list and export; only
 * full access can upload, remove or email). The show comes from the route.
 */
class AdminAuditionManageController extends DirectorAuditionController
{
    protected function show(Request $request): Show
    {
        return Show::findOrFail((int) $request->route('show'));
    }

    /** An admin's emails to registrants reply to the show's director, not the admin. */
    protected function replyDirector(Request $request, Audition $audition): array
    {
        return AuditionEmails::replyDirector($audition);
    }
}
