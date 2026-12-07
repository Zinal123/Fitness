<?php

use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\BodyChartController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BroadcastController;
use App\Http\Controllers\Admin\ClassBookingController;
use App\Http\Controllers\Admin\ClassSessionController;
use App\Http\Controllers\Admin\ClientAttendanceController;
use App\Http\Controllers\Admin\ClientMessageController;
use App\Http\Controllers\Admin\ClientNoteController;
use App\Http\Controllers\Admin\ClientProgressController;
use App\Http\Controllers\Admin\CustomerProfileController;
use App\Http\Controllers\Admin\DataRequestController;
use App\Http\Controllers\Admin\DietPlanController;
use App\Http\Controllers\Admin\ExerciseController;
use App\Http\Controllers\Admin\FeedbackController;
use App\Http\Controllers\Admin\GlobalControlsController;
use App\Http\Controllers\Admin\GymClassController;
use App\Http\Controllers\Admin\GymRuleController;
use App\Http\Controllers\Admin\KycController;
use App\Http\Controllers\Admin\LocationSettingsController;
use App\Http\Controllers\Admin\MembershipController;
use App\Http\Controllers\Admin\MembershipExtendController;
use App\Http\Controllers\Admin\MembershipFreezeController;
use App\Http\Controllers\Admin\MembershipPlanController;
use App\Http\Controllers\Admin\MembershipRequestController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PenaltyController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PromoCodeController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\ScheduleCopyController;
use App\Http\Controllers\Admin\TeachingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VideoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\KycStatusController;
use App\Http\Controllers\MyAttendanceController;
use App\Http\Controllers\MyBodyChartController;
use App\Http\Controllers\MyDietController;
use App\Http\Controllers\MyClassesController;
use App\Http\Controllers\MyDataController;
use App\Http\Controllers\MyFeedbackController;
use App\Http\Controllers\MyFitnessController;
use App\Http\Controllers\MyMembershipActionsController;
use App\Http\Controllers\MyLocationController;
use App\Http\Controllers\MyMessagesController;
use App\Http\Controllers\MyNoticesController;
use App\Http\Controllers\MyMembershipController;
use App\Http\Controllers\MyMembershipRequestController;
use App\Http\Controllers\MyPaymentController;
use App\Http\Controllers\MyProgressController;
use App\Http\Controllers\MyRulesController;
use App\Http\Controllers\MyScheduleController;
use App\Http\Controllers\MyWorkoutController;
use App\Http\Controllers\MyVideosController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\WebManifestController;
use App\Models\MembershipPlan;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Public website (the price list comes from the membership plans)
Route::get('/', fn () => view('welcome', [
    'plans' => MembershipPlan::active()->orderBy('price')->get(),
]))->name('home');

// What a phone needs to put the site on its home screen (public, like the icons it names).
Route::get('/manifest.webmanifest', WebManifestController::class)->name('manifest');

// For uptime monitors / load balancers: answers 200 "ok" while the site and database are alive.
Route::get('/up', HealthController::class)->middleware('throttle:60,1')->name('health');

// Razorpay calls this when a payment succeeds or fails (signature-checked, no login, no CSRF token).
Route::post('/webhooks/razorpay', RazorpayWebhookController::class)->middleware('throttle:120,1')->name('webhooks.razorpay');

// Profile: reachable before the email is verified, so a mistyped address can be corrected.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // What a member sees while the gym has blocked all members (Global controls).
    Route::get('/closed', \App\Http\Controllers\MembersClosedController::class)->name('members.closed');

    // Two-step login (authenticator app) settings.
    Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
    Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
    Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
    Route::post('/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
    Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1')->name('two-factor.disable');
});

// Privacy: download my data, or ask for my account to be deleted. A member's right whatever state their membership or
// sign-up approval is in (or while the gym has closed the member area), so it sits outside those locks.
Route::middleware(['auth', 'active', 'two-factor'])->group(function () {
    Route::get('/my-data', [MyDataController::class, 'index'])->middleware('can:my_data.view')->name('my-data');
    Route::post('/my-data/export', [MyDataController::class, 'export'])->middleware(['can:my_data.export', 'throttle:10,60,my-data-export'])->name('my-data.export');
    Route::post('/my-data/deletion', [MyDataController::class, 'store'])->middleware(['can:my_data.delete_request', 'throttle:10,1,my-data'])->name('my-data.deletion');
    Route::post('/my-data/deletion/{dataRequest}/withdraw', [MyDataController::class, 'withdraw'])->middleware(['can:my_data.delete_request', 'throttle:10,1,my-data'])->name('my-data.withdraw');
});

