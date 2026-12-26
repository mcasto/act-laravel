<?php

use App\Http\Controllers\AngelController;
use App\Http\Controllers\AngelLevelController;
use App\Http\Controllers\AnnouncementBannerController;
use App\Http\Controllers\AdminAuditionManageController;
use App\Http\Controllers\AuditionController;
use App\Http\Controllers\AuditionRegistrationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChangeLogController;
use App\Http\Controllers\MailLogController;
use App\Http\Controllers\CompTixController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CourseSessionController;
use App\Http\Controllers\DirectorAuditionController;
use App\Http\Controllers\DirectorController;
use App\Http\Controllers\DirectorEmailLoginController;
use App\Http\Controllers\DirectorLinkLoginController;
use App\Http\Controllers\FixrWebhooksController;
use App\Http\Controllers\FlexLinkController;
use App\Http\Controllers\FlexPurchaseController;
use App\Http\Controllers\FlexRedemptionController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\MessageUsController;
use App\Http\Controllers\PatronController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\ProjectCharterController;
use App\Http\Controllers\ShowAccessGrantController;
use App\Http\Controllers\ShowPaymentRateController;
use App\Http\Controllers\BoardReportController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\ShowController;
use App\Http\Controllers\SiteConfigController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\SnippetController;
use App\Http\Controllers\SoldOutNotificationRecipientController;
use App\Http\Controllers\StandardButtonsController;
use App\Http\Controllers\SupportUsController;
use App\Http\Controllers\TicketSaleController;
use App\Http\Controllers\TicketSaleExportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VolunteerController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Auth Routes
 */
Route::get('/login', function () {
    return response()->json(['status' => 'need-sign-in']);
})->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('sign-in');
Route::get('/refresh-permissions', [AuthController::class, 'refreshPermissions'])
    ->middleware(['auth:sanctum', 'admin-token'])
    ->name('refresh-permissions');

// Protected route (requires auth)
Route::middleware(['auth:sanctum', 'admin-token'])->get('/user', [AuthController::class, 'getUser']);
Route::middleware(['auth:sanctum', 'admin-token'])->put('/user/preferences', [AuthController::class, 'updatePreferences']);
Route::middleware(['auth:sanctum', 'admin-token'])->post('/logout', [AuthController::class, 'logout']);

/**
 * Fixr Webhook Handler
 */
Route::post('/fixr-webhooks', [FixrWebhooksController::class, 'create']);

/**
 * Announcement Banner
 */
