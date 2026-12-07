<?php

namespace Tests\Feature\Admin;

use App\Models\Exercise;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Models\MembershipPlan;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Carbon;

/** A member whose membership has run out only gets the renew screen (C5). */
class ExpiryLockoutTest extends RbacTestCase
{
    /** Pages that must be closed to an expired member. */
    private const LOCKED = ['dashboard', 'my-schedule', 'my-fitness', 'my-attendance', 'my-classes', 'my-videos', 'my-progress'];

    /** Pages an expired member needs to renew. */
    private const OPEN = ['my-membership', 'my-payments'];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function plan(int $grace = 0): MembershipPlan
    {
        return MembershipPlan::factory()->create(['name' => 'Plan '.MembershipPlan::count(), 'duration_days' => 30, 'grace_days' => $grace]);
    }

    private function membership(User $customer, string $start, string $end, array $overrides = [], ?MembershipPlan $plan = null): Membership
    {
        return Membership::create($overrides + [
            'customer_id' => $customer->id,
            'plan_id' => ($plan ?? $this->plan())->id,
            'starts_on' => $start,
            'ends_on' => $end,
            'amount_paid' => 1000,
            'payment_method' => 'cash',
        ]);
    }

    private function expiredMember(): User
    {
        $customer = $this->customer();
        $this->membership($customer, '2026-09-01', '2026-09-30');

        return $customer;
    }

    // ---- who is locked -----------------------------------------------------------------------

    public function test_an_expired_member_is_sent_to_the_renew_screen_from_every_other_member_page(): void
    {
        $customer = $this->expiredMember();

        foreach (self::LOCKED as $name) {
            $this->actingAs($customer)->get(route($name))
                ->assertRedirect(route('my-membership'));
        }

        $this->actingAs($customer)->get(route('my-membership'))->assertOk()->assertSee('Your membership has ended');
    }

    public function test_the_renew_screens_stay_open(): void
    {
        $customer = $this->expiredMember();

        foreach (self::OPEN as $name) {
            $this->actingAs($customer)->get(route($name))->assertOk();
        }

        $this->actingAs($customer)->get(route('profile.edit'))->assertOk();
    }

    public function test_actions_on_locked_pages_are_blocked_too(): void
    {
        $customer = $this->expiredMember();
        $item = ScheduledExercise::create(['customer_id' => $customer->id, 'trainer_id' => $this->admin()->id, 'exercise_id' => Exercise::factory()->create()->id, 'day_of_week' => 3, 'sort_order' => 1, 'sets' => 3, 'reps' => 10]);
        $video = Video::create(['title' => 'V', 'category' => 'legs', 'difficulty' => 'beginner', 'duration_seconds' => 60, 'video_path' => 'videos/x.mp4', 'video_mime' => 'video/mp4', 'video_size' => 1, 'is_published' => true, 'published_at' => now()]);

        $this->actingAs($customer)->post(route('my-schedule.complete', $item))->assertRedirect(route('my-membership'));
        $this->actingAs($customer)->post(route('my-progress.store'), ['measured_on' => '2026-11-18', 'weight_kg' => 70])->assertRedirect(route('my-membership'));
        $this->actingAs($customer)->post(route('my-videos.watched', $video))->assertRedirect(route('my-membership'));
        $this->actingAs($customer)->get(route('my-videos.stream', $video))->assertRedirect(route('my-membership'));
    }

    public function test_a_json_request_from_an_expired_member_gets_403(): void
    {
        $this->actingAs($this->expiredMember())->getJson(route('my-videos'))->assertForbidden();
    }

    public function test_the_menu_hides_the_member_pages_but_keeps_the_renew_ones(): void
    {
        $response = $this->actingAs($this->expiredMember())->get(route('my-membership'))->assertOk();

        $response->assertDontSee(route('my-videos'), false)->assertDontSee(route('my-schedule'), false)
            ->assertDontSee(route('my-classes'), false)->assertDontSee(route('my-progress'), false);
        $response->assertSee(route('my-membership'), false)->assertSee(route('my-payments'), false);
    }

    public function test_a_member_with_a_running_membership_is_not_locked(): void
    {
        $customer = $this->customer();
        $this->membership($customer, '2026-11-01', '2026-11-30');

        foreach (self::LOCKED as $name) {
            $this->actingAs($customer)->get(route($name))->assertOk();
        }
    }

    public function test_a_membership_that_ends_today_still_counts(): void
    {
        $customer = $this->customer();
        $this->membership($customer, '2026-10-20', '2026-11-18');

        $this->actingAs($customer)->get(route('my-videos'))->assertOk();
    }

    public function test_a_member_whose_membership_ended_yesterday_is_locked(): void
    {
        $customer = $this->customer();
        $this->membership($customer, '2026-10-19', '2026-11-17');

        $this->actingAs($customer)->get(route('my-videos'))->assertRedirect(route('my-membership'));
    }

    public function test_a_paused_membership_is_not_locked(): void
    {
        $customer = $this->customer();
        $membership = $this->membership($customer, '2026-11-01', '2026-12-10');
        MembershipFreeze::create(['membership_id' => $membership->id, 'starts_on' => '2026-11-15', 'ends_on' => '2026-11-25', 'days' => 11]);

        $this->actingAs($customer)->get(route('my-videos'))->assertOk();
    }

    public function test_a_renewal_that_starts_soon_keeps_the_member_in(): void
    {
        $customer = $this->customer();
        $this->membership($customer, '2026-10-01', '2026-11-16');
        $this->membership($customer, '2026-11-20', '2026-12-19');

        $this->actingAs($customer)->get(route('my-videos'))->assertOk();
    }

    public function test_the_plans_grace_period_keeps_the_member_in_until_it_runs_out(): void
    {
        $customer = $this->customer();
        $this->membership($customer, '2026-10-01', '2026-11-15', [], $this->plan(grace: 5));   // ended 3 days ago, 5 days of grace

        $this->actingAs($customer)->get(route('my-videos'))->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-11-21 10:00', config('app.timezone')));        // grace ended on the 20th
        $this->actingAs($customer)->get(route('my-videos'))->assertRedirect(route('my-membership'));
    }

    public function test_a_cancelled_membership_locks_but_nothing_at_all_does_not(): void
    {
        $cancelled = $this->customer();
        $this->membership($cancelled, '2026-11-01', '2026-11-30', ['cancelled_at' => now()]);
        $this->actingAs($cancelled)->get(route('my-videos'))->assertRedirect(route('my-membership'));

        // Someone who never bought anything has nothing to renew: they can still look around and pick a plan.
        $this->actingAs($this->customer())->get(route('my-videos'))->assertOk();
    }

    public function test_an_expired_trial_locks_like_any_other_membership(): void
    {
        $customer = $this->customer();
        $this->membership($customer, '2026-11-01', '2026-11-07', ['is_trial' => true]);

        $this->actingAs($customer)->get(route('my-videos'))->assertRedirect(route('my-membership'));
    }

    public function test_renewing_opens_everything_again_at_once(): void
    {
        $customer = $this->expiredMember();
        $this->actingAs($customer)->get(route('my-videos'))->assertRedirect(route('my-membership'));

        $this->membership($customer, '2026-11-18', '2026-12-17');

        $this->actingAs($customer)->get(route('my-videos'))->assertOk();
    }

    public function test_staff_are_never_locked_out(): void
    {
        $admin = $this->admin();
        $this->membership($admin, '2026-09-01', '2026-09-30');   // even with an old membership row

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }
}
