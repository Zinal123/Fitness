<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Exceptions\CheckInException;
use App\Models\Attendance;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\CheckInService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;

class AttendanceTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 7 Oct 2026, 10:00.
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function member(string $start = '2026-10-01', int $days = 30, array $user = []): User
    {
        $customer = $this->customer($user);
        $this->giveMembership($customer, $start, $days);

        return $customer;
    }

    private function giveMembership(User $customer, string $start, int $days = 30, array $extra = []): Membership
    {
        $plan = MembershipPlan::factory()->create(['duration_days' => $days]);
        $s = Carbon::parse($start);

        return Membership::create($extra + [
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'starts_on' => $s,
            'ends_on' => $s->copy()->addDays($days - 1), 'amount_paid' => 1500, 'payment_method' => 'cash',
        ]);
    }

    private function checkIn(User $customer, array $extra = [])
    {
        return $this->post(route('admin.attendance.check-in'), ['customer_id' => $customer->id] + $extra);
    }

    // ---- rules (service) --------------------------------------------------

    public function test_a_member_with_a_running_membership_can_check_in(): void
    {
        $member = $this->member();
        $desk = $this->admin();

        $visit = app(CheckInService::class)->checkIn($member, $desk);

        $this->assertSame($member->id, $visit->customer_id);
        $this->assertSame($desk->id, $visit->checked_in_by);
        $this->assertSame('2026-10-07 10:00:00', $visit->checked_in_at->format('Y-m-d H:i:s'));
        $this->assertFalse($visit->was_override);
        $this->assertNotNull($visit->membership_id, 'records which membership let them in');
        $this->assertNull($visit->checked_out_at);
    }

    public function test_the_last_day_of_a_membership_still_counts(): void
    {
        $member = $this->member('2026-09-08', 30); // 8 Sep - 7 Oct

        $this->assertNull(app(CheckInService::class)->problem($member));
    }

    #[DataProvider('blockedCases')]
    public function test_check_in_is_refused_without_a_valid_membership(string $scenario, string $expectedMessage): void
    {
        $customer = $this->customer();

        match ($scenario) {
            'none' => null,
            'expired' => $this->giveMembership($customer, '2026-08-01', 30),                       // ended 30 Aug
            'upcoming' => $this->giveMembership($customer, '2026-10-20', 30),
            'cancelled' => $this->giveMembership($customer, '2026-10-01', 30, ['cancelled_at' => now()]),
        };

        try {
            app(CheckInService::class)->checkIn($customer, $this->admin());
            $this->fail('should have been refused');
        } catch (CheckInException $e) {
            $this->assertStringContainsString($expectedMessage, $e->getMessage());
            $this->assertTrue($e->overridable, 'an admin could override this');
        }

        $this->assertSame(0, Attendance::count());
    }

    public static function blockedCases(): array
    {
        return [
            'no membership' => ['none', 'No membership'],
            'expired' => ['expired', 'expired on 30 Aug 2026'],
            'not started' => ['upcoming', 'starts 20 Oct 2026'],
            'cancelled' => ['cancelled', 'cancelled'],
        ];
    }

    public function test_deactivated_accounts_are_refused_even_with_a_membership(): void
    {
        $member = $this->member(user: ['is_active' => false]);

        $this->expectException(CheckInException::class);
        $this->expectExceptionMessage('deactivated');

        app(CheckInService::class)->checkIn($member, $this->admin());
    }

    public function test_only_customers_can_be_checked_in(): void
    {
        $this->expectException(CheckInException::class);
        $this->expectExceptionMessage('not a customer');

        app(CheckInService::class)->checkIn($this->userWithRole(RoleName::Trainer), $this->admin());
    }

    public function test_nobody_can_check_in_twice_while_inside(): void
    {
        $member = $this->member();
        $desk = $this->admin();
        $service = app(CheckInService::class);

        $service->checkIn($member, $desk);

        try {
            $service->checkIn($member, $desk);
            $this->fail('second check-in should be refused');
        } catch (CheckInException $e) {
            $this->assertStringContainsString('already inside', $e->getMessage());
            $this->assertStringContainsString('10:00', $e->getMessage());
        }

        $this->assertSame(1, Attendance::count());
    }

    public function test_after_checking_out_they_can_come_back_the_same_day(): void
    {
        $member = $this->member();
        $service = app(CheckInService::class);

        $first = $service->checkIn($member, $this->admin());
        $first->update(['checked_out_at' => now()->addHour()]);

        $service->checkIn($member, $this->admin());

        $this->assertSame(2, Attendance::where('customer_id', $member->id)->count());
    }

    public function test_a_forgotten_checkout_from_yesterday_does_not_block_todays_visit(): void
    {
        $member = $this->member();
        Attendance::create(['customer_id' => $member->id, 'checked_in_at' => now()->subDay()->setTime(18, 0)]); // never checked out

        app(CheckInService::class)->checkIn($member, $this->admin());

        $this->assertSame(2, Attendance::count());
    }

    public function test_override_needs_permission_and_a_real_reason_and_is_recorded(): void
    {
        $customer = $this->customer(); // no membership
        $service = app(CheckInService::class);
        $manager = $this->admin();

        // Reason missing / too short.
        foreach ([null, '', 'ab'] as $reason) {
            try {
                $service->checkIn($customer, $manager, override: true, reason: $reason);
                $this->fail('needs a reason');
            } catch (CheckInException $e) {
                $this->assertStringContainsString('reason', $e->getMessage());
            }
        }

        // A staff member without the override permission cannot do it, reason or not.
        $trainer = $this->userWithRole(RoleName::Trainer);
        try {
            $service->checkIn($customer, $trainer, override: true, reason: 'boss said so');
            $this->fail('trainer may not override');
        } catch (CheckInException $e) {
            $this->assertStringContainsString('permission', $e->getMessage());
        }

        $this->assertSame(0, Attendance::count());

        $visit = $service->checkIn($customer, $manager, override: true, reason: '  Paid cash at desk, renewal tomorrow ');

        $this->assertTrue($visit->was_override);
        $this->assertSame('Paid cash at desk, renewal tomorrow', $visit->override_reason);
        $this->assertNull($visit->membership_id);
    }

    public function test_override_flag_is_not_set_when_the_membership_is_fine(): void
    {
        $visit = app(CheckInService::class)->checkIn($this->member(), $this->admin(), override: true, reason: 'not needed');

        $this->assertFalse($visit->was_override);
        $this->assertNull($visit->override_reason);
    }

    // ---- front desk screen ------------------------------------------------

    public function test_desk_search_finds_members_and_shows_their_membership_state(): void
    {
        $ok = $this->member(user: ['name' => 'Asha Valid', 'phone' => '9000000001']);
        $this->customer(['name' => 'Ravi Nomember', 'phone' => '9000000002']);

        $this->actingAs($this->admin());

        $this->get(route('admin.attendance.index', ['search' => 'Asha']))
            ->assertOk()
            ->assertSee('Asha Valid')
            ->assertSee('days left')
            ->assertSee('Check in')
            ->assertDontSee('Ravi Nomember');

        $this->get(route('admin.attendance.index', ['search' => '9000000002']))
            ->assertSee('Ravi Nomember')
            ->assertSee('No membership')
            ->assertSee('Admit anyway');

        $this->get(route('admin.attendance.index', ['search' => 'zzzz']))->assertSee('No customer matches');
    }

    public function test_search_never_returns_staff(): void
    {
        $this->userWithRole(RoleName::Trainer, ['name' => 'Tara Trainer']);

        $this->actingAs($this->admin())->get(route('admin.attendance.index', ['search' => 'Tara']))->assertDontSee('Tara Trainer');
    }

    public function test_checking_in_through_the_screen(): void
    {
        $member = $this->member(user: ['name' => 'Asha Valid']);
        $admin = $this->admin();

        $this->actingAs($admin);
        $this->checkIn($member)->assertRedirect(route('admin.attendance.index'))->assertSessionHas('success');

        $this->assertSame(1, Attendance::where('customer_id', $member->id)->count());

        $page = $this->get(route('admin.attendance.index'))->assertOk();
        $page->assertSee('Asha Valid')->assertSee('Inside now (1)')->assertSee('inside');
    }

    public function test_a_refused_check_in_shows_the_reason_and_creates_nothing(): void
    {
        $nobody = $this->customer();

        $this->actingAs($this->admin());
        $this->checkIn($nobody, ['search' => 'x'])
            ->assertRedirect(route('admin.attendance.index', ['search' => 'x']))
            ->assertSessionHas('error')
            ->assertSessionHas('override_for', $nobody->id);

        $this->assertSame(0, Attendance::count());
    }

    public function test_override_through_the_screen_requires_the_reason_field(): void
    {
        $nobody = $this->customer();
        $this->actingAs($this->admin());

        $this->checkIn($nobody, ['override' => 1])->assertSessionHas('error');
        $this->assertSame(0, Attendance::count());

        $this->checkIn($nobody, ['override' => 1, 'override_reason' => 'Free trial day'])->assertSessionHas('success');
        $this->assertSame(1, Attendance::where('was_override', true)->count());

        // And it is visible, with the reason, in the day's list.
        $this->get(route('admin.attendance.index'))->assertSee('override')->assertSee('Free trial day')->assertSee('Admitted by override');
    }

    public function test_checking_out_records_the_time_and_duration(): void
    {
        $member = $this->member(user: ['name' => 'Asha Valid']);
        $this->actingAs($this->admin());
        $this->checkIn($member);

        Carbon::setTestNow(Carbon::parse('2026-10-07 11:25', config('app.timezone')));
        $visit = Attendance::firstOrFail();

        $this->patch(route('admin.attendance.check-out', $visit))->assertRedirect()->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame('11:25', $visit->checked_out_at->format('H:i'));
        $this->assertSame('1h 25m', $visit->duration_label);

        // Checking out twice changes nothing.
        Carbon::setTestNow(Carbon::parse('2026-10-07 12:00', config('app.timezone')));
        $this->patch(route('admin.attendance.check-out', $visit));
        $this->assertSame('11:25', $visit->fresh()->checked_out_at->format('H:i'));

        $this->get(route('admin.attendance.index'))->assertSee('Inside now (0)');
    }

    public function test_the_daily_list_filters_by_date_and_counts_members(): void
    {
        $a = $this->member(user: ['name' => 'Asha Valid']);
        $b = $this->member(user: ['name' => 'Bala Valid']);

        Attendance::create(['customer_id' => $a->id, 'checked_in_at' => '2026-10-07 07:00', 'checked_out_at' => '2026-10-07 08:00']);
        Attendance::create(['customer_id' => $a->id, 'checked_in_at' => '2026-10-07 18:00', 'checked_out_at' => '2026-10-07 19:00']);
        Attendance::create(['customer_id' => $b->id, 'checked_in_at' => '2026-10-06 07:00', 'checked_out_at' => '2026-10-06 08:00']);

        $this->actingAs($this->admin());

        $today = $this->get(route('admin.attendance.index'))->assertOk();
        $today->assertSee('Asha Valid')->assertDontSee('Bala Valid');
        $this->assertSame(2, Attendance::onDate('2026-10-07')->count());

        $yesterday = $this->get(route('admin.attendance.index', ['date' => '2026-10-06']));
        $yesterday->assertSee('Bala Valid')->assertDontSee('Asha Valid')->assertSee('Visits on Tuesday, 06 Oct 2026');

        // Rubbish dates fall back to today instead of failing.
        $this->get(route('admin.attendance.index', ['date' => 'not-a-date']))->assertOk()->assertSee('Asha Valid');
    }

    public function test_old_open_visits_are_labelled_no_check_out_and_not_inside(): void
    {
        $member = $this->member(user: ['name' => 'Forgetful Fran']);
        Attendance::create(['customer_id' => $member->id, 'checked_in_at' => '2026-10-06 18:00']); // never closed

        $this->actingAs($this->admin());

        $this->get(route('admin.attendance.index'))->assertSee('Inside now (0)');
        $this->get(route('admin.attendance.index', ['date' => '2026-10-06']))->assertSee('Forgetful Fran')->assertSee('no check-out');
    }

    public function test_deleting_a_visit(): void
    {
        $member = $this->member();
        $visit = Attendance::create(['customer_id' => $member->id, 'checked_in_at' => now()]);

        $this->actingAs($this->admin())->delete(route('admin.attendance.destroy', $visit))->assertRedirect();

        $this->assertModelMissing($visit);
    }

    // ---- permissions ------------------------------------------------------

    public function test_trainers_can_look_but_not_check_in_out_or_delete(): void
    {
        $member = $this->member(user: ['name' => 'Asha Valid']);
        $visit = Attendance::create(['customer_id' => $member->id, 'checked_in_at' => now()]);

        $this->actingAs($this->userWithRole(RoleName::Trainer));

        $page = $this->get(route('admin.attendance.index', ['search' => 'Asha']))->assertOk();
        $page->assertDontSee('Check a member in'); // no desk panel without attendance.create
        $this->checkIn($member)->assertForbidden();
        $this->patch(route('admin.attendance.check-out', $visit))->assertForbidden();
        $this->delete(route('admin.attendance.destroy', $visit))->assertForbidden();

        $this->assertNull($visit->fresh()->checked_out_at);
    }

    public function test_customers_cannot_use_the_front_desk(): void
    {
        $member = $this->member();

        $this->actingAs($member);

        $this->get(route('admin.attendance.index'))->assertForbidden();
        $this->checkIn($member)->assertForbidden();
        $this->assertSame(0, Attendance::count(), 'cannot check themselves in');
    }

    public function test_an_admin_without_the_override_permission_cannot_admit_anyone(): void
    {
        Role::findByName('admin')->revokePermissionTo('attendance.override');
        $nobody = $this->customer();

        $this->actingAs($this->admin());
        $this->get(route('admin.attendance.index', ['search' => $nobody->name]))->assertSee('Ask a manager')->assertDontSee('Admit anyway');
        $this->checkIn($nobody, ['override' => 1, 'override_reason' => 'trying it'])->assertSessionHas('error');

        $this->assertSame(0, Attendance::count());
    }

    public function test_default_permissions(): void
    {
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('attendance.override'));
        $this->assertTrue(Role::findByName('trainer')->hasPermissionTo('attendance.view'));
        $this->assertFalse(Role::findByName('trainer')->hasPermissionTo('attendance.create'));
        $this->assertTrue(Role::findByName('customer')->hasPermissionTo('my_attendance.view'));
        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('attendance.view'));
    }

    // ---- customer portal --------------------------------------------------

    public function test_customer_sees_only_their_own_visits_streak_and_totals(): void
    {
        $me = $this->member(user: ['name' => 'Me Myself']);
        $other = $this->member(user: ['name' => 'Someone Else']);

        // Visits today, yesterday and the day before = streak 3; one older visit.
        foreach (['2026-10-07 07:00', '2026-10-06 07:00', '2026-10-05 07:00', '2026-09-20 07:00'] as $at) {
            Attendance::create(['customer_id' => $me->id, 'checked_in_at' => $at, 'checked_out_at' => Carbon::parse($at)->addHour()]);
        }
        Attendance::create(['customer_id' => $other->id, 'checked_in_at' => '2026-10-07 09:00']);

        $page = $this->actingAs($me)->get(route('my-attendance'))->assertOk();

        $page->assertSee('You checked in today at')->assertSee('07:00');
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/Day streak.*?>\s*3\s*</s', $html);
        $this->assertMatchesRegularExpression('/This week.*?>\s*3\s*</s', $html);     // Mon 5 - Wed 7
        $this->assertMatchesRegularExpression('/This month.*?>\s*3\s*</s', $html);    // 1 Oct onwards
        $this->assertMatchesRegularExpression('/All time.*?>\s*4\s*</s', $html);
        $this->assertStringNotContainsString('Someone Else', $html);
        $this->assertStringContainsString('1h 00m', $html); // durations are shown
    }

    public function test_customer_who_has_not_visited_sees_a_friendly_empty_state(): void
    {
        $this->actingAs($this->member())->get(route('my-attendance'))
            ->assertOk()
            ->assertSee("haven't checked in today", false)
            ->assertSee('No visits recorded yet');
    }

    public function test_my_attendance_is_for_customers_only(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('my-attendance'))->assertForbidden();
    }

    // ---- dashboard and trainer view ---------------------------------------

    public function test_dashboard_shows_front_desk_numbers_to_staff_and_status_to_customers(): void
    {
        $in = $this->member(user: ['name' => 'Asha Valid']);
        $out = $this->member();
        Attendance::create(['customer_id' => $in->id, 'checked_in_at' => now()->subMinutes(30)]);
        Attendance::create(['customer_id' => $out->id, 'checked_in_at' => now()->subHours(3), 'checked_out_at' => now()->subHours(2)]);

        $this->actingAs($this->admin())->get(route('dashboard'))->assertSee('Inside the gym now')->assertSee('Visits today');

        $this->actingAs($in)->get(route('dashboard'))->assertSee('Today at the gym')->assertSee('Checked in at 09:30');
        $this->actingAs($this->customer())->get(route('dashboard'))->assertSee("You haven't checked in yet", false);

        // Staff do not get the personal card.
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertDontSee('Today at the gym');
    }

    public function test_trainer_sees_when_a_customer_last_visited(): void
    {
        $member = $this->member();
        $trainer = $this->userWithRole(RoleName::Trainer);
        $member->update(['trainer_id' => $trainer->id]);

        $this->actingAs($trainer)->get(route('admin.schedules.show', $member))->assertSee('none recorded');

        Attendance::create(['customer_id' => $member->id, 'checked_in_at' => now()->subDays(2)->setTime(7, 30)]);

        $this->get(route('admin.schedules.show', $member))->assertSee('Last gym visit:')->assertSee('2 days ago');
    }

    public function test_deleting_a_customer_account_keeps_their_visit_history_for_the_gym(): void
    {
        $member = $this->member();
        Attendance::create(['customer_id' => $member->id, 'checked_in_at' => now()->subHour(), 'checked_out_at' => now()]);

        $member->delete(); // soft delete

        $this->assertSame(1, Attendance::count());
        $this->actingAs($this->admin())->get(route('admin.attendance.index'))->assertOk()->assertSee($member->name);
    }

    public function test_sidebar_links_follow_permissions(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertSee(route('admin.attendance.index'));
        $this->actingAs($this->customer())->get(route('dashboard'))->assertSee(route('my-attendance'))->assertDontSee(route('admin.attendance.index'));
    }
}