// My notifications. Open also to a member waiting for approval or rejected: the notice about that decision is in it.
Route::get('/my-notices', MyNoticesController::class)->middleware(['auth', 'active', 'verified', 'two-factor', 'can:my_notices.view'])->name('my-notices');

// A member waiting for sign-up approval (or rejected) lands here; it is the one member page that is open to them.
Route::middleware(['auth', 'active', 'verified', 'two-factor'])->group(function () {
    Route::get('/approval', [KycStatusController::class, 'show'])->name('kyc.status');
    Route::post('/approval/details', [KycStatusController::class, 'saveDetails'])->middleware('throttle:20,1')->name('kyc.details');
    Route::post('/approval/resubmit', [KycStatusController::class, 'resubmit'])->middleware('throttle:10,1')->name('kyc.resubmit');
});

// Everything else needs a logged-in, active account with a verified email, and (for members) an approved sign-up.
Route::middleware(['auth', 'active', 'controls', 'verified', 'two-factor', 'kyc'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->middleware('membership')->name('dashboard');

    // Administration: every action is authorised by a policy backed by "module.action" permissions.
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::patch('users/{user}/restore', [UserController::class, 'restore'])
            ->withTrashed()
            ->middleware('can:restore,user')
            ->name('users.restore');
        Route::delete('users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])
            ->middleware('can:update,user')
            ->name('users.two-factor.reset');
        Route::patch('users/{user}/block', [UserController::class, 'block'])
            ->middleware('can:block,user')->name('users.block');
        Route::patch('users/{user}/unblock', [UserController::class, 'unblock'])
            ->middleware('can:block,user')->name('users.unblock');
        Route::post('users/{user}/force-logout', [UserController::class, 'forceLogout'])
            ->middleware('can:block,user')->name('users.force-logout');
        Route::get('users/{user}/kyc/files/{kind}', [KycController::class, 'file'])
            ->middleware('can:viewKyc,user')->name('users.kyc.file');
        Route::post('users/{user}/kyc/approve', [KycController::class, 'approve'])
            ->middleware('can:review,user')->name('users.kyc.approve');
        Route::post('users/{user}/kyc/reject', [KycController::class, 'reject'])
            ->middleware('can:review,user')->name('users.kyc.reject');
        Route::resource('users', UserController::class);

        // Sign-up approvals: the queue of new members waiting to be approved or rejected.
        Route::get('kyc', [KycController::class, 'index'])->middleware('can:kyc.view')->name('kyc.index');

        Route::resource('roles', RoleController::class);
        Route::resource('permissions', PermissionController::class);

        // Members' requests to pause, cancel or be refunded. Approving also needs the permission for the thing itself (checked in the controller).
        Route::get('membership-requests', [MembershipRequestController::class, 'index'])->middleware('can:membership_requests.view')->name('membership-requests.index');
        Route::post('membership-requests/{membershipRequest}/approve', [MembershipRequestController::class, 'approve'])->middleware(['can:membership_requests.decide', 'throttle:30,1'])->name('membership-requests.approve');
        Route::post('membership-requests/{membershipRequest}/decline', [MembershipRequestController::class, 'decline'])->middleware(['can:membership_requests.decide', 'throttle:30,1'])->name('membership-requests.decline');

        // Members' requests to have their account erased.
        Route::get('data-requests', [DataRequestController::class, 'index'])->middleware('can:data_requests.view')->name('data-requests.index');
        Route::post('data-requests/{dataRequest}/approve', [DataRequestController::class, 'approve'])->middleware(['can:data_requests.erase', 'throttle:10,1,data-erase'])->name('data-requests.approve');
        Route::post('data-requests/{dataRequest}/decline', [DataRequestController::class, 'decline'])->middleware(['can:data_requests.erase', 'throttle:20,1,data-decline'])->name('data-requests.decline');

        // Global controls: block all members, sign everybody out, maintenance mode, emergency notice.
        Route::get('controls', [GlobalControlsController::class, 'show'])->middleware('can:controls.view')->name('controls.show');
        Route::post('controls/members', [GlobalControlsController::class, 'blockMembers'])->middleware(['can:controls.edit', 'throttle:20,1'])->name('controls.members');
        Route::post('controls/logout', [GlobalControlsController::class, 'forceLogout'])->middleware(['can:controls.edit', 'throttle:10,1'])->name('controls.logout');
        Route::post('controls/maintenance', [GlobalControlsController::class, 'maintenance'])->middleware(['can:controls.edit', 'throttle:20,1'])->name('controls.maintenance');
        Route::post('controls/notice', [GlobalControlsController::class, 'postNotice'])->middleware(['can:controls.edit', 'throttle:10,1'])->name('controls.notice');
        Route::delete('controls/notice', [GlobalControlsController::class, 'clearNotice'])->middleware('can:controls.edit')->name('controls.notice.clear');

        // Location and access: the gym's position, the geo-fence, and the limit on one visit.
        Route::get('location', [LocationSettingsController::class, 'show'])->middleware('can:location.view')->name('location.edit');
        Route::put('location', [LocationSettingsController::class, 'update'])->middleware('can:location.edit')->name('location.update');

        // Feedback and complaints inbox: read the thread, reply (emails the member), set the status.
        Route::get('feedback', [FeedbackController::class, 'index'])->middleware('can:feedback.view')->name('feedback.index');
        Route::get('feedback/{ticket}', [FeedbackController::class, 'show'])->middleware('can:feedback.view')->name('feedback.show');
        Route::post('feedback/{ticket}/reply', [FeedbackController::class, 'reply'])->middleware(['can:feedback.reply', 'throttle:60,1'])->name('feedback.reply');
        Route::post('feedback/{ticket}/status', [FeedbackController::class, 'status'])->middleware('can:feedback.status')->name('feedback.status');

        // Gym rules, and the penalties issued to members (list, CSV, issue from the member's page, waive, open the proof).
        Route::resource('rules', GymRuleController::class)->except('show');
        Route::get('penalties', [PenaltyController::class, 'index'])->middleware('can:penalties.view')->name('penalties.index');
        Route::get('penalties/export', [PenaltyController::class, 'export'])->middleware(['can:penalties.export', 'throttle:20,1'])->name('penalties.export');
        Route::get('penalties/{penalty}/proof', [PenaltyController::class, 'proof'])->middleware('can:penalties.view')->name('penalties.proof');
        Route::post('penalties/{penalty}/waive', [PenaltyController::class, 'waive'])->middleware('can:penalties.waive')->name('penalties.waive');
        Route::post('users/{user}/penalties', [PenaltyController::class, 'store'])->middleware(['can:penalties.create', 'throttle:30,1'])->name('users.penalties.store');

        // Announcements to many members at once, with delivery and read numbers; and the saved texts to start from.
        Route::get('broadcasts', [BroadcastController::class, 'index'])->middleware('can:broadcasts.view')->name('broadcasts.index');
        Route::get('broadcasts/create', [BroadcastController::class, 'create'])->middleware('can:broadcasts.create')->name('broadcasts.create');
        Route::post('broadcasts', [BroadcastController::class, 'store'])->middleware(['can:broadcasts.create', 'throttle:10,1'])->name('broadcasts.store');
        Route::get('broadcasts/{broadcast}', [BroadcastController::class, 'show'])->middleware('can:broadcasts.view')->name('broadcasts.show');
        Route::post('broadcasts/{broadcast}/cancel', [BroadcastController::class, 'cancel'])->middleware('can:broadcasts.create')->name('broadcasts.cancel');
        Route::delete('notification-templates/{template}', [NotificationTemplateController::class, 'destroy'])->middleware('can:broadcasts.create')->name('notification-templates.destroy');

        // Permanent record of who did what (read-only).
        Route::get('audit-log', [AuditLogController::class, 'index'])
            ->middleware('can:audit.view')
            ->name('audit.index');

        // Training: exercise library + per-customer weekly schedules (trainers).
        Route::resource('exercises', ExerciseController::class);

        // Body chart: body parts and the muscle groups mapped to them (one page, rows edit in place).
        Route::get('body-chart', [BodyChartController::class, 'index'])->middleware('can:body_chart.view')->name('body-chart.index');
        Route::post('body-chart/parts', [BodyChartController::class, 'storePart'])->middleware(['can:body_chart.create', 'throttle:60,1'])->name('body-chart.parts.store');
        Route::put('body-chart/parts/{part}', [BodyChartController::class, 'updatePart'])->middleware('can:body_chart.edit')->name('body-chart.parts.update');
        Route::delete('body-chart/parts/{part}', [BodyChartController::class, 'destroyPart'])->middleware('can:body_chart.delete')->name('body-chart.parts.destroy');
        Route::post('body-chart/muscles', [BodyChartController::class, 'storeMuscle'])->middleware(['can:body_chart.create', 'throttle:60,1'])->name('body-chart.muscles.store');
        Route::put('body-chart/muscles/{muscle}', [BodyChartController::class, 'updateMuscle'])->middleware('can:body_chart.edit')->name('body-chart.muscles.update');
        Route::delete('body-chart/muscles/{muscle}', [BodyChartController::class, 'destroyMuscle'])->middleware('can:body_chart.delete')->name('body-chart.muscles.destroy');

        // Training videos: the library, publishing, and a staff preview stream (files are not on a public link).
        Route::patch('videos/{video}/publish', [VideoController::class, 'publish'])->middleware('can:publish,video')->name('videos.publish');
        Route::patch('videos/{video}/unpublish', [VideoController::class, 'unpublish'])->middleware('can:publish,video')->name('videos.unpublish');
        Route::get('videos/{video}/stream', [VideoController::class, 'stream'])->middleware('can:view,video')->name('videos.stream');
        Route::resource('videos', VideoController::class);

        // Membership plans (price list) and memberships sold to customers.
        Route::resource('plans', MembershipPlanController::class);
        Route::resource('promo-codes', PromoCodeController::class)->except('show');
        Route::patch('memberships/{membership}/cancel', [MembershipController::class, 'cancel'])
            ->middleware('can:update,membership')
            ->name('memberships.cancel');
        Route::post('memberships/trial', [MembershipController::class, 'startTrial'])
            ->middleware('can:memberships.create')->name('memberships.trial');
        Route::get('memberships/{membership}/extend', [MembershipExtendController::class, 'create'])
            ->middleware('can:extend,membership')->name('memberships.extend.create');
        Route::post('memberships/{membership}/extend', [MembershipExtendController::class, 'store'])
            ->middleware('can:extend,membership')->name('memberships.extend.store');
        Route::get('memberships/promo-preview', [MembershipController::class, 'promoPreview'])
            ->middleware(['can:memberships.create', 'throttle:60,1'])
            ->name('memberships.promo-preview');
        Route::resource('memberships', MembershipController::class);

        // Pause a membership (travel, injury); the end date moves back by the frozen days.
        Route::get('memberships/{membership}/freeze', [MembershipFreezeController::class, 'create'])
            ->middleware('can:freeze,membership')->name('memberships.freeze.create');
        Route::post('memberships/{membership}/freeze', [MembershipFreezeController::class, 'store'])
            ->middleware('can:freeze,membership')->name('memberships.freeze.store');
        Route::delete('memberships/{membership}/freezes/{freeze}', [MembershipFreezeController::class, 'destroy'])
            ->scopeBindings()
            ->middleware('can:freeze,membership')->name('memberships.freeze.destroy');

        // Money received, and receipts.
        Route::resource('payments', PaymentController::class)->only(['index', 'show']);
        Route::post('payments/{payment}/refunds', [RefundController::class, 'store'])
            ->middleware(['can:refund,payment', 'throttle:20,1'])->name('payments.refunds.store');

        Route::controller(ScheduleController::class)->prefix('schedules')->name('schedules.')->group(function () {
            Route::get('/', 'index')->middleware('can:schedules.view')->name('index');
            Route::get('{customer}', 'show')->middleware('can:schedules.view')->name('show');
            Route::post('{customer}/items', 'store')->middleware('can:schedules.create')->name('items.store');
            Route::get('{customer}/items/{item}/edit', 'edit')->middleware('can:schedules.edit')->name('items.edit');
            Route::put('{customer}/items/{item}', 'update')->middleware('can:schedules.edit')->name('items.update');
            Route::post('{customer}/items/{item}/move', 'move')->middleware('can:schedules.edit')->name('items.move');
            Route::delete('{customer}/items/{item}', 'destroy')->middleware('can:schedules.delete')->name('items.destroy');
        });

        // Front desk: check members in/out and review visits.
        Route::controller(AttendanceController::class)->prefix('attendance')->name('attendance.')->group(function () {
            Route::get('/', 'index')->middleware('can:attendance.view')->name('index');
            Route::post('/', 'checkIn')->middleware('can:attendance.create')->name('check-in');
            Route::patch('{attendance}/check-out', 'checkOut')->middleware('can:attendance.edit')->name('check-out');
            Route::delete('{attendance}', 'destroy')->middleware('can:attendance.delete')->name('destroy');
        });

        // Business reports (revenue, memberships, visits, classes) and the payments CSV for the accountant.
        Route::get('reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
        Route::get('reports/payments.csv', [ReportController::class, 'paymentsCsv'])->middleware(['can:reports.view', 'throttle:20,1'])->name('reports.payments-csv');
        Route::post('reports/weekly-email', [ReportController::class, 'weeklyEmail'])->middleware(['can:reports.schedule', 'throttle:20,1'])->name('reports.weekly-email');
        // Promo codes, sign-up approvals, penalties, feedback and announcements: a page each, and a CSV of its rows.
        foreach (array_keys(\App\Services\ServiceReports::SECTIONS) as $section) {
            Route::get("reports/{$section}", [ReportController::class, 'section'])->defaults('section', $section)->middleware('can:reports.view')->name("reports.{$section}");
            Route::get("reports/{$section}.csv", [ReportController::class, 'sectionCsv'])->defaults('section', $section)->middleware(['can:reports.view', 'throttle:20,1'])->name("reports.{$section}-csv");
        }

        // Group classes: what is on offer, the timetable of dated sessions, and who is booked into each.
        Route::controller(GymClassController::class)->prefix('classes')->name('classes.')->group(function () {
            Route::get('/', 'index')->middleware('can:classes.view')->name('index');
            Route::get('create', 'create')->middleware('can:classes.create')->name('create');
            Route::post('/', 'store')->middleware('can:classes.create')->name('store');
            Route::get('{gymClass}/edit', 'edit')->middleware('can:classes.edit')->name('edit');
            Route::put('{gymClass}', 'update')->middleware('can:classes.edit')->name('update');
            Route::delete('{gymClass}', 'destroy')->middleware('can:classes.delete')->name('destroy');
            Route::post('{gymClass}/sessions', 'storeSessions')->middleware('can:classes.create')->name('sessions.store');
        });

        Route::controller(ClassSessionController::class)->prefix('class-sessions')->name('sessions.')->group(function () {
            Route::get('/', 'index')->middleware('can:classes.view')->name('index');
            Route::get('{classSession}', 'show')->middleware('can:bookings.view')->name('show');
            Route::patch('{classSession}/capacity', 'capacity')->middleware('can:classes.edit')->name('capacity');
            Route::patch('{classSession}/cancel', 'cancel')->middleware('can:classes.edit')->name('cancel');
        });

        // A trainer's own classes: add sessions, change a session's places, cancel a session (only classes they teach).
        Route::controller(TeachingController::class)->prefix('teaching')->name('teaching.')->group(function () {
            Route::get('/', 'index')->middleware('can:teaching.view')->name('index');
            Route::get('{gymClass}', 'show')->middleware('can:teaching.view')->name('show');
            Route::post('{gymClass}/sessions', 'storeSessions')->middleware('can:teaching.manage')->name('sessions.store');
            Route::patch('sessions/{classSession}/capacity', 'capacity')->middleware('can:teaching.manage')->name('sessions.capacity');
            Route::patch('sessions/{classSession}/cancel', 'cancel')->middleware('can:teaching.manage')->name('sessions.cancel');
        });

        Route::controller(ClassBookingController::class)->name('bookings.')->group(function () {
            Route::post('class-sessions/{classSession}/bookings', 'store')->middleware('can:bookings.create')->name('store');
            Route::patch('class-bookings/{booking}/attended', 'attended')->middleware('can:bookings.edit')->name('attended');
            Route::patch('class-bookings/{booking}/no-show', 'noShow')->middleware('can:bookings.edit')->name('no-show');
            Route::delete('class-bookings/{booking}', 'destroy')->middleware('can:bookings.edit')->name('destroy');
        });

        // Trainer tools: a client's weight and measurements, read-only (the customer logs them).
        Route::get('schedules/{customer}/progress', [ClientProgressController::class, 'show'])
            ->middleware('can:client_progress.view')
            ->name('schedules.progress');

        // Trainer tools: reuse a weekly schedule: copy it from another client, save it as a template, apply a template.
        Route::post('schedules/{customer}/copy', [ScheduleCopyController::class, 'fromClient'])
            ->middleware('can:schedules.create')->name('schedules.copy');
        Route::post('schedules/{customer}/templates', [ScheduleCopyController::class, 'saveTemplate'])
            ->middleware('can:schedule_templates.create')->name('schedules.templates.store');
        Route::post('schedules/{customer}/templates/{template}/apply', [ScheduleCopyController::class, 'applyTemplate'])
            ->middleware(['can:schedules.create', 'can:schedule_templates.view'])->name('schedules.templates.apply');
        Route::delete('schedule-templates/{template}', [ScheduleCopyController::class, 'destroyTemplate'])
            ->middleware('can:schedule_templates.delete')->name('schedule-templates.destroy');

        // Trainer tools: a client's weekly diet plan (the plan the member made themselves is shown read-only).
        Route::controller(DietPlanController::class)->prefix('schedules/{customer}/diet')->name('schedules.diet.')->group(function () {
            Route::get('/', 'show')->middleware('can:diet_plans.view')->name('show');
            Route::put('/', 'savePlan')->middleware('can:diet_plans.create')->name('save');
            Route::delete('/', 'destroyPlan')->middleware('can:diet_plans.delete')->name('destroy');
            Route::post('meals', 'storeMeal')->middleware('can:diet_plans.create')->name('meals.store');
            Route::get('meals/{meal}/edit', 'editMeal')->middleware('can:diet_plans.edit')->name('meals.edit');
            Route::put('meals/{meal}', 'updateMeal')->middleware('can:diet_plans.edit')->name('meals.update');
            Route::delete('meals/{meal}', 'destroyMeal')->middleware('can:diet_plans.delete')->name('meals.destroy');
        });

        // Trainer tools: messages to a client (a reminder, some encouragement), kept in their inbox and emailed.
        Route::get('schedules/{customer}/messages', [ClientMessageController::class, 'index'])
            ->middleware('can:client_messages.view')->name('schedules.messages.index');
        Route::post('schedules/{customer}/messages', [ClientMessageController::class, 'store'])
            ->middleware(['can:client_messages.create', 'throttle:30,1'])->name('schedules.messages.store');

        // Trainer tools: staff-only notes about a client (session notes, injuries seen, goals reached).
        Route::controller(ClientNoteController::class)->prefix('schedules/{customer}/notes')->name('schedules.notes.')->group(function () {
            Route::get('/', 'index')->middleware('can:client_notes.view')->name('index');
            Route::post('/', 'store')->middleware('can:client_notes.create')->name('store');
            Route::get('{note}/edit', 'edit')->middleware('can:client_notes.edit')->name('edit');
            Route::put('{note}', 'update')->middleware('can:client_notes.edit')->name('update');
            Route::delete('{note}', 'destroy')->middleware('can:client_notes.delete')->name('destroy');
        });

        // Trainer tools: how often a client comes to the gym (streak, visits per week, visit list), read-only.
        Route::get('schedules/{customer}/attendance', [ClientAttendanceController::class, 'show'])
            ->middleware('can:attendance.view')
            ->name('schedules.attendance');

        // Trainer tools: a customer's fitness profile and the exercise suggestions built from it.
        Route::controller(CustomerProfileController::class)->prefix('schedules/{customer}')->name('schedules.')->group(function () {
            Route::get('profile', 'edit')->middleware('can:fitness_profiles.view')->name('profile.edit');
            Route::put('profile', 'update')->middleware('can:fitness_profiles.edit')->name('profile.update');
            Route::get('suggestions', 'suggestions')->middleware('can:fitness_profiles.view')->name('suggestions');
        });
    });

    // A member whose membership has run out only gets the renew screen (My membership, My payments, profile): the pages below send them there.
    Route::middleware('membership')->group(function () {
        // Customer portal: my own weekly schedule, with tick-off for today's exercises.
        Route::get('/my-schedule', MyScheduleController::class)
            ->middleware('can:my_schedule.view')
            ->name('my-schedule');
        Route::post('/my-schedule/{item}/complete', [MyScheduleController::class, 'complete'])
            ->middleware('can:my_schedule.complete')
            ->name('my-schedule.complete');
        Route::delete('/my-schedule/{item}/complete', [MyScheduleController::class, 'undo'])
            ->middleware('can:my_schedule.complete')
            ->name('my-schedule.undo');

        // Customer portal: my own additions to my week (the trainer's exercises cannot be changed here).
        Route::controller(MyWorkoutController::class)->prefix('my-schedule/exercises')->name('my-schedule.exercises.')
            ->middleware(['can:my_schedule.view', 'can:my_schedule.edit'])->group(function () {
                Route::post('/', 'store')->middleware('throttle:60,1,my-workout')->name('store');
                Route::put('{item}', 'update')->middleware('throttle:60,1,my-workout')->name('update');
                Route::post('{item}/move', 'move')->middleware('throttle:60,1,my-workout')->name('move');
                Route::delete('{item}', 'destroy')->name('destroy');
            });

        // Customer portal: my diet: the plan my trainer wrote (tick off today's meals) and a plan I make myself.
        Route::get('/my-diet', MyDietController::class)->middleware('can:my_diet.view')->name('my-diet');
        Route::post('/my-diet/meals', [MyDietController::class, 'storeMeal'])->middleware(['can:my_diet.edit', 'throttle:60,1'])->name('my-diet.meals.store');
        Route::delete('/my-diet/meals/{meal}', [MyDietController::class, 'destroyMeal'])->middleware('can:my_diet.edit')->name('my-diet.meals.destroy');
        Route::post('/my-diet/meals/{meal}/complete', [MyDietController::class, 'complete'])->middleware('can:my_diet.complete')->name('my-diet.complete');
        Route::delete('/my-diet/meals/{meal}/complete', [MyDietController::class, 'undo'])->middleware('can:my_diet.complete')->name('my-diet.undo');

        // Customer portal: my fitness profile (goals, body, limitations) and optional cycle tracking.
        Route::get('/my-fitness', [MyFitnessController::class, 'show'])
            ->middleware('can:my_fitness.view')
            ->name('my-fitness');
        Route::put('/my-fitness', [MyFitnessController::class, 'update'])
            ->middleware('can:my_fitness.edit')
            ->name('my-fitness.update');
        Route::post('/my-fitness/period-started', [MyFitnessController::class, 'periodStarted'])
            ->middleware('can:my_fitness.edit')
            ->name('my-fitness.period-started');

        // Customer portal: my visits and streak.
        Route::get('/my-attendance', MyAttendanceController::class)
            ->middleware('can:my_attendance.view')
            ->name('my-attendance');

        // Customer portal: the class timetable, and booking / cancelling my own places.
        Route::get('/my-classes', [MyClassesController::class, 'index'])
            ->middleware('can:my_bookings.view')
            ->name('my-classes');
        Route::post('/my-classes/{classSession}/book', [MyClassesController::class, 'book'])
            ->middleware(['can:my_bookings.book', 'throttle:30,1'])
            ->name('my-classes.book');
        Route::delete('/my-classes/bookings/{booking}', [MyClassesController::class, 'cancel'])
            ->middleware(['can:my_bookings.book', 'throttle:30,1'])
            ->name('my-classes.cancel');

        // Customer portal: the body chart (tap a muscle to see its exercises and videos).
        Route::get('/my-body-chart', MyBodyChartController::class)->middleware('can:my_body_chart.view')->name('my-body-chart');

        // Customer portal: the published training videos, watching them (streamed, never a public link) and marking them watched.
        Route::get('/my-videos', [MyVideosController::class, 'index'])->middleware('can:my_videos.view')->name('my-videos');
        Route::get('/my-videos/{video}', [MyVideosController::class, 'show'])->middleware('can:my_videos.view')->name('my-videos.show');
        Route::get('/my-videos/{video}/stream', [MyVideosController::class, 'stream'])->middleware('can:my_videos.view')->name('my-videos.stream');
        Route::post('/my-videos/{video}/watched', [MyVideosController::class, 'markWatched'])->middleware('can:my_videos.track')->name('my-videos.watched');
        Route::delete('/my-videos/{video}/watched', [MyVideosController::class, 'unmarkWatched'])->middleware('can:my_videos.track')->name('my-videos.unwatched');

        // Customer portal: log my weight and measurements, and see how they change.
        Route::get('/my-progress', [MyProgressController::class, 'index'])
            ->middleware('can:my_progress.view')
            ->name('my-progress');
        Route::post('/my-progress', [MyProgressController::class, 'store'])
            ->middleware(['can:my_progress.edit', 'throttle:60,1'])
            ->name('my-progress.store');
        Route::delete('/my-progress/{measurement}', [MyProgressController::class, 'destroy'])
            ->middleware('can:my_progress.edit')
            ->name('my-progress.destroy');
    });

    // Customer portal: the page (or the app) reports where the member is; the answer is inside, outside or unknown. Positions are not stored.
    Route::post('/my-location', MyLocationController::class)->middleware(['can:my_location.report', 'throttle:60,1'])->name('my-location');

    // Customer portal: feedback and complaints, and the gym's answers. Open to a member whose membership ended too.
    Route::get('/my-feedback', [MyFeedbackController::class, 'index'])->middleware('can:my_feedback.view')->name('my-feedback.index');
    Route::post('/my-feedback', [MyFeedbackController::class, 'store'])->middleware(['can:my_feedback.create', 'throttle:10,1'])->name('my-feedback.store');
    Route::get('/my-feedback/{ticket}', [MyFeedbackController::class, 'show'])->middleware('can:my_feedback.view')->name('my-feedback.show');
    Route::post('/my-feedback/{ticket}/reply', [MyFeedbackController::class, 'reply'])->middleware(['can:my_feedback.reply', 'throttle:30,1'])->name('my-feedback.reply');

    // Customer portal: the gym rules and the penalties on my account (read the proof, acknowledge). Open to a member whose membership ended too.
    Route::get('/my-rules', MyRulesController::class)->middleware('can:my_rules.view')->name('my-rules');
    Route::post('/my-rules/penalties/{penalty}/acknowledge', [MyRulesController::class, 'acknowledge'])->middleware(['can:my_rules.acknowledge', 'throttle:30,1'])->name('my-rules.acknowledge');
    Route::get('/my-rules/penalties/{penalty}/proof', [MyRulesController::class, 'proof'])->middleware('can:my_rules.view')->name('my-rules.proof');

    // Customer portal: messages from my trainer. Open to a member whose membership ran out too (a nudge to come back is the point).
    Route::get('/my-messages', MyMessagesController::class)
        ->middleware('can:my_messages.view')
        ->name('my-messages');

    // Customer portal: my own membership.
    Route::get('/my-membership', MyMembershipController::class)
        ->middleware('can:my_membership.view')
        ->name('my-membership');
    Route::post('/my-membership/trial', [MyMembershipActionsController::class, 'startTrial'])
        ->middleware(['can:my_membership.trial', 'throttle:10,1'])
        ->name('my-membership.trial');
    Route::patch('/my-membership/{membership}/auto-renew', [MyMembershipActionsController::class, 'autoRenew'])
        ->middleware('can:my_membership.auto_renew')
        ->name('my-membership.auto-renew');

    // Customer portal: ask the gym to pause or cancel my membership, or to refund a payment (open after the membership ends too).
    Route::get('/my-membership/requests', [MyMembershipRequestController::class, 'index'])->middleware('can:my_membership.view')->name('my-membership.requests');
    Route::post('/my-membership/requests', [MyMembershipRequestController::class, 'store'])->middleware(['can:my_membership.request', 'throttle:10,1'])->name('my-membership.requests.store');
    Route::post('/my-membership/requests/{membershipRequest}/withdraw', [MyMembershipRequestController::class, 'withdraw'])->middleware(['can:my_membership.request', 'throttle:20,1'])->name('my-membership.requests.withdraw');

    // Customer portal: my receipts, and paying for a plan online (checkout -> pay -> verify).
    Route::get('/my-payments', [MyPaymentController::class, 'index'])
        ->middleware('can:my_payments.view')
        ->name('my-payments');
    Route::post('/my-payments/checkout', [MyPaymentController::class, 'checkout'])
        ->middleware(['can:my_payments.pay', 'throttle:20,1'])
        ->name('my-payments.checkout');
    Route::get('/my-payments/{payment}', [MyPaymentController::class, 'show'])
        ->middleware('can:my_payments.view')
        ->name('my-payments.show');
    Route::get('/my-payments/{payment}/pay', [MyPaymentController::class, 'pay'])
        ->middleware('can:my_payments.pay')
        ->name('my-payments.pay');
    Route::post('/my-payments/{payment}/verify', [MyPaymentController::class, 'verify'])
        ->middleware(['can:my_payments.pay', 'throttle:20,1'])
        ->name('my-payments.verify');
});

require __DIR__.'/auth.php';