Route::get('/announcement-banner', [AnnouncementBannerController::class, 'show']);
Route::put('/announcement-banner', [AnnouncementBannerController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:announcement-banner']);

/**
 * Show-related Routes
 */
Route::middleware(['auth:sanctum', 'permission:shows,auditions,volunteer-needs'])->get('all-shows', [ShowController::class, 'index']);
Route::get('shows/{id}', [ShowController::class, 'show']);
Route::get('shows/slug/{slug}', [ShowController::class, 'bySlug']);
Route::get('season-shows', [ShowController::class, 'seasonShows']);
Route::get('home-shows', [ShowController::class, 'homeShows']);
Route::get('shows/flex/{uid}', [FlexLinkController::class, 'showByUid']);
Route::middleware(['auth:sanctum', 'permission:shows'])->get('admin/flex-link/{showId}', [FlexLinkController::class, 'getOrCreate']);

// Protected routes (requires auth)
Route::middleware(['auth:sanctum', 'permission:shows'])->post('/create-show', [ShowController::class, 'create']);
Route::middleware(['auth:sanctum', 'permission:shows'])->post('/update-show', [ShowController::class, 'update']);
Route::middleware(['auth:sanctum', 'permission:shows,auditions,volunteer-needs'])->get('show/{id}', [ShowController::class, 'show']);
Route::middleware(['auth:sanctum', 'permission:shows'])->delete('shows/{id}', [ShowController::class, 'destroy']);
Route::middleware(['auth:sanctum', 'permission:shows'])->get('new-show-template', [ShowController::class, 'newShow']);
Route::middleware(['auth:sanctum', 'permission:shows'])->put('update-tentative/{id}', [ShowController::class, 'updateTentative']);

// A show's own revenue multipliers — see ShowPaymentRateController
Route::middleware(['auth:sanctum', 'permission:shows'])->prefix('shows/{showId}/payment-rates')->group(function () {
    Route::get('/', [ShowPaymentRateController::class, 'index']);
    Route::put('/{methodId}', [ShowPaymentRateController::class, 'update']);
});

// Production-team access (director page) — see ShowAccessGrantController
Route::middleware(['auth:sanctum', 'permission:shows'])->prefix('shows/{showId}/access-grants')->group(function () {
    Route::get('/', [ShowAccessGrantController::class, 'index']);
    Route::post('/', [ShowAccessGrantController::class, 'store']);
    Route::put('/{grantId}', [ShowAccessGrantController::class, 'update']);
    Route::delete('/{grantId}', [ShowAccessGrantController::class, 'destroy']);
    Route::post('/{grantId}/send-link', [ShowAccessGrantController::class, 'sendLink']);
});

/**
 * Serves a storage file with long-lived cache headers (etag derived from
 * mtime+size, so it changes whenever the file is overwritten/re-optimized).
 */
$cacheableFile = function (string $path): BinaryFileResponse {
    return Response::file($path)->setCache([
        'public'        => true,
        'max_age'       => 604800,
        'etag'          => md5(filemtime($path) . filesize($path)),
        'last_modified' => new \DateTime('@' . filemtime($path)),
    ]);
};

/**
 * Fixr Icon
 */
Route::get('/storage/fixr-icon', function () use ($cacheableFile) {
    return $cacheableFile(storage_path("app/public/fixr.png"));
});

/**
 * Flex Image
 */
Route::get('/storage/flex-image', function () use ($cacheableFile) {
    return $cacheableFile(storage_path("app/public/flex-image.jpg"));
});

/**
 * Image-related Routes
 */
Route::get('/storage/{path}/{filename}', function ($path, $filename) use ($cacheableFile): BinaryFileResponse {
    $path = storage_path("app/public/{$path}/{$filename}");

    // The fallback logo is served at the missing file's own URL, so it must
    // never be cached — otherwise the browser keeps showing the logo for
    // that URL even after the real file is uploaded.
    if (! file_exists($path)) {
        return Response::file(storage_path('app/private/logo.png'), [
            'Cache-Control' => 'no-store',
        ]);
    }

    return $cacheableFile($path);
});

Route::get('/storage/sides/{filename}', function ($filename): BinaryFileResponse | JsonResponse {
    $path = storage_path("app/public/sides/{$filename}");

    if (! file_exists($path)) {
        return response()->json([
            'error' => 'Invalid file request',
        ]);
    }

    return response()->download($path);
});

// Protected route (requires auth)
Route::middleware(['auth:sanctum', 'permission:shows'])->post('/update-image', [ImageController::class, 'update']);

/**
 * Performance-related Routes
 */
Route::middleware(['auth:sanctum', 'permission:shows'])->post('/upsert-performances', [PerformanceController::class, 'upsert']);

Route::middleware(['auth:sanctum', 'permission:shows'])->post('/performances/sold-out-notifications', [PerformanceController::class, 'sendSoldOutNotifications']);

/**
 * Sold Out Notification Recipients
 */
Route::middleware(['auth:sanctum', 'permission:sold-out-notifications'])->get('/sold-out-notification-recipients', [SoldOutNotificationRecipientController::class, 'index']);
Route::middleware(['auth:sanctum', 'permission:sold-out-notifications'])->get('/sold-out-notification-recipients/current-director', [SoldOutNotificationRecipientController::class, 'currentDirector']);
Route::middleware(['auth:sanctum', 'permission:sold-out-notifications'])->post('/sold-out-notification-recipients', [SoldOutNotificationRecipientController::class, 'store']);
Route::middleware(['auth:sanctum', 'permission:sold-out-notifications'])->put('/sold-out-notification-recipients/{id}', [SoldOutNotificationRecipientController::class, 'update']);
Route::middleware(['auth:sanctum', 'permission:sold-out-notifications'])->delete('/sold-out-notification-recipients/{id}', [SoldOutNotificationRecipientController::class, 'destroy']);

/**
 * Site Config
 */
Route::get('/site-config', [SiteConfigController::class, 'show']);
Route::middleware(['auth:sanctum', 'permission:site-config'])->put('/site-config', [SiteConfigController::class, 'update']);
Route::middleware(['auth:sanctum', 'permission:site-config'])->get('/site-config/content', [SiteConfigController::class, 'content']);
Route::middleware(['auth:sanctum', 'permission:site-config'])->put('/site-config/support', [SiteConfigController::class, 'updateSupport']);
Route::middleware(['auth:sanctum', 'permission:site-config'])->put('/site-config/season', [SiteConfigController::class, 'updateSeason']);
Route::middleware(['auth:sanctum', 'admin-token'])->get('/active-season', [SiteConfigController::class, 'activeSeason']);
Route::middleware(['auth:sanctum', 'permission:site-config'])->put('/site-config/angels', [SiteConfigController::class, 'updateAngels']);

/**
 * User Routes
 */
Route::middleware(['auth:sanctum', 'admin-token'])->get('/get-users', [UserController::class, 'index']);
Route::middleware(['auth:sanctum', 'admin-token'])->put('/users/{id}', [UserController::class, 'update']);
Route::middleware(['auth:sanctum', 'admin-token'])->put('/change-password/{id}', [UserController::class, 'changePassword']);
Route::middleware(['auth:sanctum', 'admin-token'])->post('/create-user', [UserController::class, 'store']);
Route::middleware(['auth:sanctum', 'admin-token'])->delete('/users/{id}', [UserController::class, 'destroy']);
Route::middleware(['auth:sanctum', 'admin-token'])->put('/users/{id}/permissions', [UserController::class, 'updatePermissions']);

/**
 * Director page (/director): signed-in devices (admin side, gated in
 * UserController by hasFullUsersAccess()), and signing in with the link an
 * admin emails from Production Team Access / signing out.
 */
Route::middleware(['auth:sanctum', 'admin-token'])->get('/users/{id}/app-devices', [UserController::class, 'appDevices']);
Route::middleware(['auth:sanctum', 'admin-token'])->delete('/users/{id}/app-devices/{tokenId}', [UserController::class, 'revokeAppDevice']);
Route::middleware('throttle:20,1,link-login')->post('/app/link-login', [DirectorLinkLoginController::class, 'signIn']);
Route::middleware('auth:sanctum')->post('/app/unpair', [DirectorLinkLoginController::class, 'signOut']);

// Director page email sign-in (no codes to type) — see DirectorEmailLoginController
// Each throttle has its own prefix: without one, every plain throttle:N
// shares a single per-IP counter, so the waiting screen's claim polling
// would use up the request limit.
Route::middleware('throttle:5,1,email-login-start')->post('/app/email-login', [DirectorEmailLoginController::class, 'start']);
Route::middleware('throttle:30,1,email-login-link')->get('/app/email-login/link/{token}', [DirectorEmailLoginController::class, 'linkInfo']);
Route::middleware('throttle:10,1,email-login-approve')->post('/app/email-login/link/{token}/approve', [DirectorEmailLoginController::class, 'approve']);
Route::middleware('throttle:60,1,email-login-claim')->post('/app/email-login/claim', [DirectorEmailLoginController::class, 'claim']);

/**
 * Director API — director-page tokens only. /director/shows lists
 * the caller's active grants; per-show routes need an active grant for
 * {show} (EnsureDirectorShowAccess).
 */
Route::middleware('auth:sanctum')->get('/director/shows', [DirectorController::class, 'shows']);
Route::middleware(['auth:sanctum', 'director-show'])->prefix('/director/shows/{show}')->group(function () {
    Route::get('/sales', [DirectorController::class, 'sales']);

    // Audition + registrations tabs — see DirectorAuditionController
    Route::get('/audition', [DirectorAuditionController::class, 'auditionForm']);
    Route::put('/audition', [DirectorAuditionController::class, 'saveAudition']);
    Route::get('/audition/build-status', [DirectorAuditionController::class, 'buildStatus']);
    Route::get('/audition/files', [DirectorAuditionController::class, 'listFiles']);
    Route::post('/audition/files', [DirectorAuditionController::class, 'uploadFile']);
    Route::delete('/audition/files/{file}', [DirectorAuditionController::class, 'deleteFile']);
    Route::get('/registrations', [DirectorAuditionController::class, 'registrations']);
    Route::get('/registrations/csv', [DirectorAuditionController::class, 'registrationsCsv']);
    Route::post('/registrations/email', [DirectorAuditionController::class, 'emailRegistrants']);
    Route::delete('/registrations/{registration}', [DirectorAuditionController::class, 'deleteRegistration']);
});

/**
 * Change Log Routes
 */
Route::middleware(['auth:sanctum', 'permission:changelog'])->get('/change-logs', [ChangeLogController::class, 'index']);
Route::middleware(['auth:sanctum', 'permission:mail-log'])->get('/mail-logs', [MailLogController::class, 'index']);

/**
 * Snippet Routes
 */
Route::get('/get-snippet/{slug}', [SnippetController::class, 'show']);

/**
 * Course Routes
 */
Route::get('/open-courses', [CourseController::class, 'openEnrollment']);
Route::get('/course-preview', [CourseController::class, 'previewEnrollment']);
Route::get('/course-details/{slug}', [CourseController::class, 'courseDetails']);
Route::post('/course-contact', [CourseController::class, 'courseContact']);

/**
 * Protected Course Routes
 */
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->get('/admin/courses', [CourseController::class, 'index']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->get('admin/courses/{id}', [CourseController::class, 'show']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->post('/admin/courses/poster/{id}', [CourseController::class, 'uploadPoster']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->post('/admin/courses/instructor/{id}', [CourseController::class, 'uploadInstructorPhoto']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->post('/admin/courses', [CourseController::class, 'store']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->put('/admin/courses/{id}', [CourseController::class, 'update']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->delete('/admin/courses/{id}', [CourseController::class, 'destroy']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->post('/upsert-course-sessions', [CourseSessionController::class, 'upsert']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->put('/admin/course-contacts/{id}/confirmed', [CourseController::class, 'updateConfirmed']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->post('/admin/courses/{id}/contacts', [CourseController::class, 'adminStoreContact']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->put('/admin/course-contacts/{id}', [CourseController::class, 'adminUpdateContact']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->delete('/admin/course-contacts/{id}', [CourseController::class, 'adminDestroyContact']);
Route::middleware(['auth:sanctum', 'permission:classes'])
    ->post('/admin/courses/{id}/email', [CourseController::class, 'sendEnrolleeEmail']);

/**
 * Gallery Routes
 */
Route::get('/gallery', [GalleryController::class, 'index']);
Route::post('/gallery', [GalleryController::class, 'store'])
    ->middleware(['auth:sanctum', 'permission:shows']);
Route::delete('/gallery/{id}', [GalleryController::class, 'delete'])
    ->middleware(['auth:sanctum', 'permission:shows']);
Route::put('/gallery', [GalleryController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:shows']);


/**
 * Contact Routes
 */
Route::post('/create-contact', [ContactController::class, 'store']);
Route::post('/message-us', [MessageUsController::class, 'store']);

/**
 * Audition Routes
 */
Route::get('/current-audition', [AuditionController::class, 'current']);
Route::get('/audition-preview/{uid}', [AuditionController::class, 'preview']);
Route::get('/audition/{id}', [AuditionController::class, 'show'])
    ->middleware(['auth:sanctum', 'permission:auditions']);
Route::post('/audition', [AuditionController::class, 'store'])
    ->middleware(['auth:sanctum', 'permission:auditions']);
Route::put('/audition/{id}', [AuditionController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:auditions']);
Route::post('/audition/generate-html', [AuditionController::class, 'generateHtml'])
    ->middleware(['auth:sanctum', 'permission:auditions']);
Route::get('/audition/generate-html/{token}', [AuditionController::class, 'generationStatus'])
    ->middleware(['auth:sanctum', 'permission:auditions']);

// Admin Auditions page: scripts/sides + registrations — see AdminAuditionManageController
Route::middleware(['auth:sanctum', 'permission:auditions'])->prefix('/admin/auditions/{show}')->whereNumber('show')->group(function () {
    Route::get('/audition/files', [AdminAuditionManageController::class, 'listFiles']);
    Route::post('/audition/files', [AdminAuditionManageController::class, 'uploadFile']);
    Route::delete('/audition/files/{file}', [AdminAuditionManageController::class, 'deleteFile']);
    Route::get('/registrations', [AdminAuditionManageController::class, 'registrations']);
    Route::get('/registrations/csv', [AdminAuditionManageController::class, 'registrationsCsv']);
    Route::post('/registrations/email', [AdminAuditionManageController::class, 'emailRegistrants']);
    Route::delete('/registrations/{registration}', [AdminAuditionManageController::class, 'deleteRegistration']);
});

// On-site audition registration (public) — see AuditionRegistrationController
Route::middleware('throttle:10,1,audition-register')->post('/auditions/{audition}/register', [AuditionRegistrationController::class, 'register']);
Route::middleware('throttle:5,1,audition-contact')->post('/auditions/{audition}/contact-director', [AuditionRegistrationController::class, 'contactDirector']);
Route::get('/audition-files/{token}', [AuditionRegistrationController::class, 'downloadFile']);

/**
 * Volunteer Routes
 *
 * Admin CRUD for volunteers (index/store/update/destroy) was removed —
 * unused, no live admin page (AdminVolunteers.vue/AdminEditVolunteer.vue
 * were already commented out of the router). Only the public
 * contact-form submission stays. Re-add when that admin section actually
 * gets built.
 */
Route::get('/skills', [SkillController::class, 'list']);
Route::post('/volunteer-contact', [VolunteerController::class, 'contactCreate']);

/**
 * Flex Purchase
 */
Route::get('/flex-purchase-config', [FlexPurchaseController::class, 'show']);
Route::put('/flex-purchase-config', [FlexPurchaseController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:flex-purchase-config']);
Route::post('/flex-purchase-config/image', [FlexPurchaseController::class, 'image'])
    ->middleware(['auth:sanctum', 'permission:flex-purchase-config']);
Route::post('/flex-purchase', [FlexPurchaseController::class, 'store']);

/**
 * Contact Routes
 */
Route::get('/contacts', [ContactController::class, 'index'])
    ->middleware(['auth:sanctum', 'permission:contacts']);
Route::delete('/contacts/{id}', [ContactController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'permission:contacts']);

Route::get('/message-us', [MessageUsController::class, 'index'])
    ->middleware(['auth:sanctum', 'permission:quick-messages']);
Route::delete('/message-us/{id}', [MessageUsController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'permission:quick-messages']);

/**
 * Standard Button Routes — the patron purchase options, managed on the
 * admin Payment Methods page.
 */
Route::middleware(['auth:sanctum', 'permission:payment-methods'])->group(function () {
    Route::get('/standard-buttons', [StandardButtonsController::class, 'index']);
    Route::put('/standard-buttons/{id}', [StandardButtonsController::class, 'update']);
    Route::put('/standard-buttons/{id}/display', [StandardButtonsController::class, 'updateDisplay']);
});

/**
 * Angel Routes - Add these to your existing api.php
 */

// Public routes
Route::get('/angels', [AngelLevelController::class, 'index']);
Route::post('/angel-donation', [AngelController::class, 'donate']);

// Protected routes (requires auth)
Route::middleware(['auth:sanctum', 'permission:our-angels'])->group(function () {
    // Angel Levels
    Route::post('/angel-levels', [AngelLevelController::class, 'store']);
    Route::put('/angel-levels/{id}', [AngelLevelController::class, 'update']);
    Route::delete('/angel-levels/{id}', [AngelLevelController::class, 'destroy']);

    // Angels
    Route::get('/admin/angels', [AngelLevelController::class, 'adminIndex']);
    Route::post('/angels', [AngelController::class, 'store']);
    Route::put('/angels/{id}', [AngelController::class, 'update']);
    Route::delete('/angels/{id}', [AngelController::class, 'destroy']);
    Route::get('/angels/seasons', [AngelController::class, 'seasons']);
    Route::get('/angels/by-season/{season}', [AngelController::class, 'bySeason']);
});

Route::get('/support-us', [SupportUsController::class, 'index']);

/**
 * Ticket Sale Routes
 */
Route::controller(TicketSaleController::class)
    ->middleware(['auth:sanctum', 'permission:ticket-sales'])
    ->group(function () {
        Route::get('/ticket-sales', 'index');
        Route::get('/ticket-sales/summary', 'summary');
        Route::put('/ticket-sales', 'update');
        Route::delete('/ticket-sales', 'destroy');
        Route::put('/ticket-sales/no-show/{id}', 'updateNoShow');
        Route::put('/ticket-sales/paid/{id}', 'updatePaid');
        Route::put('/ticket-sales/cancelled/{id}', 'updateCancelled');
        Route::put('/ticket-sales/resold/{id}', 'updateResold');
        Route::post('/ticket-sales/{id}/reschedule', 'reschedule');
        Route::put('/ticket-sales/{id}/tickets', 'redeemTickets');
        Route::post('/ticket-sales/payment-reminders', 'sendPaymentReminders');
        Route::post('/admin/ticket-sales', 'store');
        Route::get('/admin/performances/{id}/seating-summary', 'seatingSummary');
    });

Route::get('/ticket-sales/export', [TicketSaleExportController::class, 'export'])
    ->middleware(['auth:sanctum', 'permission:ticket-sales']);

// Box office checklist — see ChecklistController.
Route::middleware(['auth:sanctum', 'permission:box-office-checklist'])->prefix('checklist')->group(function () {
    Route::get('/shows', [ChecklistController::class, 'shows']);
    Route::get('/shows/{showId}', [ChecklistController::class, 'show']);
    Route::put('/shows/{showId}/check', [ChecklistController::class, 'check']);
    Route::get('/items', [ChecklistController::class, 'items']);
    Route::post('/items', [ChecklistController::class, 'storeItem']);
    Route::put('/items/reorder', [ChecklistController::class, 'reorder']);
    Route::put('/items/{id}', [ChecklistController::class, 'updateItem']);
    Route::delete('/items/{id}', [ChecklistController::class, 'destroyItem']);
});

// Email Templates page — see EmailTemplateController.
Route::middleware(['auth:sanctum', 'permission:email-templates'])->prefix('email-templates')->group(function () {
    Route::get('/', [EmailTemplateController::class, 'index']);
    Route::get('/{key}', [EmailTemplateController::class, 'show']);
    Route::post('/{key}/preview', [EmailTemplateController::class, 'preview']);
    Route::put('/{key}', [EmailTemplateController::class, 'update']);
    Route::delete('/{key}', [EmailTemplateController::class, 'reset']);
    Route::put('/{key}/enabled', [EmailTemplateController::class, 'updateEnabled']);
});

// Board reports (.xlsx) — Shows → gear menu → Export Board Reports.
Route::get('/shows/{showId}/board-reports', [BoardReportController::class, 'export'])
    ->middleware(['auth:sanctum', 'permission:ticket-sales']);

/**
 * Patron Routes
 */
Route::get('/patrons/lookup', [PatronController::class, 'lookup']);
Route::middleware(['auth:sanctum', 'admin-token'])->get('/admin/patrons/search', [PatronController::class, 'search']);
Route::middleware(['auth:sanctum', 'admin-token'])->get('/admin/patrons/lookup', [PatronController::class, 'adminLookup']);
Route::middleware(['auth:sanctum', 'permission:flex-purchases'])->group(function () {
    Route::get('/admin/flex-purchases', [PatronController::class, 'flexPurchases']);
    Route::post('/admin/flex-purchases', [PatronController::class, 'storeFlexPackage']);
    Route::put('/admin/flex-purchases/{id}', [PatronController::class, 'updateFlexPackage']);
    Route::delete('/admin/flex-purchases/{id}', [PatronController::class, 'destroyFlexPackage']);
});
Route::middleware(['auth:sanctum', 'permission:flex-usage'])
    ->get('/admin/flex-usage', [PatronController::class, 'flexUsage']);
Route::middleware(['auth:sanctum', 'permission:patrons'])->group(function () {
    Route::get('/admin/patrons', [PatronController::class, 'index']);
    Route::get('/admin/patrons/flex-history/{id}', [PatronController::class, 'flexHistory']);
    Route::get('/admin/patrons/purchase-history/{id}', [PatronController::class, 'purchaseHistory']);
    Route::post('/admin/patrons', [PatronController::class, 'store']);
    Route::put('/admin/patrons/{id}', [PatronController::class, 'update']);
    Route::delete('/admin/patrons/{id}', [PatronController::class, 'destroy']);
    Route::post('/admin/patrons/{id}/emails', [PatronController::class, 'addEmail']);
    Route::delete('/admin/patrons/{id}/emails/{emailId}', [PatronController::class, 'removeEmail']);
    Route::put('/admin/patrons/{id}/emails/{emailId}/primary', [PatronController::class, 'makePrimaryEmail']);
    Route::get('/admin/patrons/{id}/merge-preview', [PatronController::class, 'mergePreview']);
    Route::post('/admin/patrons/{id}/merge', [PatronController::class, 'merge']);
});

// Public self-service purchase (PayPal/transfer/flex forms). Admin manual
// entry uses the auth-gated /admin/ticket-sales route above instead —
// publicStore() strips admin-only fields before delegating to store().
Route::controller(TicketSaleController::class)
    ->group(function () {
        Route::post('/ticket-sales', 'publicStore');
    });

// Emailed confirm link for a public flex redemption (FlexRedemptionConfirm.vue).
Route::controller(FlexRedemptionController::class)
    ->group(function () {
        Route::get('/flex-redemptions/{token}', 'show');
        Route::post('/flex-redemptions/{token}/confirm', 'confirm');
        Route::post('/flex-redemptions/{token}/cancel', 'cancel');
    });

/**
 * Comp Routes
 */
Route::middleware(['auth:sanctum', 'permission:shows'])->group(function () {
    Route::get('/comp/{id}', [CompTixController::class, 'index']);

    Route::post('/comp', [CompTixController::class, 'store']);

    Route::delete('/comp/{uid}', [CompTixController::class, 'destroy']);

    Route::post('/comp/send/{id}', [CompTixController::class, 'send']);
});

Route::get('/comp/redeem/{uid}', [CompTixController::class, 'show']);

Route::post('/comp/redeem/{uid}', [CompTixController::class, 'update']);

/**
 * Payment Method Routes
 */

// GET is read-only reference data shared by other admin sections (ticket
// sales, flex purchases) that need the list for a dropdown — only the
// actual CRUD actions are gated by the payment-methods permission itself.
Route::middleware(['auth:sanctum', 'admin-token'])->get('/payment-methods', [PaymentMethodController::class, 'index']);
Route::middleware(['auth:sanctum', 'permission:payment-methods'])->group(function () {
    Route::post('/payment-methods', [PaymentMethodController::class, 'store']);
    Route::put('/payment-methods/{id}', [PaymentMethodController::class, 'update']);
    Route::put('/payment-methods/{id}/per-show', [PaymentMethodController::class, 'updatePerShow']);
    Route::delete('/payment-methods/{id}', [PaymentMethodController::class, 'destroy']);
});

/**
 * Project Charter Routes
 *
 * Not linked/announced anywhere yet — reachable only by direct URL. No auth
 * on the public form/submission; no email sent on submission.
 */
Route::get('/project-charter', [ProjectCharterController::class, 'form']);
Route::post('/project-charter', [ProjectCharterController::class, 'store']);

Route::middleware(['auth:sanctum', 'permission:project-charters'])->group(function () {
    Route::get('/admin/project-charters', [ProjectCharterController::class, 'index']);
    Route::put('/admin/project-charters/{id}/feasibility', [ProjectCharterController::class, 'updateFeasibility']);
    Route::delete('/admin/project-charters/{id}', [ProjectCharterController::class, 'destroy']);
    Route::post('/admin/project-charters/{id}/restore', [ProjectCharterController::class, 'restore']);
});
