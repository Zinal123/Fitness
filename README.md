# FitPulse Gym — Laravel 10

Gym website with a public landing page, member sign-up and an admin panel built around **Users** and **Roles & Permissions** modules.

Stack: Laravel 10 · PHP 8.2 · Breeze (Blade + Tailwind + Alpine) · [spatie/laravel-permission](https://spatie.be/docs/laravel-permission) 6 · MySQL.

## Setup (XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP control panel.
2. Create an empty database named `fitness_gym` (phpMyAdmin → New → `fitness_gym`, collation `utf8mb4_unicode_ci`).
3. In this folder:

```bash
composer install
npm install && npm run build      # or `npm run dev` while developing
php artisan migrate --seed
php artisan storage:link          # needed for uploaded avatars
php artisan serve                 # http://127.0.0.1:8000
```

`.env` is preconfigured for XAMPP (`root`, no password, database `fitness_gym`). Change `APP_NAME` to rename the site.

### Demo accounts (password: `password`)

| Role        | Email                 |
|-------------|-----------------------|
| Super Admin | superadmin@gym.test   |
| Admin       | admin@gym.test        |
| Trainer     | trainer@gym.test      |
| Customer    | customer@gym.test     |

In the `local` environment the seeder also adds ~17 sample members. **Change the passwords (or set `SEED_PASSWORD`) before deploying anywhere public.**

## Exercise & schedule module

Trainers plan each customer's week; customers see it in their portal.

| Screen | Who | Permission |
|--------|-----|-----------|
| **Membership requests** (`/admin/membership-requests`, member: `/my-membership/requests`) – members ask to pause or cancel their membership, or for a refund; staff approve (which carries it out) or decline with a note | admin | `membership_requests.*` (member: `my_membership.request`) |
| **Global controls** (`/admin/controls`) – block all members, sign everybody out, maintenance mode, and a red emergency notice on every page (optionally also sent to every member) | admin | `controls.*` |
| **Location and access** (`/admin/location`) – the gym's position and radius (geo-fence), videos only at the gym, leaving the gym ends the visit, and the limit on one visit (2 hours by default) with a warning email and automatic check-out | admin | `location.*` (member: `my_location.report`) |
| **Body chart** (`/admin/body-chart`) – the body parts and the muscle groups mapped to them; the exercise and video lists and the suggestions follow it | admin | `body_chart.*` |
| **Exercise library** (`/admin/exercises`) – the catalogue of exercises (muscle group, equipment, how-to, video link, active flag) | trainer, admin | `exercises.*` |
| **Training videos** (`/admin/videos`) – upload a video (MP4, WebM or MOV, up to `GYM_VIDEO_MAX_MB`, default 40) with title, description, category (muscle group), difficulty, length, optional thumbnail and the exercise it shows; publish or hide it. New videos start hidden. Files sit on the private disk (`storage/app/videos`, included in the backup) and staff preview them through a logged-in stream. **Raise `upload_max_filesize` and `post_max_size` in php.ini (and the web server's body limit) to at least the same size, or bigger uploads fail.** Members watching them is not built yet | trainer (upload, edit), admin (also publish, delete) | `videos.*` |
| **Expired members** – once a customer's membership has ended (no running, paused or upcoming one, and the plan's grace days used up) every member page sends them to *My membership*; only My membership, My payments and the profile stay open. Members who never had a membership are not affected | customer | (automatic) |
| **Exercises by muscle** (`/my-body-chart`) – a front and back body drawing and the muscle list; tap one for its exercises and videos, with a warning on exercises that clash with an injury on the member's fitness profile | customer (on by default) | `my_body_chart.view` |
| **Build my own workout** (on `/my-schedule`) – add exercises from the library to my own week, after the trainer's; edit, reorder and remove my own only; injury clashes need a confirmation. Trainers see them read-only and they are not part of the trainer's plan (not copied, templated or counted) | customer (on by default) | `my_schedule.edit` |
| **Notifications** (`/my-notices`, and a bell in the top bar) – what the app emails about (membership ending, class reminders and changes, penalties, feedback replies, request answers ...) is kept for the member to read | customer (on by default) | `my_notices.view` |
| **Install on a phone** – the site can be added to the home screen (needs https); offline it shows a plain notice, and signed-in pages are never stored on the device | everyone | – |
| **Privacy and my data** (`/my-data`, staff: `/admin/data-requests`) – a member downloads their data as a ZIP, or asks for their account to be deleted; staff erase (type ERASE; cannot be undone) or decline. Payments and visit figures stay without name or contact details | customer / admin | `my_data.*`, `data_requests.*` |
| **My training videos** (`/my-videos`) – the published videos, filter by body part, difficulty, length and watched; watch in the page; *Mark as watched* | customer (on by default) | `my_videos.view`, `my_videos.track` |
| **Client schedules** (`/admin/schedules`) – pick a customer, assign an exercise to one or many weekdays with sets / reps (or minutes) / rest / notes; edit, move or remove items. **A trainer sees only the customers assigned to them** (admins see everyone, with a *Trainer* column and a "No trainer yet" filter). Assign a trainer on the customer's **Edit user** page (*Assigned trainer*) | trainer, admin | `schedules.*` (`schedules.all` = every customer, admins by default) |
| **My classes** (`/admin/teaching`) – the classes a trainer teaches: coming-up sessions with bookings and roster link, add sessions to the timetable, change a session's places, cancel a session | trainer (own classes only) | `teaching.view`, `teaching.manage` |
| **Trainer dashboard** (`/dashboard` for the trainer role) – my clients, who is waiting for a plan, who trains today, clients who have not visited for 7+ days, my classes for the next 7 days | trainer | `schedules.view` (+ `attendance.view`, `classes.view` for those blocks) |
| **Copy or reuse a schedule** (panel on the client's schedule page) – copy another client's schedule, save one as a template, apply a template (add to, or replace, the trainer's plan; what the client added themselves is never copied or removed) | trainer (own clients), admin | `schedules.create` (+ `schedules.delete` to replace), `schedule_templates.*` |
| **Gym rules and penalties** (`/admin/rules`, `/admin/penalties`, and the *Penalties* tab on the member's page) – manage the rules; issue a penalty with optional fine and proof photo/PDF (private files); the member is emailed and acknowledges it in **Gym rules**; waive with a reason; filter and download CSV | admin (trainers read rules) | `rules.*`, `penalties.*` (member: `my_rules.*`) |
| **Feedback and complaints** (`/admin/feedback`, member: `/my-feedback`) – members send feedback or a complaint and follow the replies; staff filter the inbox, reply (the member is emailed) and set open / in progress / resolved / closed; texts are encrypted | admin | `feedback.*` (member: `my_feedback.*`) |
| **Diet plans** (`Diet plan` on the client's schedule page, and the *Diet plan* tab on the member's page) – a weekly meal plan per client with calories and macros; the client sees it in **My diet** and ticks off today's meals, and can build their own plan (staff see it read-only) | trainer (own clients), admin | `diet_plans.*` (client: `my_diet.*`) |
| **Announcements** (`/admin/broadcasts`, menu *Announcements*) – one message to many members at once: pick an audience (all, active, ending soon, ended, never joined, one trainer's clients), send now or later, optionally by email; saved templates; reached / emailed / read numbers | admin | `broadcasts.view/create` |
| **Messages to a client** (`Message` on the client's schedule page) – a reminder or some encouragement, kept in the client's *My messages* inbox and emailed; ready-made starter texts; shows read / not read | trainer (own clients), admin | `client_messages.view/create` (client: `my_messages.view`) |
| **Sign-up approvals** (`/admin/kyc`, and an approval panel on the member's page) – new sign-ups wait for approval; staff see the member's sign-up details (ID proof, photo, signature, emergency contact, married status, biometric consent; files private) and approve, or reject with a reason the member sees; the member fixes their details and sends it again (`GYM_KYC_REQUIRED=false` switches approval off, `GYM_KYC_DOCUMENTS_REQUIRED=false` approves without the details) | admin | `kyc.view`, `kyc.review` |
| **Client notes** (`/admin/schedules/{customer}/notes`, and the latest three on the client's schedule page) – session notes, injuries seen, goals reached; staff only, stored encrypted | trainer (own clients), admin | `client_notes.*` |
| **Client visits** (`/admin/schedules/{customer}/attendance`, button *View visits*; also a *Last visit* column in Client schedules) – streak, visits per week, visit list and a warning for clients who stopped coming, read-only | trainer (own clients), admin | `attendance.view` |
| **Client progress** (`/admin/schedules/{customer}/progress`, button *View progress* on the schedule page) – the client's weight and measurements with the same charts and history the customer sees, read-only | trainer (own clients), admin | `client_progress.view` |
| **My schedule** (`/my-schedule`) – day tabs (Mon–Sun), opens on today; also a "Today's workout" card on the dashboard | **on for customers by default** (untick `my_schedule.view` / `my_schedule.complete` for the Customer role in Roles to hide it); trainers and admins plan schedules in Client schedules | `my_schedule.view` |

## Attendance (front desk)

| Screen | Who | Permission |
|--------|-----|-----------|
| **Attendance** (`/admin/attendance`) – search a member by name / phone / email, see their membership at a glance, **Check in** / **Check out**; "Inside now" list; any day's visits; delete a wrong record | admin (full), trainer (view only) | `attendance.view / create / edit / delete / override` |
| **My attendance** (`/my-attendance`) – visits this week / month / all time, day streak, visit history, "you checked in today" | customer | `my_attendance.view` |

* **Rules at the door:** only customers; nobody can be checked in twice while still inside; they need a running membership (today must fall between its first and last day) and an active account. Otherwise the desk sees why: *No membership*, *Membership expired on…*, *starts on…*, *cancelled*, *account deactivated*.
* **Override:** staff holding `attendance.override` (admins by default) can **Admit anyway** — a reason is mandatory and is stored and shown with the visit (and counted in "Admitted by override"). Without the permission the screen says "Ask a manager".
* **Forgotten check-outs:** a visit left open for more than `GYM_MAX_VISIT_HOURS` (default 12) no longer counts as "inside" and never blocks the next check-in; it shows as *no check-out*.
* **Streak** = consecutive days with a visit up to today (still alive if the last visit was yesterday).
* Dashboard: staff see "Inside the gym now" / "Visits today"; customers see "Today at the gym". Trainers see a customer's *last gym visit* on the schedule page.
* Not included yet: self check-in by QR code, automatic check-out, class capacity.

### Requirements-based suggestions (goals, body, injuries, cycle)

* **Customer's fitness profile** (customer: *My fitness profile*; trainer: *Edit requirements* on the customer's schedule page): main goal, experience, height / weight / target weight, days per week, injuries or conditions to plan around, notes. Needs `my_fitness.*` / `fitness_profiles.*`.
* **Exercise tags** (Exercise library → edit): intensity (low / moderate / high), difficulty, which goals it supports and which limitations it should be avoided with. The 30 starter exercises are tagged; tag your own so they get suggested.
* **Suggest exercises** (trainer, on the customer's schedule page): the system ranks the library for that customer and explains why. Rules: never above their experience level; never exercises tagged to avoid one of their limitations; hard exercises are hidden for heart / blood-pressure conditions and pregnancy; goal matches rank first; exercises already in the plan are skipped. Each suggestion has a one-click **Add** (pick the day). The trainer always decides; suggestions are a starting point.
* **Menstrual-cycle awareness (optional, opt-in):** a customer who can menstruate can turn on *Cycle-aware training* in their profile, enter the first day of their last period, cycle and period length (or mark the cycle irregular). The app estimates the phase (menstrual / follicular / ovulation window / luteal) and then:
  * suggests intensity that tends to suit the phase (e.g. lighter work while energy is low, harder sessions around peak energy) and lets the trainer preview another phase;
  * shows the customer the phase on **My schedule** for the day they are viewing, with a "lower the weight or do fewer sets if your energy is low" hint on hard exercises;
  * shows a 4-week phase outlook, and a **My period started today** button to keep it accurate.
* **Privacy of cycle data:** it is entered and edited by the customer only; trainers can view it only with the `cycle.view` permission (trainers have it by default, admins do not) and only if the customer opted in; switching it off deletes it. It is never shown on the Users pages. Phases are estimates (ovulation ≈ 14 days before the next period), shown as guidance with hedged wording, not medical advice; irregular or out-of-date cycles get no phase estimate.
* Cycle tracking is hidden for users whose gender is set to *male* in their profile.

### Order of exercises within a day

* Each day is an ordered routine: **exercise 1, exercise 2, …**. New exercises are added to the end of the day.
* Trainers reorder on the customer's schedule page with the **▲ ▼** buttons next to each exercise (or set an exact **Position in the day** on the Edit page, which also works when moving an exercise to another day). Positions are always kept as 1, 2, 3 … with no gaps; removing an exercise closes the gap.
* Customers see "Exercise 1 of 4, 2 of 4 …" in that order, with an **Up next** highlight on the first exercise they haven't ticked yet (today's page only).

### Ticking off exercises (progress)

* On **My schedule** the customer taps **Mark done** next to each of *today's* exercises (and can undo a mis-tap the same day). Past days show **Done** or **Missed**; future days can't be ticked. Needs `my_schedule.complete`.
* The page and the dashboard show "x of y done" for today and for the current Mon–Sun week.
* Trainers see the same progress: a **Done this week** bar per customer in *Client schedules*, and a ✓ on each exercise plus a weekly % on the customer's page.
* Removing an exercise from a customer's plan also removes its tick history.

## Membership module

| Screen | Who | Permission |
|--------|-----|-----------|
| **Membership plans** (`/admin/plans`) – name, price, duration in days, benefits (one per line), active / "Popular" flags | admin | `plans.*` |
| **Memberships** (`/admin/memberships`) – sell or renew a plan to a customer, edit dates/payment, cancel, delete; filters for active / expiring in 7 days / upcoming / expired / cancelled | admin (trainers: view only, without amounts paid) | `memberships.*` |
| **My membership** (`/my-membership`) – plan, dates, days left with progress bar, renewal warning, history; shows the price list when nothing is running | customer | `my_membership.view` |

* Selling a plan: pick customer + plan + start date. The end date is computed (**inclusive**: a 30-day plan from the 1st ends on the 30th). "Amount received" defaults to the plan price and can be changed for discounts; the amount and method (cash / UPI / card / bank transfer / other) are recorded. Staff record what was collected; members can also pay online (see below).
* Status is **derived from the dates** (upcoming / active / expired) plus a cancelled flag, so nothing needs a nightly job. A customer's memberships can't overlap; a renewal starts the day after the current one ends (the form suggests that date). Cancelled memberships don't block a new sale.
### Money, freezes and reminders (Phase 2.2)

| Screen | Who | Permission |
|--------|-----|-----------|
| **Payments** (`/admin/payments`) – every payment received (desk and online) with filters, totals by method, and a printable numbered **receipt** for each | admin | `payments.view` |
| **Freeze** (on the Memberships list) – pause a membership; the end date moves back by the frozen days; **End freeze now** gives unused days back | admin | `memberships.freeze` |
| **My payments** (`/my-payments`) – my receipts; **Buy / Renew online** buttons on My membership when Razorpay is set up | customer | `my_payments.view`, `my_payments.pay` |

* Every sale gets a payment row and a receipt number (`RCPT-2026-000123`); memberships that existed before are backfilled by the migration. Print/save as PDF from the browser. Receipt header details come from `GYM_BUSINESS_*` in `.env`. Numbers are unique and increasing but not guaranteed gap-free.
* **Online payment (Razorpay)** is on only when `RAZORPAY_KEY_ID` / `RAZORPAY_KEY_SECRET` are set. The server decides the price, verifies Razorpay's signature before creating the membership, and a signed webhook (`/webhooks/razorpay`) activates memberships when the member paid but never came back to the site. Members can pay online when nothing is running or in the last 14 days of their membership. Refunds are done in the Razorpay dashboard and the membership cancelled by staff. Setup steps: `docs/DEPLOYMENT.md` section 7.
* **Freeze** rules (`GYM_FREEZE_*`): 3 to 30 days at a time, 30 days in total per membership, must start today or later while the membership is running, can't overlap another freeze or the customer's next membership. A frozen member can't be checked in (the desk sees "frozen until…").
* **Expiry reminders:** `gym:send-expiry-reminders` runs daily at 09:00 (scheduler required) and emails members 7, 3 and 1 days before the end (`GYM_REMINDER_DAYS`). Each reminder goes out once per end date; renewed, frozen, cancelled, deactivated and unverified members are skipped. `--dry-run` lists who would be emailed. Email only; the notification class is ready for SMS/WhatsApp channels later.
* After upgrading an existing install: `php artisan migrate` and `php artisan db:seed --class=RolesAndPermissionsSeeder` (creates the new permissions and gives them to the right roles without touching your customisations).

### Promo codes and blocking people (admin panel, 2026-11-05)

* **Promo codes** (`/admin/promo-codes`, `promo_codes.*`, admin by default): percentage (with an optional "at most ₹…" cap) or fixed amount off, for one plan or all, optional first and last day, total uses and uses per customer, on/off. Customers type the code under a plan on *My membership*; staff type it in *Sell a membership* and press **Apply** to see the new amount (with a code, the server decides the amount, not the box). A use is recorded when the membership is created (online: when the payment is confirmed, so an abandoned checkout does not use up the code). A code that covers the whole price cannot be used online (Razorpay cannot charge nothing); sell it at the desk. Used codes cannot be deleted, only switched off.
* **Block / sign out of all devices** (user page, `users.block`, admin by default): *Block account* deactivates the account and signs it out everywhere; *Sign out of all devices* keeps the account but ends every sign-in (browser sessions stop at their next click, API tokens are deleted). Nobody can do this to themselves, and only super admins can do it to super admins. Needs `php artisan migrate` and `php artisan db:seed --class=RolesAndPermissionsSeeder` after upgrading.
* **Trial days, auto-renew and expiry rules** (2026-11-05): on each plan, *Free trial (days)* lets a member who never had a membership try it free, once (the member does it on *My membership*, staff with **Start free trial instead** on *Sell a membership*; no payment or receipt; marked "Trial"). *Grace period (days)* keeps the front desk admitting the member for that many days after the end date (the membership still shows as expired). **Extend** on the Memberships list (`memberships.extend`, admin by default) moves the last day later with a required reason, refuses days that clash with the next membership, and is written to the audit log. **Auto-renew** (`my_membership.auto_renew`, also on Edit membership) does not charge anyone by itself: Razorpay is used here as one-off orders, so with auto-renew on, the daily reminder email carries a ready-to-pay link for the next period (the normal online checkout) instead of the plain reminder. It only works when Razorpay is set up. Memberships end by themselves on their last day. Needs `php artisan migrate` and the permission seeder after upgrading.
* **Users list** now shows each customer's membership status and last login, and filters by membership (active, frozen, upcoming, expired, none).

### Progress tracking and reports (Phase 3.5)

| Screen | Who | Permission |
|--------|-----|-----------|
| **My progress** (`/my-progress`) – log weight, body fat, chest, waist, hips, arm and thigh on any day; a line chart per measurement with the change since the first entry, the target weight from the fitness profile, and a history table. A **progress card** with a mini trend sits on the customer dashboard | customer | `my_progress.view`, `my_progress.edit` |
| **Reports, more tabs** (`/admin/reports/promo`, `approvals`, `penalties`, `feedback`, `announcements`) – promo-code use, how long sign-ups wait for approval, penalties, feedback reply and resolve times, announcement delivery and reading; each with a CSV; plus a switch for a **weekly summary email** on Monday mornings | admin | `reports.view`, `reports.schedule` |
| **Reports** (`/admin/reports`) – pick a range (last 7 / 30 / 90 days, this month, last 12 months, or custom up to 366 days): money received (per day, or per month for long ranges) and by payment method, visits per day, busiest weekdays and hours, memberships sold by plan, members right now, class fill rate and no-shows. Every headline number is compared with the period of the same length before it. **Download payments (CSV)** gives the accountant one row per payment | admin | `reports.view` |

* Progress figures are personal: customers only ever see and delete their own, the audit log records that an entry changed but never the numbers, and one entry is kept per person per day (logging again that day replaces it). Trainers can read (not change) the figures of their own clients, and admins of everyone, with `client_progress.view`.
* Charts are drawn on the server as SVG (no chart library), have a hover readout and a "View as table" twin under each one.
* "Money received" counts payments with status paid, by the day they were paid. Refunds are not handled in the app yet, so they are not subtracted.
* After upgrading an existing install: `php artisan migrate`, `php artisan db:seed --class=RolesAndPermissionsSeeder` and `npm run build` (new screens use new styles). Local demo data: `php artisan db:seed --class=BodyMeasurementSeeder`.

### Group classes (Phase 3.1)

| Screen | Who | Permission |
|--------|-----|-----------|
| **Classes** (`/admin/classes`) – create classes (name, trainer, places, length) and add sessions: one date, or the same weekday and time repeated for up to 12 weeks | admin | `classes.*` |
| **Class timetable** (`/admin/class-sessions`) – sessions by day with places taken and waitlist; open one for its **roster**: add a member, cancel a place, mark who came or no-show, change that session's places, cancel the session | admin (trainers: view + mark attendance) | `classes.*`, `bookings.*` |
| **Book a class** (`/my-classes`) – the next 14 days of sessions; book, join the waitlist, cancel | customer | `my_bookings.view`, `my_bookings.book` |

* Any member whose membership covers the day of the session can book (no credits). Frozen, expired, cancelled and deactivated members cannot. No double bookings.
* A full session puts the member on the **waitlist**; when a place opens (cancellation, or more places) the longest-waiting eligible member is moved up and emailed. Members skipped because their membership lapsed stay on the list.
* Members can cancel until the session starts. Cancelling less than `GYM_CLASS_LATE_CANCEL_HOURS` (2) before the start is flagged **Late** on the roster. Cancelling a session releases everyone and emails them.
* Staff can mark attendance from one hour before the start; "Came" also logs a visit in Attendance when the member isn't already checked in.
* `gym:send-class-reminders` runs every 15 minutes (scheduler required) and emails booked members `GYM_CLASS_REMINDER_HOURS` (2) before the start, once per booking. `--dry-run` lists who would be emailed. Email only.
* After upgrading an existing install: `php artisan migrate` and `php artisan db:seed --class=RolesAndPermissionsSeeder`. Local demo data: `php artisan db:seed --class=GymClassSeeder`.

* Changing a plan's price later never alters past sales (they keep `amount_paid`). A plan that has been sold can't be deleted — mark it inactive.
* The public landing page's price list is read from the active plans. Currency symbol: `GYM_CURRENCY` in `.env` (default `₹`).
* Dashboard: admins see active memberships, expiring in 7 days and money collected this month; customers see their plan and days left.

### Weekly schedule notes

* The schedule is a **weekly repeating plan** (one row per customer / exercise / weekday). "Today" follows `APP_TIMEZONE` in `.env` (currently `Asia/Kolkata`) — change it if the gym is elsewhere.
* A customer can only ever read their own rows. Trainers can plan only the customers assigned to them (anyone else's customer answers 404); admins can plan any customer; schedules can only be created for users with the *customer* role.
* An exercise that is part of a schedule can't be deleted — mark it inactive instead (it disappears from the picker but existing schedules keep working).
* Upgrading an existing install: `php artisan migrate` then `php artisan db:seed`. New permissions are given to the roles listed in `config/gym.php`; permissions you already customised are left alone.

## How access control works

* Four system roles: **super-admin**, **admin**, **trainer**, **customer**. Public sign-ups always become *customer* and start as *waiting for approval* (see Sign-up approvals); trainers are created by an admin (Users → role *Trainer*).
* Permissions are named `module.action` (`users.view`, `roles.edit`, …) and defined in [config/gym.php](config/gym.php).
* **super-admin bypasses every permission check** (`Gate::before` in `AuthServiceProvider`). Policy rules such as "you can't delete yourself" still apply to everyone.
* Default permissions: *admin* → full Users, Exercises, Schedules, Plans and Memberships + view Roles; *trainer* → Exercises (no delete), Schedules (own clients only), client progress, customer fitness profiles and `cycle.view`; *customer* → `my_schedule.view`, `my_schedule.complete`, `my_membership.view`, `my_fitness.view`, `my_fitness.edit`. (*admin* also gets customer fitness profiles, but not `cycle.view`.) Change them in the UI at **Roles**.
* The sidebar, buttons and routes all follow the permissions, so a role only sees and can only use what it was granted.

### Safety rules built in

* Only super admins can see, edit, delete or assign the super-admin role.
* You cannot delete yourself, nor change your own roles or active status (no self lock-out).
* System roles can't be renamed/deleted; the super-admin role is immutable; roles still assigned to users can't be deleted.
* Permissions listed in `config/gym.php` are read-only in the UI (code depends on their names). Custom ones can be created, edited and deleted.
* Inactive users can't log in and are signed out if deactivated mid-session. Deleting a user is a soft delete and can be restored (Users → status filter *Deleted*).

## Adding a new module (e.g. membership plans)

1. Add it to `config/gym.php` → `'plans' => ['label' => 'Plans', 'actions' => ['view','create','edit','delete']]`.
2. `php artisan db:seed --class=RolesAndPermissionsSeeder` — creates the permissions, gives them to super-admin, leaves other roles untouched.
3. Create a policy (see `app/Policies/UserPolicy.php`), register it in `AuthServiceProvider`, call `$this->authorizeResource(...)` in the controller and wrap the sidebar link in `@can('plans.view')`.
4. Tick the new permissions on the roles that should have them (**Roles → Edit**).

## Security & going live (Phase 2.1)

Full step-by-step guide: **[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)**. Production settings template: `.env.production.example`.

| What | How it works |
|------|--------------|
| **Framework** | **Laravel 10** (as required for this project). Runs on PHP 8.2 or 8.3. See *Staying on Laravel 10* below for the security trade-off. |
| **Email verification** | New sign-ups must click the emailed link before using the portal (profile page stays open to fix a typo). Accounts created by staff are pre-verified. Changing your email re-triggers it. |
| **Passwords** | At least 10 characters with upper/lower case and a number; in production also rejected if found in known breaches. Sign-up, password reset and login attempts are rate-limited. |
| **Two-step login** | Authenticator-app codes (sidebar → *Two-step login*), 8 one-time recovery codes. `GYM_ENFORCE_2FA=true` makes it mandatory for super-admins and admins. Codes cannot be replayed; 5 wrong codes lock the step for 15 minutes. Lost phone: another admin resets it on the user's page, or `php artisan gym:2fa-reset <email>`. |
| **Encrypted health data** | Cycle details are stored as one encrypted block (app key). Two-step secrets are encrypted; recovery codes are stored only as hashes. **Keep `APP_KEY` safe: without it that data cannot be read, even from a backup.** |
| **Audit log** | Super-admin sidebar → *Audit log*: sign-ins and failures, user/role/permission/membership/plan changes, override admissions, deleted visits, and who viewed cycle data. Passwords, secrets and health values are never stored in it. Pruned after 2 years (`audit:prune`). |
| **Backups** | Nightly `backup:run` (01:30) of database + member photos + `.env`, AES-256 password-protected (`BACKUP_ARCHIVE_PASSWORD`), old ones tidied, health-checked daily. Needs the scheduler running (cron). Add an off-site disk via `BACKUP_DISKS`. A restore was tested into a scratch database. |
| **Browser protections** | Clickjacking/MIME-sniffing/referrer/permissions headers on every response, HSTS over HTTPS, `no-store` on signed-in pages. `TRUSTED_PROXIES` for load balancers (headers are ignored otherwise, so visitors cannot fake their address). |
| **Go-live checklist** | `php artisan gym:preflight` checks debug mode, HTTPS, mail, demo accounts, default passwords, 2FA, backups, database, storage, PHP version… (exit code 1 if something blocks launch; add `--strict` to fail on warnings too). |
| **First owner** | `php artisan gym:create-admin` (production seeding creates no demo accounts, prices or visits). |
| **Uptime** | `GET /up` → `{"status":"ok"}` or 503. |

### Staying on Laravel 10

The project is built and tested on **Laravel 10.50** and must stay there. The Laravel team stopped issuing security fixes for 10 in early 2025, so `composer audit` lists known framework advisories that will not be patched upstream. What that means here:

| Advisory | Does it apply? | What we do |
|----------|----------------|-----------|
| Debug page XSS | Only when `APP_DEBUG=true` | Production keeps `APP_DEBUG=false` (`gym:preflight` fails the launch otherwise). |
| CRLF injection in the `email` validation rule (CVE-2026-48019) | Sign-up, login, password reset, user forms | `RejectUnsafeEmailInput` middleware blanks any email value containing a line break or control character before validation. |
| Signed temporary URLs: path confusion | The email-verification link is a signed URL | Links carry the user id and an email hash and expire; keep the site on HTTPS behind a proper web server. Watch for a backport. |

Practical advice: run `composer audit` before every release, keep PHP and the server patched, keep the admin area behind two-step login (`GYM_ENFORCE_2FA=true`), and plan an upgrade to a supported Laravel version when the project owner decides. Every feature here uses the standard framework APIs, and the 365 tests pass on 10, so a later upgrade is mostly a version bump.

## Tests

```bash
php artisan test
```

Uses an in-memory SQLite database. 365 tests:

* `tests/Unit` – pure logic: money formatting, permission config, cycle-phase rules, membership status / days-left maths, plan labels, prescriptions, week dates, the exercise-ordering service.
* `tests/Feature/Admin` – every module (users, roles, permissions, exercises, schedules and ordering, ticking, memberships, fitness profiles / suggestions / cycle).
* `EndToEndFlowTest` – one story through every role: sign-up → membership sale → fitness profile → trainer suggestions → ordered plan → customer trains and ticks → progress → expiry → deactivation.
* `RouteSecurityAuditTest` – inspects **every route**: admin routes must require login + active account + a permission; guests are redirected; customers / trainers / admins are refused where they should be; only the expected public pages are unprotected. A new route added without protection fails this test.

Tests do not cover browser-side JavaScript (Alpine toggles, auto-filled amounts) or run against MySQL; check those by hand.

## Layout

| Path | Purpose |
|------|---------|
| `app/Http/Controllers/Admin/` | Users, Roles, Permissions controllers |
| `app/Http/Requests/Admin/` | Form requests (validation) |
| `app/Policies/` | Authorisation rules |
| `app/Services/UserService.php` | Create/update users, avatars, role sync |
| `app/Support/Rbac.php` | Helpers over `config/gym.php` |
| `database/seeders/` | Permissions, roles, demo users |
| `resources/views/admin/` | Admin UI |
