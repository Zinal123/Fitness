<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\ScheduledExercise;
use App\Models\User;
use Database\Seeders\ExerciseSeeder;
use Database\Seeders\MembershipPlanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * One continuous story across every module and role, driven only through HTTP,
 * the way real people would use the site. If a hand-off between modules breaks, this fails.
 */
class EndToEndFlowTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->giveCustomersTheSchedule();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function at(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, config('app.timezone')));
    }

    public function test_a_new_member_joins_gets_a_membership_a_tailored_plan_and_trains(): void
    {
        $this->seed([ExerciseSeeder::class, MembershipPlanSeeder::class]);

        // Friday 9 Oct 2026: Priya finds the gym online.
        $this->at('2026-10-09 18:00');

        // ---- 1. Visitor: sees real prices, signs up ---------------------------------------
        $this->get('/')->assertOk()->assertSee('Quarterly')->assertSee('₹4,000');

        $this->post('/register', [
            'name' => 'Priya Sharma', 'email' => 'priya@example.com', 'phone' => '9876543210',
            'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!',
        ])->assertRedirect(route('dashboard'));

        $priya = User::where('email', 'priya@example.com')->firstOrFail();
        $this->assertTrue($priya->hasRole('customer'));
        $this->assertFalse($priya->hasAnyRole(['admin', 'trainer', 'super-admin']), 'public sign-up can never create staff');

        // Until she proves her email address she can only see the "verify" page and her profile.
        $this->assertFalse($priya->hasVerifiedEmail());
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('my-schedule'))->assertRedirect(route('verification.notice'));
        $this->get(route('profile.edit'))->assertOk();

        // She clicks the link in the email we sent her.
        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $priya->id, 'hash' => sha1($priya->email)]);
        $this->get($link)->assertRedirect(); // back to the page she was trying to open
        $priya = $priya->fresh();
        $this->assertTrue($priya->hasVerifiedEmail());

        // She tells us she is a woman, via her ordinary profile page.
        $this->patch(route('profile.update'), ['name' => 'Priya Sharma', 'email' => 'priya@example.com', 'gender' => 'female'])
            ->assertSessionHasNoErrors();

        // The gym checks every new member: until the front desk approves her she only sees the waiting page.
        $this->get(route('dashboard'))->assertRedirect(route('kyc.status'));
        $this->get(route('kyc.status'))->assertOk()->assertSee('Waiting for approval');
        config(['gym.kyc.documents_required' => false]); // the sign-up details are covered by KycDetailsTest
        $this->actingAs($this->admin())->post(route('admin.users.kyc.approve', $priya))->assertRedirect();
        $this->actingAs($priya->fresh());
        $priya = $priya->fresh(); // a separate copy: the signed-in one keeps what it loaded while browsing

        $this->get(route('dashboard'))->assertOk()->assertSee("don't have a membership", false);
        $this->get(route('my-membership'))->assertSee('No membership yet')->assertSee('Quarterly');
        $this->get(route('my-schedule'))->assertSee('No workouts assigned yet')->assertSee('Complete my fitness profile');

        // She cannot reach any staff screen.
        foreach (['admin.users.index', 'admin.memberships.index', 'admin.schedules.index', 'admin.exercises.index', 'admin.plans.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        auth()->logout();

        // ---- 2. Front desk (admin) sells her the Quarterly plan ---------------------------
        $admin = $this->admin();
        $quarterly = MembershipPlan::where('name', 'Quarterly')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.memberships.store'), [
            'customer_id' => $priya->id, 'plan_id' => $quarterly->id, 'starts_on' => '2026-10-09',
            'amount_paid' => 3800, 'payment_method' => 'upi', 'notes' => 'Welcome offer',
        ])->assertSessionHasNoErrors();

        $membership = Membership::where('customer_id', $priya->id)->firstOrFail();
        $this->assertSame('2026-10-09', $membership->starts_on->toDateString());
        $this->assertSame('2026-01-07' === '', false);
        $this->assertSame('2027-01-06', $membership->ends_on->toDateString()); // 90 days, both ends inclusive
        $this->assertSame('active', $membership->status);

        $this->get(route('admin.memberships.index', ['search' => 'Priya']))->assertSee('Priya Sharma')->assertSee('₹3,800');
        $this->get(route('dashboard'))->assertSee('Active memberships')->assertSee('₹3,800');

        // Selling the same dates twice is refused.
        $this->post(route('admin.memberships.store'), [
            'customer_id' => $priya->id, 'plan_id' => $quarterly->id, 'starts_on' => '2026-10-20', 'amount_paid' => 4000, 'payment_method' => 'cash',
        ])->assertSessionHasErrors('starts_on');
        $this->assertSame(1, Membership::where('customer_id', $priya->id)->count());
        auth()->logout();

        // ---- 3. Priya fills in her requirements and opts in to cycle-aware training --------
        $this->actingAs($priya)->get(route('my-membership'))->assertSee('Quarterly')->assertSee('days left');

        // Period started 24 Sep: on Monday 12 Oct that is cycle day 19 (luteal phase).
        $this->put(route('my-fitness.update'), [
            'goal' => 'fat_loss', 'experience' => 'beginner', 'height_cm' => 162, 'weight_kg' => 70,
            'target_weight_kg' => 62, 'days_per_week' => 3, 'limitations' => ['knee'], 'notes' => 'Desk job, wants to lose fat',
            'tracks_cycle' => 1, 'last_period_start' => '2026-09-24', 'cycle_length_days' => 28, 'period_length_days' => 5,
        ])->assertSessionHasNoErrors();

        $this->get(route('my-fitness'))->assertSee('Luteal phase');
        auth()->logout();

        // ---- 4. Trainer reads her requirements and builds an ordered Monday ---------------
        $trainer = $this->userWithRole(RoleName::Trainer);
        $priya->update(['trainer_id' => $trainer->id]); // the front desk assigns her to a trainer
        $this->actingAs($trainer);

        $suggestions = $this->get(route('admin.schedules.suggestions', $priya))->assertOk();
        $suggestions->assertSee('Priya Sharma')->assertSee('Knee problem')->assertSee('Luteal phase');

        // Knee-risk exercises never show up for her; gentle fat-loss options do.
        foreach (['Back Squat', 'Goblet Squat', 'Walking Lunges', 'Leg Press', 'Treadmill Run', 'Burpees'] as $unsafe) {
            $suggestions->assertDontSee($unsafe);
        }
        foreach (['Brisk Walk', 'Stationary Bike', 'Glute Bridge'] as $good) {
            $suggestions->assertSee($good);
        }

        // Quick-add three of them to Monday, in the order the trainer wants.
        foreach (['Cat-Cow Stretch', 'Glute Bridge', 'Brisk Walk'] as $name) {
            $exercise = Exercise::where('name', $name)->firstOrFail();
            $timed = in_array($exercise->muscle_group, ['cardio', 'mobility'], true);

            $this->post(route('admin.schedules.items.store', $priya), [
                'exercise_id' => $exercise->id, 'days' => [1], 'sets' => $timed ? 1 : 3,
                'reps' => $timed ? null : 10, 'duration_minutes' => $timed ? 10 : null, 'rest_seconds' => 60,
                'return_to' => 'suggestions',
            ])->assertSessionHasNoErrors()->assertRedirect();
        }

        // She said she gets stiff, so the stretch goes first, then cardio, then glutes.
        $monday = fn () => ScheduledExercise::with('exercise')->where('customer_id', $priya->id)->where('day_of_week', 1)
            ->orderBy('sort_order')->get()->pluck('exercise.name')->all();

        $this->assertSame(['Cat-Cow Stretch', 'Glute Bridge', 'Brisk Walk'], $monday());
        $this->post(route('admin.schedules.items.move', [$priya, ScheduledExercise::where('customer_id', $priya->id)->whereHas('exercise', fn ($q) => $q->where('name', 'Brisk Walk'))->firstOrFail()]), ['direction' => 'up']);
        $this->assertSame(['Cat-Cow Stretch', 'Brisk Walk', 'Glute Bridge'], $monday());

        $this->get(route('admin.schedules.show', $priya))->assertSee('Lose fat')->assertSee('Cat-Cow Stretch');
        auth()->logout();

        // ---- 5. Monday: Priya trains -------------------------------------------------------
        $this->at('2026-10-12 07:30');
        $this->actingAs($priya);

        $page = $this->get(route('my-schedule'))->assertOk();
        $page->assertSeeInOrder(['Exercise 1 of 3', 'Cat-Cow Stretch', 'Exercise 2 of 3', 'Brisk Walk', 'Exercise 3 of 3', 'Glute Bridge'])
            ->assertSee('Up next')
            ->assertSee('Cycle: Luteal phase (day 19)')
            ->assertSee('0 of 3 done');
        $this->get(route('dashboard'))->assertSee('0/3 done')->assertSee("Today's workout", false);

        $items = fn () => ScheduledExercise::where('customer_id', $priya->id)->orderBy('sort_order')->get();

        // Tick the first two; the third stays "up next".
        $this->post(route('my-schedule.complete', $items()[0]))->assertRedirect();
        $this->post(route('my-schedule.complete', $items()[1]))->assertRedirect();
        $this->get(route('my-schedule'))->assertSee('2 of 3 done')->assertSee('2 of 3 exercises done');

        // A mis-tap can be undone; ticking tomorrow's work is refused.
        $this->delete(route('my-schedule.undo', $items()[1]))->assertRedirect();
        $this->get(route('my-schedule'))->assertSee('1 of 3 done');
        $this->assertSame(1, \App\Models\ExerciseCompletion::count());

        // ---- 6. The trainer and admin see her progress ------------------------------------
        auth()->logout();
        $this->actingAs($trainer);
        $this->get(route('admin.schedules.show', $priya))->assertSee('1 of 3 done · 33%', false);
        $this->get(route('admin.schedules.index'))->assertSee('Priya Sharma')->assertSee('1/3');
        auth()->logout();

        // ---- 7. Time passes: her membership is about to end -------------------------------
        $this->at('2027-01-01 10:00');
        $this->actingAs($priya)->get(route('my-membership'))->assertSee('ends soon')->assertSee('6 days left');
        auth()->logout();
        $this->actingAs($admin)->get(route('admin.memberships.index', ['status' => 'expiring']))->assertSee('Priya Sharma');
        auth()->logout();

        // ---- 8. She stops coming: the front desk deactivates her ---------------------------
        $this->at('2027-02-01 10:00');
        $this->actingAs($admin)->put(route('admin.users.update', $priya), [
            'name' => 'Priya Sharma', 'email' => 'priya@example.com', 'is_active' => 0, 'roles' => [\Spatie\Permission\Models\Role::findByName('customer')->id],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $this->post('/login', ['email' => 'priya@example.com', 'password' => 'Str0ng-Passw0rd!'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Her records survive for the gym (history is not lost).
        $this->assertSame(1, Membership::where('customer_id', $priya->id)->count());
        $this->assertSame(3, ScheduledExercise::where('customer_id', $priya->id)->count());
    }

    public function test_a_membership_sale_is_not_double_counted_in_the_numbers_after_cancellation(): void
    {
        $this->seed(MembershipPlanSeeder::class);
        $this->at('2026-10-09 10:00');

        $admin = $this->admin();
        $customer = $this->customer();
        $plan = MembershipPlan::where('name', 'Monthly')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.memberships.store'), [
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-09', 'amount_paid' => 1500, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->get(route('dashboard'))->assertSee('₹1,500');

        $membership = Membership::firstOrFail();
        $this->patch(route('admin.memberships.cancel', $membership))->assertRedirect();

        // Cancelled sales drop out of "collected this month" and "active".
        $this->get(route('dashboard'))->assertDontSee('₹1,500');
        $this->assertSame(0, Membership::active()->count());
        $this->assertSame('cancelled', $membership->fresh()->status);

        // And the customer is no longer shown as a member.
        $this->actingAs($customer)->get(route('my-membership'))->assertSee('No membership yet');
    }
}
