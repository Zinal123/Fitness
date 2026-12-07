<?php

/*
|--------------------------------------------------------------------------
| Gym RBAC definition
|--------------------------------------------------------------------------
|
| Single source of truth for the permission modules and the default
| permissions of the system roles. Permissions are named "{module}.{action}".
|
| To add a new module (e.g. "classes"), add it below and run:
|     php artisan db:seed --class=RolesAndPermissionsSeeder
| The seeder creates the new permissions and gives them to the roles that list
| them below. Permissions that already existed are never re-granted, so
| customisations made in the Roles screen survive.
|
*/

return [

    'modules' => [
        // "block" blocks or unblocks an account and signs a person out of every device
        'users' => ['label' => 'Users', 'actions' => ['view', 'create', 'edit', 'delete', 'block']],
        // Sign-up approval: new members wait until staff approve them. "review" approves or rejects (a rejection needs a reason the member sees).
        'kyc' => ['label' => 'Sign-up approvals', 'actions' => ['view', 'review']],
        'roles' => ['label' => 'Roles', 'actions' => ['view', 'create', 'edit', 'delete']],
        'permissions' => ['label' => 'Permissions', 'actions' => ['view', 'create', 'edit', 'delete']],

        // Exercise library (what exercises exist)
        'exercises' => ['label' => 'Exercise library', 'actions' => ['view', 'create', 'edit', 'delete']],
        // The body chart: body parts and the muscle groups mapped to them. Exercises and videos are tagged from this list.
        'body_chart' => ['label' => 'Body chart', 'actions' => ['view', 'create', 'edit', 'delete']],
        // Customer portal: tap a muscle on the body chart to see its exercises (and, with my_videos.view, its videos)
        'my_body_chart' => ['label' => 'My body chart', 'actions' => ['view']],
        // Training videos (uploaded demo and workout videos). "publish" makes a video visible to members; new videos start unpublished.
        'videos' => ['label' => 'Training videos', 'actions' => ['view', 'create', 'edit', 'delete', 'publish']],
        // Customer portal: browse and watch the published training videos, and mark the ones I have watched
        'my_videos' => ['label' => 'My training videos', 'actions' => ['view', 'track']],
        // Trainer tools: assign exercises to customers, day by day
        // "all" = work with every customer; without it a trainer only reaches the customers assigned to them
        'schedules' => ['label' => 'Client schedules', 'actions' => ['view', 'create', 'edit', 'delete', 'all']],
        // Trainer tools: weekly schedules saved as templates and applied to other clients (copying one client's schedule to another needs only the schedule permissions)
        'schedule_templates' => ['label' => 'Schedule templates', 'actions' => ['view', 'create', 'delete']],
        // Trainer tools: read a client's weight and body measurements (read-only; only the customer logs them)
        'client_progress' => ['label' => 'Client progress', 'actions' => ['view']],
        // Trainer tools: staff-only notes about a client (session notes, injuries seen, goals reached); the client never sees them.
        // Everyone who works with the client reads all of its notes; a note is changed or deleted by its author, or by staff with "schedules.all".
        'client_notes' => ['label' => 'Client notes', 'actions' => ['view', 'create', 'edit', 'delete']],
        // Trainer tools: send a client a message (a reminder, some encouragement). It waits in the client's "My messages" and is emailed too.
        // Trainers only reach their own clients; everyone who works with the client sees what was sent.
        'client_messages' => ['label' => 'Client messages', 'actions' => ['view', 'create']],
        // Gym rules members read. Only active rules are shown to members. Deleting a rule keeps the penalties issued under it (with its title).
        'rules' => ['label' => 'Gym rules', 'actions' => ['view', 'create', 'edit', 'delete']],
        // Penalties issued to members. "create" issues one (with optional proof and fine), "waive" cancels one with a reason, "export" downloads the CSV.
        'penalties' => ['label' => 'Penalties', 'actions' => ['view', 'create', 'waive', 'export']],
        // Feedback and complaints members send. "reply" answers a member (emailed), "status" resolves, closes or reopens an item.
        'feedback' => ['label' => 'Feedback and complaints', 'actions' => ['view', 'reply', 'status']],
        // Customer portal: send feedback or a complaint, follow the replies
        'my_feedback' => ['label' => 'My feedback', 'actions' => ['view', 'create', 'reply']],
        // Customer portal: read the gym rules, see my penalties and proof, acknowledge them
        'my_rules' => ['label' => 'My gym rules and penalties', 'actions' => ['view', 'acknowledge']],
        // Announcements to many members at once (all members, members whose membership ends soon, ...): write, pick the audience,
        // send now or later, see how many received and read it. "create" writes, schedules and cancels announcements and saves templates.
        'broadcasts' => ['label' => 'Announcements', 'actions' => ['view', 'create']],
        // Customer portal: read the messages my trainer sent me
        'my_messages' => ['label' => 'My messages', 'actions' => ['view']],
        // Customer portal: my notifications (membership ending, class reminders, penalties, replies ...)
        'my_notices' => ['label' => 'My notifications', 'actions' => ['view']],
        // Trainer tools: a client's weekly diet plan (meals by day, with calories and macros). Trainers only reach their own clients.
        // "create" starts the plan and adds meals, "edit" changes a meal, "delete" removes a meal or the whole plan. The plan the member made for themselves is read-only for staff.
        'diet_plans' => ['label' => 'Client diet plans', 'actions' => ['view', 'create', 'edit', 'delete']],
        // Customer portal: my diet. "edit" = build my own plan, "complete" = tick off today's meals.
        'my_diet' => ['label' => 'My diet', 'actions' => ['view', 'edit', 'complete']],
        // Privacy. Customer portal: "export" downloads my own data, "delete_request" asks the gym to erase my account.
        'my_data' => ['label' => 'Privacy and my data', 'actions' => ['view', 'export', 'delete_request']],
        // Staff: members' requests to have their account erased. "erase" deletes their personal data for good.
        'data_requests' => ['label' => 'Account deletion requests', 'actions' => ['view', 'erase']],
        // Customer portal: see my own weekly schedule and tick off today's exercises.
        // "edit" = add my own exercises from the library to my week (never changes what a trainer assigned).
        'my_schedule' => ['label' => 'My schedule', 'actions' => ['view', 'complete', 'edit']],

        // Membership plans on offer (price, duration, benefits)
        'plans' => ['label' => 'Membership plans', 'actions' => ['view', 'create', 'edit', 'delete']],
        // Discount codes customers enter at checkout (or staff enter when selling at the desk)
        'promo_codes' => ['label' => 'Promo codes', 'actions' => ['view', 'create', 'edit', 'delete']],
        // Selling / renewing / cancelling a plan for a customer
        // "freeze" pauses a membership for a while and pushes its end date back by the same number of days
        // "extend" gives extra days on top of the end date, with a recorded reason (the manager's override of the automatic expiry)
        'memberships' => ['label' => 'Memberships', 'actions' => ['view', 'create', 'edit', 'delete', 'freeze', 'extend']],
        // Customer portal: see my own membership, take a free trial (once), switch auto-renew on or off, ask the gym to pause, cancel or refund
        'my_membership' => ['label' => 'My membership', 'actions' => ['view', 'trial', 'auto_renew', 'request']],
        // Members' requests to pause or cancel a membership, or to be refunded. Approving one also needs the permission for the thing itself.
        'membership_requests' => ['label' => 'Membership requests', 'actions' => ['view', 'decide']],

        // Money received (cash at the desk and online): list and receipts
        // "refund" pays money back (online payments go back through Razorpay) and can cancel the membership with it
        'payments' => ['label' => 'Payments', 'actions' => ['view', 'refund']],
        // Customer portal: my receipts, and paying for a plan online
        'my_payments' => ['label' => 'My payments', 'actions' => ['view', 'pay']],

        // Trainer tools: a customer's goals, body measurements and limitations, and exercise suggestions
        'fitness_profiles' => ['label' => 'Customer fitness profiles', 'actions' => ['view', 'edit']],
        // Sensitive: lets staff see a customer's menstrual-cycle phase (only if the customer opted in)
        'cycle' => ['label' => 'Cycle data (sensitive)', 'actions' => ['view']],
        // Customer portal: my own fitness profile and cycle tracking
        'my_fitness' => ['label' => 'My fitness profile', 'actions' => ['view', 'edit']],

        // Front desk: check members in and out, see who is inside, review visit history.
        // "override" lets staff admit someone whose membership is not valid (reason is recorded).
        'attendance' => ['label' => 'Attendance', 'actions' => ['view', 'create', 'edit', 'delete', 'override']],
        // Emergency switches: block all members, sign everybody out, maintenance mode, a notice on every page. "edit" also lets someone through during maintenance.
        'controls' => ['label' => 'Global controls', 'actions' => ['view', 'edit']],
        // Where the gym is, the geo-fence around it and the limit on one visit ("Location and access")
        'location' => ['label' => 'Location and access', 'actions' => ['view', 'edit']],
        // Customer portal: the page reports the member's position so the server can tell if they are at the gym
        'my_location' => ['label' => 'Report my position', 'actions' => ['report']],
        // Customer portal: my own visit history and streak
        'my_attendance' => ['label' => 'My attendance', 'actions' => ['view']],

        // Group classes: what is on offer and the dated sessions (timetable)
        'classes' => ['label' => 'Classes', 'actions' => ['view', 'create', 'edit', 'delete']],
        // Class rosters: see who booked, add or remove a member, mark who came
        'bookings' => ['label' => 'Class bookings', 'actions' => ['view', 'create', 'edit']],
        // Trainer tools: the classes I teach (the class's trainer is me). "manage" = add sessions to the timetable, change a session's places, cancel a session.
        'teaching' => ['label' => 'Classes I teach', 'actions' => ['view', 'manage']],
        // Customer portal: the timetable, and booking / cancelling my own places
        'my_bookings' => ['label' => 'My class bookings', 'actions' => ['view', 'book']],

        // Customer portal: log my weight and body measurements and see how they change over time
        'my_progress' => ['label' => 'My progress', 'actions' => ['view', 'edit']],

        // Business reports: revenue, memberships, attendance and class numbers over a date range
        // "schedule" switches the weekly summary email on and off.
        'reports' => ['label' => 'Reports', 'actions' => ['view', 'schedule']],

        // Permanent record of who did what. Sensitive, so no role gets it by default (super-admin sees it).
        'audit' => ['label' => 'Audit log', 'actions' => ['view']],
    ],

    // Defaults applied when a role (or a new permission) is first seeded.
    // super-admin always receives every permission (and bypasses all checks).
    'roles' => [
        'super-admin' => ['*'],
        'admin' => [
            'users.view', 'users.create', 'users.edit', 'users.delete', 'users.block',
            'kyc.view', 'kyc.review',
            'roles.view',
            'exercises.view', 'exercises.create', 'exercises.edit', 'exercises.delete',
            'body_chart.view', 'body_chart.create', 'body_chart.edit', 'body_chart.delete',
            'videos.view', 'videos.create', 'videos.edit', 'videos.delete', 'videos.publish',
            'schedules.view', 'schedules.create', 'schedules.edit', 'schedules.delete', 'schedules.all',
            'schedule_templates.view', 'schedule_templates.create', 'schedule_templates.delete',
            'client_progress.view',
            'client_notes.view', 'client_notes.create', 'client_notes.edit', 'client_notes.delete',
            'client_messages.view', 'client_messages.create',
            'diet_plans.view', 'diet_plans.create', 'diet_plans.edit', 'diet_plans.delete',
            'rules.view', 'rules.create', 'rules.edit', 'rules.delete',
            'penalties.view', 'penalties.create', 'penalties.waive', 'penalties.export',
            'feedback.view', 'feedback.reply', 'feedback.status',
            'broadcasts.view', 'broadcasts.create',
            'plans.view', 'plans.create', 'plans.edit', 'plans.delete',
            'promo_codes.view', 'promo_codes.create', 'promo_codes.edit', 'promo_codes.delete',
            'memberships.view', 'memberships.create', 'memberships.edit', 'memberships.delete', 'memberships.freeze', 'memberships.extend',
            'payments.view', 'payments.refund',
            'membership_requests.view', 'membership_requests.decide',
            'data_requests.view', 'data_requests.erase',
            // Admins run the front desk, so they don't get 'cycle.view' by default.
            'fitness_profiles.view', 'fitness_profiles.edit',
            'attendance.view', 'attendance.create', 'attendance.edit', 'attendance.delete', 'attendance.override',
            'location.view', 'location.edit',
            'controls.view', 'controls.edit',
            'classes.view', 'classes.create', 'classes.edit', 'classes.delete',
            'bookings.view', 'bookings.create', 'bookings.edit',
            'reports.view', 'reports.schedule',
        ],
        'trainer' => [
            'exercises.view', 'exercises.create', 'exercises.edit',
            // Trainers add and fix videos; an admin reviews and publishes them.
            'videos.view', 'videos.create', 'videos.edit',
            'schedules.view', 'schedules.create', 'schedules.edit', 'schedules.delete',
            'schedule_templates.view', 'schedule_templates.create', 'schedule_templates.delete',
            'client_progress.view',
            'client_notes.view', 'client_notes.create', 'client_notes.edit',
            'client_messages.view', 'client_messages.create',
            'diet_plans.view', 'diet_plans.create', 'diet_plans.edit', 'diet_plans.delete',
            // Trainers can read the rules; penalties are issued by the front desk (admin).
            'rules.view',
            'fitness_profiles.view', 'fitness_profiles.edit', 'cycle.view',
            'attendance.view',
            'classes.view', 'bookings.view', 'bookings.edit',
            'teaching.view', 'teaching.manage',
            // Trainers can see their clients' memberships (read-only: no selling, editing, freezing or amounts paid).
            'memberships.view',
        ],
        'customer' => [
            // The weekly schedule the trainer builds, with tick-off for today's exercises.
            'my_schedule.view', 'my_schedule.complete', 'my_schedule.edit',
            'my_videos.view', 'my_videos.track',
            'my_body_chart.view',
            'my_data.view', 'my_data.export', 'my_data.delete_request',
            'my_messages.view',
            'my_notices.view',
            'my_diet.view', 'my_diet.edit', 'my_diet.complete',
            'my_rules.view', 'my_rules.acknowledge',
            'my_feedback.view', 'my_feedback.create', 'my_feedback.reply',
            'my_membership.view', 'my_membership.trial', 'my_membership.auto_renew', 'my_membership.request',
            'my_payments.view', 'my_payments.pay',
            'my_fitness.view', 'my_fitness.edit',
            'my_attendance.view',
            'my_location.report',
            'my_bookings.view', 'my_bookings.book',
            'my_progress.view', 'my_progress.edit',
        ],
    ],

    'two_factor' => [
        // When true, people holding one of the roles below must set up two-step login before they can use the site.
        // Off by default so local development and the demo accounts keep working with just a password.
        // Switch on in production with GYM_ENFORCE_2FA=true.
        'enforce' => (bool) env('GYM_ENFORCE_2FA', false),
        'required_roles' => ['super-admin', 'admin'],
        // How long someone has to enter their code after typing the right password.
        'challenge_minutes' => 10,
        // Name shown inside the authenticator app.
        'issuer' => env('APP_NAME', 'Gym'),
    ],

    'kyc' => [
        // When true (default), people who sign up on the website wait for staff approval before the member area opens.
        // Set GYM_KYC_REQUIRED=false to approve every new sign-up automatically. Accounts staff create are always approved.
        'required' => (bool) env('GYM_KYC_REQUIRED', true),
        // When true (default), a member must fill in the sign-up details (ID proof, photo, signature, emergency contact,
        // married status, biometric consent) before staff can approve them. Set GYM_KYC_DOCUMENTS_REQUIRED=false to approve without them.
        'documents_required' => (bool) env('GYM_KYC_DOCUMENTS_REQUIRED', true),
    ],

    'attendance' => [
        // A visit left open longer than this (someone forgot to check out) no longer counts as "inside now"
        // and never blocks the next check-in.
        'max_visit_hours' => (int) env('GYM_MAX_VISIT_HOURS', 12),
    ],

    // Printed on receipts. Fill these in .env before the first real sale.
    'business' => [
        'name' => env('GYM_BUSINESS_NAME', env('APP_NAME', 'Gym')),
        'address' => env('GYM_BUSINESS_ADDRESS', ''),
        'phone' => env('GYM_BUSINESS_PHONE', ''),
        'email' => env('GYM_BUSINESS_EMAIL', ''),
        // Leave empty if the gym is not GST-registered; it is then not printed.
        'gstin' => env('GYM_BUSINESS_GSTIN', ''),
        // Receipt numbers look like RCPT-2026-000123.
        'receipt_prefix' => env('GYM_RECEIPT_PREFIX', 'RCPT'),
    ],

    'videos' => [
        // Largest video upload in megabytes. The server's own limits (php.ini upload_max_filesize and post_max_size) must be at least this big.
        'max_mb' => (int) env('GYM_VIDEO_MAX_MB', 40),
        'thumbnail_max_mb' => 2,
    ],

    'freeze' => [
        // Shortest and longest single freeze, and the most days one membership may be frozen in total.
        'min_days' => (int) env('GYM_FREEZE_MIN_DAYS', 3),
        'max_days_per_freeze' => (int) env('GYM_FREEZE_MAX_DAYS_PER_FREEZE', 30),
        'max_days_total' => (int) env('GYM_FREEZE_MAX_DAYS_TOTAL', 30),
    ],

    'reminders' => [
        // Email a member this many days before the membership ends (each is sent at most once per end date).
        'days_before' => array_values(array_filter(array_map('intval', explode(',', (string) env('GYM_REMINDER_DAYS', '7,3,1'))))),
        // Time of day the reminders go out (the scheduler must be running, see docs/DEPLOYMENT.md).
        'send_at' => env('GYM_REMINDER_TIME', '09:00'),
    ],

    'classes' => [
        // Cancelling later than this many hours before the start is recorded as a late cancellation (staff can see it).
        'late_cancel_hours' => (int) env('GYM_CLASS_LATE_CANCEL_HOURS', 2),
        // How far ahead members can see and book sessions.
        'booking_window_days' => (int) env('GYM_CLASS_BOOKING_WINDOW_DAYS', 14),
        // Email a booked member this many hours before the session starts (needs the scheduler, see docs/DEPLOYMENT.md).
        'reminder_hours_before' => (int) env('GYM_CLASS_REMINDER_HOURS', 2),
        // Most weekly repeats the "add sessions" form may create at once.
        'max_repeat_weeks' => 12,
    ],

    // Shown before prices. Set GYM_CURRENCY in .env to change it (e.g. "$", "€").
    'currency' => env('GYM_CURRENCY', '₹'),

    // Password used for the demo accounts created by the seeder.
    'seed_password' => env('SEED_PASSWORD', 'password'),

];
