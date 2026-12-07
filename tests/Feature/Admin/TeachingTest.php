<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Notifications\ClassSessionCancelledNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

/** A trainer manages the classes they teach: sessions, places, cancelling (T4). */
class TeachingTest extends RbacTestCase
{
    private User $trainer;

    private GymClass $mine;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 18 Nov 2026.
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00', config('app.timezone')));

        $this->trainer = $this->userWithRole(RoleName::Trainer);
        $this->mine = GymClass::factory()->create(['name' => 'Morning Yoga', 'trainer_id' => $this->trainer->id, 'capacity' => 10, 'duration_minutes' => 45]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function theirs(): GymClass
    {
        return GymClass::factory()->create(['name' => 'Spin Class', 'trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);
    }

    private function makeSession(GymClass $class, string $start, array $overrides = []): ClassSession
    {
        $at = Carbon::parse($start, config('app.timezone'));

        return ClassSession::factory()->create($overrides + ['gym_class_id' => $class->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour()]);
    }

    private function book(ClassSession $session, ?User $customer = null, string $status = ClassBooking::BOOKED): User
    {
        $customer ??= $this->customer();
        ClassBooking::create(['class_session_id' => $session->id, 'customer_id' => $customer->id, 'status' => $status, 'queued_at' => now()]);

        return $customer;
    }

    // ---- looking ------------------------------------------------------------------------------

    public function test_the_list_shows_only_the_classes_the_trainer_teaches(): void
    {
        $this->makeSession($this->mine, '2026-11-20 07:00');
        $this->makeSession($this->mine, '2026-11-27 07:00');
        GymClass::factory()->create(['name' => 'Pilates Pause', 'trainer_id' => $this->trainer->id]);
        $this->theirs();
        GymClass::factory()->create(['name' => 'Nobody Teaches This', 'trainer_id' => null]);

        $this->actingAs($this->trainer)->get(route('admin.teaching.index'))
            ->assertOk()
            ->assertSee('Morning Yoga')->assertSee('Fri, 20 Nov · 07:00')->assertSee('2 coming up')
            ->assertSee('Pilates Pause')->assertSee('No sessions coming up')
            ->assertDontSee('Spin Class')->assertDontSee('Nobody Teaches This');
    }

    public function test_a_trainer_with_no_classes_is_told_what_to_do(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('admin.teaching.index'))
            ->assertOk()->assertSee('No class is assigned to you yet');
    }

    public function test_the_class_page_shows_upcoming_and_recent_sessions_with_bookings(): void
    {
        $soon = $this->makeSession($this->mine, '2026-11-20 07:00');
        $this->book($soon);
        $this->book($soon);
        $this->book($soon, null, ClassBooking::WAITLISTED);
        $this->makeSession($this->mine, '2026-11-27 07:00', ['cancelled_at' => now(), 'cancel_reason' => 'Studio closed']);
        $past = $this->makeSession($this->mine, '2026-11-16 07:00');
        $this->book($past, null, ClassBooking::ATTENDED);

        $this->actingAs($this->trainer)->get(route('admin.teaching.show', $this->mine))
            ->assertOk()
            ->assertSee('Morning Yoga')->assertSee('45 min')
            ->assertSee('2/10 booked')->assertSee('1 waiting')
            ->assertSee('Cancelled: Studio closed')
            ->assertSee('Recent sessions')->assertSee('1 booked · 1 came')
            ->assertSee(route('admin.sessions.show', $soon), false);
    }

    public function test_a_class_someone_else_teaches_is_a_404(): void
    {
        $other = $this->theirs();
        $session = $this->makeSession($other, '2026-11-20 09:00');
        $unassigned = GymClass::factory()->create(['trainer_id' => null]);

        $this->actingAs($this->trainer)->get(route('admin.teaching.show', $other))->assertNotFound();
        $this->actingAs($this->trainer)->get(route('admin.teaching.show', $unassigned))->assertNotFound();
        $this->actingAs($this->trainer)->post(route('admin.teaching.sessions.store', $other), ['date' => '2026-11-25', 'time' => '09:00', 'weeks' => 1])->assertNotFound();
        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.capacity', $session), ['capacity' => 5])->assertNotFound();
        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.cancel', $session))->assertNotFound();

        $this->assertSame(1, ClassSession::where('gym_class_id', $other->id)->count());
        $this->assertNull($session->fresh()->capacity);
        $this->assertNull($session->fresh()->cancelled_at);
    }

    // ---- adding sessions ----------------------------------------------------------------------

    public function test_a_trainer_can_add_one_session_or_a_weekly_run(): void
    {
        $this->actingAs($this->trainer)->post(route('admin.teaching.sessions.store', $this->mine), ['date' => '2026-11-25', 'time' => '07:30', 'weeks' => 3])
            ->assertRedirect(route('admin.teaching.show', $this->mine))->assertSessionHas('success', 'Added 3 sessions.');

        $sessions = $this->mine->sessions()->orderBy('starts_at')->get();

        $this->assertSame(['2026-11-25 07:30', '2026-12-02 07:30', '2026-12-09 07:30'], $sessions->map(fn ($s) => $s->starts_at->format('Y-m-d H:i'))->all());
        // The length comes from the class (45 minutes).
        $this->assertSame('08:15', $sessions->first()->ends_at->format('H:i'));
    }

    public function test_adding_the_same_session_twice_skips_it(): void
    {
        $this->makeSession($this->mine, '2026-11-25 07:30');

        $this->actingAs($this->trainer)->post(route('admin.teaching.sessions.store', $this->mine), ['date' => '2026-11-25', 'time' => '07:30', 'weeks' => 2])
            ->assertSessionHas('success', 'Added 1 session (1 already existed).');

        $this->assertSame(2, $this->mine->sessions()->count());
    }

    public function test_a_first_session_in_the_past_or_an_inactive_class_is_refused(): void
    {
        $this->actingAs($this->trainer)->post(route('admin.teaching.sessions.store', $this->mine), ['date' => '2026-11-18', 'time' => '09:00', 'weeks' => 1])
            ->assertSessionHasErrors(['time' => 'The first session must start in the future.']);

        $this->mine->update(['is_active' => false]);

        $this->actingAs($this->trainer)->post(route('admin.teaching.sessions.store', $this->mine), ['date' => '2026-11-25', 'time' => '09:00', 'weeks' => 1])
            ->assertSessionHasErrors('time');
        $this->actingAs($this->trainer)->get(route('admin.teaching.show', $this->mine))->assertDontSee('Add to the timetable')->assertSee('Inactive');

        $this->assertSame(0, $this->mine->sessions()->count());
    }

    public function test_the_session_form_is_checked(): void
    {
        $base = ['date' => '2026-11-25', 'time' => '07:30', 'weeks' => 1];
        $this->actingAs($this->trainer);

        $this->post(route('admin.teaching.sessions.store', $this->mine), ['weeks' => 99] + $base)->assertSessionHasErrors('weeks');
        $this->post(route('admin.teaching.sessions.store', $this->mine), ['weeks' => 0] + $base)->assertSessionHasErrors('weeks');
        $this->post(route('admin.teaching.sessions.store', $this->mine), ['time' => 'late'] + $base)->assertSessionHasErrors('time');
        $this->post(route('admin.teaching.sessions.store', $this->mine), ['date' => '2020-01-01'] + $base)->assertSessionHasErrors('date');
        $this->assertSame(0, $this->mine->sessions()->count());
    }

    // ---- places and cancelling ----------------------------------------------------------------

    public function test_a_trainer_can_change_the_places_of_a_session(): void
    {
        $session = $this->makeSession($this->mine, '2026-11-20 07:00');
        $this->book($session);
        $this->book($session);

        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.capacity', $session), ['capacity' => 4])->assertSessionHas('success');
        $this->assertSame(4, $session->fresh()->capacity);

        // Back to the class default.
        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.capacity', $session), ['capacity' => ''])->assertSessionHas('success');
        $this->assertNull($session->fresh()->capacity);
    }

    public function test_places_cannot_go_below_whats_already_booked(): void
    {
        $session = $this->makeSession($this->mine, '2026-11-20 07:00');
        foreach (range(1, 3) as $i) {
            $this->book($session);
        }

        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.capacity', $session), ['capacity' => 2])
            ->assertSessionHasErrors('capacity_'.$session->id);

        $this->assertNull($session->fresh()->capacity);
    }

    public function test_a_waitlisted_member_is_promoted_when_places_go_up(): void
    {
        Notification::fake();
        $session = $this->makeSession($this->mine, '2026-11-20 07:00', ['capacity' => 1]);
        $this->book($session);
        // Only a member with a valid membership is promoted from the waitlist.
        $waiting = $this->customer();
        Membership::create(['customer_id' => $waiting->id, 'plan_id' => MembershipPlan::factory()->create()->id, 'starts_on' => '2026-11-01', 'ends_on' => '2026-12-31', 'amount_paid' => 1000, 'payment_method' => 'cash']);
        $this->book($session, $waiting, ClassBooking::WAITLISTED);

        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.capacity', $session), ['capacity' => 2]);

        $this->assertSame(ClassBooking::BOOKED, ClassBooking::where('customer_id', $waiting->id)->value('status'));
    }

    public function test_cancelling_a_session_tells_the_people_booked(): void
    {
        Notification::fake();
        $session = $this->makeSession($this->mine, '2026-11-20 07:00');
        $booked = $this->book($session);
        $waiting = $this->book($session, null, ClassBooking::WAITLISTED);

        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.cancel', $session), ['reason' => 'Trainer unwell'])
            ->assertSessionHas('success', 'Session cancelled. 2 members told by email.');

        $session->refresh();
        $this->assertNotNull($session->cancelled_at);
        $this->assertSame('Trainer unwell', $session->cancel_reason);
        Notification::assertSentTo($booked, ClassSessionCancelledNotification::class);
        Notification::assertSentTo($waiting, ClassSessionCancelledNotification::class);
    }

    public function test_a_session_that_has_started_cannot_be_cancelled(): void
    {
        $session = $this->makeSession($this->mine, '2026-11-18 09:00');

        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.cancel', $session))
            ->assertSessionHas('error');

        $this->assertNull($session->fresh()->cancelled_at);
    }

    // ---- permissions --------------------------------------------------------------------------

    public function test_view_only_trainers_see_the_sessions_but_no_forms(): void
    {
        Role::findByName('trainer')->revokePermissionTo('teaching.manage');
        $session = $this->makeSession($this->mine, '2026-11-20 07:00');

        $this->actingAs($this->trainer)->get(route('admin.teaching.show', $this->mine))
            ->assertOk()->assertSee('Fri, 20 Nov 2026')->assertDontSee('Add to the timetable')->assertDontSee('Cancel this session');

        $this->actingAs($this->trainer)->post(route('admin.teaching.sessions.store', $this->mine), ['date' => '2026-11-25', 'time' => '07:30', 'weeks' => 1])->assertForbidden();
        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.capacity', $session), ['capacity' => 3])->assertForbidden();
        $this->actingAs($this->trainer)->patch(route('admin.teaching.sessions.cancel', $session))->assertForbidden();
    }

    public function test_without_the_view_permission_the_pages_and_the_menu_link_are_gone(): void
    {
        $this->actingAs($this->trainer)->get(route('dashboard'))->assertSee(route('admin.teaching.index'), false);

        Role::findByName('trainer')->revokePermissionTo(['teaching.view', 'teaching.manage']);

        $this->actingAs($this->trainer)->get(route('admin.teaching.index'))->assertForbidden();
        $this->actingAs($this->trainer)->get(route('admin.teaching.show', $this->mine))->assertForbidden();
        $this->actingAs($this->trainer)->get(route('dashboard'))->assertDontSee(route('admin.teaching.index'), false);
    }

    public function test_customers_and_admins_without_the_permission_cannot_use_it(): void
    {
        $this->actingAs($this->customer())->get(route('admin.teaching.index'))->assertForbidden();
        // Admins run the classes from the Classes screens; they do not get "classes I teach" by default.
        $this->actingAs($this->admin())->get(route('admin.teaching.index'))->assertForbidden();
    }

    // ---- the admin screen still works ---------------------------------------------------------

    public function test_the_admin_class_screen_still_adds_sessions_and_reports_problems(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.classes.sessions.store', $this->mine), ['date' => '2026-11-25', 'time' => '07:30', 'weeks' => 2])
            ->assertRedirect(route('admin.sessions.index', ['class' => $this->mine->id]))->assertSessionHas('success', "Added 2 sessions of Morning Yoga.");

        $this->actingAs($admin)->post(route('admin.classes.sessions.store', $this->mine), ['date' => '2026-11-18', 'time' => '09:00', 'weeks' => 1])
            ->assertSessionHasErrors('time');

        $this->mine->update(['is_active' => false]);
        $this->actingAs($admin)->post(route('admin.classes.sessions.store', $this->mine), ['date' => '2026-12-25', 'time' => '09:00', 'weeks' => 1])
            ->assertSessionHas('error');
    }
}
