<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Support\Carbon;

class MembershipModuleTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 7 Oct 2026.
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function plan(array $overrides = []): MembershipPlan
    {
        return MembershipPlan::factory()->create($overrides + ['price' => 1500, 'duration_days' => 30]);
    }

    private function membership(User $customer, MembershipPlan $plan, string $start, array $overrides = []): Membership
    {
        $s = Carbon::parse($start);

        return Membership::create($overrides + [
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'starts_on' => $s,
            'ends_on' => $s->copy()->addDays($plan->duration_days - 1),
            'amount_paid' => $plan->price,
            'payment_method' => 'cash',
        ]);
    }

    private function sale(User $customer, MembershipPlan $plan, array $overrides = []): array
    {
        return $overrides + [
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'starts_on' => '2026-10-07',
            'amount_paid' => 1500,
            'payment_method' => 'upi',
            'notes' => 'Referral',
        ];
    }

    // ---- access ---------------------------------------------------------

    public function test_only_staff_with_permission_reach_plans_and_memberships(): void
    {
        $this->get(route('admin.plans.index'))->assertRedirect(route('login'));

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user);
            $this->get(route('admin.plans.index'))->assertForbidden();
            $this->get(route('admin.memberships.create'))->assertForbidden();
        }

        $this->actingAs($this->customer())->get(route('admin.memberships.index'))->assertForbidden();

        $this->actingAs($this->admin());
        $this->get(route('admin.plans.index'))->assertOk();
        $this->get(route('admin.memberships.index'))->assertOk();
    }

    public function test_trainers_can_see_client_memberships_but_not_change_them_or_see_amounts(): void
    {
        $client = $this->customer(['name' => 'Asha Client', 'gender' => 'female']);
        $plan = MembershipPlan::factory()->create(['name' => 'Gold Plan']);
        $membership = Membership::create([
            'customer_id' => $client->id, 'plan_id' => $plan->id, 'starts_on' => now()->subDays(2),
            'ends_on' => now()->addDays(27), 'amount_paid' => 4321, 'payment_method' => 'cash',
        ]);

        $this->actingAs($this->userWithRole(RoleName::Trainer));

        $this->get(route('admin.memberships.index'))
            ->assertOk()
            ->assertSee('Asha Client')
            ->assertSee('Gender')
            ->assertSee('Female')
            ->assertSee('Gold Plan')
            ->assertDontSee('4,321')
            ->assertDontSee('Receipts')
            ->assertDontSee('Sell membership');

        $this->get(route('admin.memberships.create'))->assertForbidden();
        $this->get(route('admin.memberships.edit', $membership))->assertForbidden();
        $this->get(route('admin.memberships.freeze.create', $membership))->assertForbidden();
        $this->patch(route('admin.memberships.cancel', $membership))->assertForbidden();
        $this->delete(route('admin.memberships.destroy', $membership))->assertForbidden();
        $this->get(route('admin.payments.index'))->assertForbidden();
        $this->assertNotNull(Membership::find($membership->id));
        $this->assertNull($membership->fresh()->cancelled_at);
    }

    // ---- plans ----------------------------------------------------------

    public function test_admin_manages_plans(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.plans.store'), [
            'name' => 'Student', 'price' => 999.50, 'duration_days' => 45, 'features' => "Gym access\nLockers",
            'is_featured' => 1, 'is_active' => 1,
        ])->assertRedirect(route('admin.plans.index'));

        $plan = MembershipPlan::where('name', 'Student')->firstOrFail();
        $this->assertSame(['Gym access', 'Lockers'], $plan->feature_list);
        $this->assertSame('45 days', $plan->duration_label);
        $this->assertSame('₹999.50', $plan->formatted_price);

        $this->put(route('admin.plans.update', $plan), [
            'name' => 'Student', 'price' => 1000, 'duration_days' => 60, 'is_featured' => 0, 'is_active' => 0,
        ])->assertRedirect();
        $this->assertFalse($plan->fresh()->is_active);
        $this->assertSame('2 months', $plan->fresh()->duration_label);

        $this->delete(route('admin.plans.destroy', $plan))->assertRedirect(route('admin.plans.index'));
        $this->assertModelMissing($plan);
    }

    public function test_plan_validation(): void
    {
        $this->plan(['name' => 'Monthly']);

        $this->actingAs($this->admin())
            ->post(route('admin.plans.store'), ['name' => 'Monthly', 'price' => -5, 'duration_days' => 0, 'is_featured' => 0, 'is_active' => 1])
            ->assertSessionHasErrors(['name', 'price', 'duration_days']);
    }

    public function test_plan_that_was_sold_cannot_be_deleted(): void
    {
        $plan = $this->plan();
        $this->membership($this->customer(), $plan, '2026-10-01');

        $this->actingAs($this->admin())->delete(route('admin.plans.destroy', $plan))->assertSessionHas('error');
        $this->assertModelExists($plan);
    }

    public function test_landing_page_lists_only_active_plans_with_prices(): void
    {
        $this->plan(['name' => 'Visible Plan', 'price' => 4000, 'duration_days' => 90]);
        $this->plan(['name' => 'Hidden Plan', 'is_active' => false]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Visible Plan')
            ->assertSee('₹4,000')
            ->assertSee('3 months')
            ->assertDontSee('Hidden Plan');
    }

    // ---- selling --------------------------------------------------------

    public function test_selling_a_membership_computes_the_inclusive_end_date(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $plan = $this->plan(['duration_days' => 30]);

        $this->actingAs($admin)
            ->post(route('admin.memberships.store'), $this->sale($customer, $plan))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $membership = $customer->memberships()->firstOrFail();

        $this->assertSame('2026-10-07', $membership->starts_on->toDateString());
        $this->assertSame('2026-11-05', $membership->ends_on->toDateString()); // 30 days including the first
        $this->assertSame('active', $membership->status);
        $this->assertSame($admin->id, $membership->created_by);
        $this->assertSame('1500.00', $membership->amount_paid);
        $this->assertSame('upi', $membership->payment_method);
    }

    public function test_amount_can_differ_from_plan_price_for_discounts(): void
    {
        $customer = $this->customer();
        $plan = $this->plan(['price' => 1500]);

        $this->actingAs($this->admin())
            ->post(route('admin.memberships.store'), $this->sale($customer, $plan, ['amount_paid' => 1200]));

        $this->assertSame('1200.00', $customer->memberships()->firstOrFail()->amount_paid);
    }

    public function test_sale_validation(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $inactive = $this->plan(['is_active' => false]);
        $staff = $this->admin();

        $this->actingAs($this->admin());
        $url = route('admin.memberships.store');

        $this->post($url, $this->sale($customer, $plan, ['customer_id' => $staff->id]))->assertSessionHasErrors('customer_id');
        $this->post($url, $this->sale($customer, $inactive))->assertSessionHasErrors('plan_id');
        $this->post($url, $this->sale($customer, $plan, ['amount_paid' => -1]))->assertSessionHasErrors('amount_paid');
        $this->post($url, $this->sale($customer, $plan, ['payment_method' => 'bitcoin']))->assertSessionHasErrors('payment_method');
        $this->post($url, $this->sale($customer, $plan, ['starts_on' => 'not-a-date']))->assertSessionHasErrors('starts_on');

        $this->assertSame(0, Membership::count());
    }

    public function test_overlapping_memberships_are_rejected_but_renewals_are_allowed(): void
    {
        $customer = $this->customer();
        $plan = $this->plan(['duration_days' => 30]);
        $this->membership($customer, $plan, '2026-10-01'); // 1 Oct – 30 Oct

        $this->actingAs($this->admin());
        $url = route('admin.memberships.store');

        // Starts inside the running one.
        $this->post($url, $this->sale($customer, $plan, ['starts_on' => '2026-10-15']))->assertSessionHasErrors('starts_on');
        // Starts before but runs into it.
        $this->post($url, $this->sale($customer, $plan, ['starts_on' => '2026-09-20']))->assertSessionHasErrors('starts_on');
        // The day after it ends is fine (renewal).
        $this->post($url, $this->sale($customer, $plan, ['starts_on' => '2026-10-31']))->assertSessionHasNoErrors();

        $this->assertSame(2, $customer->memberships()->count());
        $this->assertSame('upcoming', $customer->memberships()->orderByDesc('starts_on')->first()->status);
    }

    public function test_cancelled_memberships_do_not_block_a_new_sale(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $old = $this->membership($customer, $plan, '2026-10-01');

        $this->actingAs($this->admin());

        $this->patch(route('admin.memberships.cancel', $old))->assertRedirect();
        $this->assertSame('cancelled', $old->fresh()->status);

        $this->post(route('admin.memberships.store'), $this->sale($customer, $plan))->assertSessionHasNoErrors();
        $this->assertSame(2, $customer->memberships()->count());
    }

    public function test_create_form_suggests_the_day_after_the_current_membership(): void
    {
        $customer = $this->customer();
        $this->membership($customer, $this->plan(), '2026-10-01'); // ends 30 Oct

        $this->actingAs($this->admin())
            ->get(route('admin.memberships.create', ['customer' => $customer->id]))
            ->assertOk()
            ->assertSee("start: '2026-10-31'", false);
    }

    // ---- editing / cancelling / deleting -------------------------------

    public function test_admin_can_edit_dates_and_payment(): void
    {
        $customer = $this->customer();
        $membership = $this->membership($customer, $this->plan(), '2026-10-01');

        $this->actingAs($this->admin())
            ->put(route('admin.memberships.update', $membership), [
                'starts_on' => '2026-10-01', 'ends_on' => '2026-11-15', 'amount_paid' => 1700, 'payment_method' => 'card', 'notes' => 'Extended 2 weeks',
            ])
            ->assertSessionHasNoErrors();

        $membership->refresh();
        $this->assertSame('2026-11-15', $membership->ends_on->toDateString());
        $this->assertSame('card', $membership->payment_method);
    }

    public function test_edit_rejects_end_before_start_and_overlaps(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $first = $this->membership($customer, $plan, '2026-09-01');   // 1 Sep – 30 Sep
        $second = $this->membership($customer, $plan, '2026-10-01');  // 1 Oct – 30 Oct

        $this->actingAs($this->admin());

        $this->put(route('admin.memberships.update', $second), [
            'starts_on' => '2026-10-10', 'ends_on' => '2026-10-01', 'amount_paid' => 1500, 'payment_method' => 'cash',
        ])->assertSessionHasErrors('ends_on');

        // Stretching the first into the second.
        $this->put(route('admin.memberships.update', $first), [
            'starts_on' => '2026-09-01', 'ends_on' => '2026-10-05', 'amount_paid' => 1500, 'payment_method' => 'cash',
        ])->assertSessionHasErrors('starts_on');
    }

    public function test_only_users_with_delete_permission_can_delete(): void
    {
        $membership = $this->membership($this->customer(), $this->plan(), '2026-10-01');

        \Spatie\Permission\Models\Role::findByName('admin')->revokePermissionTo('memberships.delete');

        $this->actingAs($this->admin())->delete(route('admin.memberships.destroy', $membership))->assertForbidden();
        $this->assertModelExists($membership);

        $this->actingAs($this->superAdmin())->delete(route('admin.memberships.destroy', $membership))->assertRedirect();
        $this->assertModelMissing($membership);
    }

    // ---- derived status -------------------------------------------------

    public function test_status_is_derived_from_the_dates(): void
    {
        $customer = $this->customer();
        $plan = $this->plan(['duration_days' => 10]);

        $this->assertSame('upcoming', $this->membership($customer, $plan, '2026-10-20')->status);
        $this->assertSame('active', $this->membership($customer, $plan, '2026-09-28')->status);   // 28 Sep – 7 Oct: last day is today
        $this->assertSame('expired', $this->membership($customer, $plan, '2026-09-01')->status);
        $this->assertSame('cancelled', $this->membership($customer, $plan, '2026-08-01', ['cancelled_at' => now()])->status);
    }

    public function test_days_left_counts_today(): void
    {
        $plan = $this->plan(['duration_days' => 10]);
        $lastDay = $this->membership($this->customer(), $plan, '2026-09-28'); // ends today
        $fresh = $this->membership($this->customer(), $plan, '2026-10-07');   // ends 16 Oct

        $this->assertSame(1, $lastDay->days_left);
        $this->assertSame(10, $fresh->days_left);
        $this->assertSame(10, $fresh->progress_percent);
        $this->assertSame(100, $lastDay->progress_percent);
    }

    public function test_status_filters_and_expiring_window(): void
    {
        $plan = $this->plan(['duration_days' => 10]);
        $soon = $this->membership($this->customer(), $plan, '2026-10-02');   // ends 11 Oct (in 4 days)
        $later = $this->membership($this->customer(), $plan, '2026-10-07');  // ends 16 Oct (in 9 days)
        $expired = $this->membership($this->customer(), $plan, '2026-08-01');

        $ids = fn ($status) => Membership::withStatus($status)->pluck('id')->sort()->values()->all();

        $this->assertSame([$soon->id, $later->id], $ids('active'));
        $this->assertSame([$soon->id], $ids('expiring'));
        $this->assertSame([$expired->id], $ids('expired'));
    }

    public function test_index_search_and_status_filter(): void
    {
        $plan = $this->plan();
        $alice = User::factory()->create(['name' => 'Alice Findable']);
        $alice->assignRole('customer');
        $bob = User::factory()->create(['name' => 'Bob Other']);
        $bob->assignRole('customer');
        $this->membership($alice, $plan, '2026-10-01');
        $this->membership($bob, $plan, '2026-08-01');

        $this->actingAs($this->admin())
            ->get(route('admin.memberships.index', ['search' => 'Findable']))
            ->assertSee('Alice Findable')
            ->assertDontSee('Bob Other');

        $this->get(route('admin.memberships.index', ['status' => 'expired']))
            ->assertSee('Bob Other')
            ->assertDontSee('Alice Findable');
    }

    public function test_deleted_customers_do_not_inflate_the_live_numbers(): void
    {
        $plan = $this->plan(['duration_days' => 10]);
        $stays = $this->customer();
        $leaves = $this->customer();
        $this->membership($stays, $plan, '2026-10-02');   // running, ends 11 Oct
        $this->membership($leaves, $plan, '2026-10-02');  // running, ends 11 Oct

        $this->assertSame(2, Membership::active()->count());

        $leaves->delete(); // soft delete

        $this->assertSame(1, Membership::active()->count());
        $this->assertSame(1, Membership::expiringWithin(7)->count());
        $this->assertSame(0, Membership::upcoming()->count());

        // The admin screens agree: the card, the filter and the list all say 1.
        $this->actingAs($this->admin())
            ->get(route('admin.memberships.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee($stays->name)
            ->assertDontSee($leaves->name);

        // The record itself is kept, and is labelled when shown without a status filter.
        $this->get(route('admin.memberships.index'))->assertSee($leaves->name)->assertSee('customer deleted');
    }

    // ---- customer portal ------------------------------------------------

    public function test_customer_sees_only_their_own_membership(): void
    {
        $plan = $this->plan(['name' => 'Gold Mine', 'features' => "Sauna access\nTowels"]);
        $me = $this->customer();
        $other = $this->customer();
        $this->membership($me, $plan, '2026-10-01');
        $this->membership($other, $this->plan(['name' => 'Secret Plan']), '2026-10-01');

        $this->actingAs($me)
            ->get(route('my-membership'))
            ->assertOk()
            ->assertSee('Gold Mine')
            ->assertSee('Sauna access')
            ->assertSee('days left')
            ->assertDontSee('Secret Plan');
    }

    public function test_customer_without_membership_sees_the_price_list(): void
    {
        $this->plan(['name' => 'Starter Pack']);

        $this->actingAs($this->customer())
            ->get(route('my-membership'))
            ->assertOk()
            ->assertSee('No membership yet')
            ->assertSee('Starter Pack');
    }

    public function test_expiring_membership_shows_a_renewal_warning(): void
    {
        $customer = $this->customer();
        $this->membership($customer, $this->plan(['duration_days' => 10]), '2026-10-02'); // ends 11 Oct: 7th..11th = 5 days left

        $this->actingAs($customer)->get(route('my-membership'))->assertSee('ends soon');
        $this->get(route('dashboard'))->assertSee('5 days left');
    }

    public function test_my_membership_requires_its_permission(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('my-membership'))->assertForbidden();
    }

    // ---- dashboard ------------------------------------------------------

    public function test_admin_dashboard_shows_membership_numbers(): void
    {
        $plan = $this->plan(['duration_days' => 10, 'price' => 2500]);
        $this->membership($this->customer(), $plan, '2026-10-02');
        $this->membership($this->customer(), $plan, '2026-10-07');

        $this->actingAs($this->admin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Active memberships')
            ->assertSee('Expiring in 7 days')
            ->assertSee('₹5,000'); // collected this month
    }

    public function test_staff_do_not_get_customer_cards(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee("You don't have a membership", false);
    }
}
