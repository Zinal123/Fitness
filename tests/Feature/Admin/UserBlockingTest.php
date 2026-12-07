<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;

class UserBlockingTest extends RbacTestCase
{
    public function test_admin_can_block_a_user_who_is_then_inactive_and_signed_out_everywhere(): void
    {
        $customer = $this->customer();
        $customer->createToken('phone');

        $this->actingAs($this->admin())
            ->patch(route('admin.users.block', $customer))
            ->assertRedirect()
            ->assertSessionHas('success');

        $customer->refresh();
        $this->assertFalse($customer->is_active);
        $this->assertNotNull($customer->sessions_revoked_at);
        $this->assertSame(0, $customer->tokens()->count());
        $this->assertTrue(AuditLog::where('action', 'user.blocked')->exists());
    }

    public function test_unblock_lets_the_user_in_again(): void
    {
        $customer = $this->customer(['is_active' => false]);

        $this->actingAs($this->admin())->patch(route('admin.users.unblock', $customer))->assertRedirect();

        $this->assertTrue($customer->refresh()->is_active);
        $this->assertTrue(AuditLog::where('action', 'user.unblocked')->exists());
    }

    public function test_force_logout_keeps_the_account_active(): void
    {
        $customer = $this->customer();
        $customer->createToken('phone');

        $this->actingAs($this->admin())->post(route('admin.users.force-logout', $customer))->assertRedirect();

        $customer->refresh();
        $this->assertTrue($customer->is_active);
        $this->assertNotNull($customer->sessions_revoked_at);
        $this->assertSame(0, $customer->tokens()->count());
        $this->assertTrue(AuditLog::where('action', 'user.force_logout')->exists());
    }

    public function test_a_session_started_before_the_force_logout_is_ended_but_a_new_one_works(): void
    {
        $customer = $this->customer();
        $this->giveCustomersTheSchedule();

        $this->travelTo(now()->startOfSecond());
        $oldSession = ['signed_in_at' => now()->subMinute()->timestamp];

        $this->withSession($oldSession)->actingAs($customer)->get(route('dashboard'))->assertOk();

        $customer->forceFill(['sessions_revoked_at' => now()])->save();

        $this->withSession($oldSession)->actingAs($customer)->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $this->withSession(['signed_in_at' => now()->addSecond()->timestamp])->actingAs($customer->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_a_real_login_after_a_force_logout_works(): void
    {
        $customer = $this->customer(['password' => 'Str0ng!Passw0rd']);
        $customer->forceFill(['sessions_revoked_at' => now()->subMinute()])->save();

        $this->post('/login', ['email' => $customer->email, 'password' => 'Str0ng!Passw0rd'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_a_blocked_user_cannot_log_in(): void
    {
        $customer = $this->customer(['password' => 'Str0ng!Passw0rd']);
        $this->actingAs($this->admin())->patch(route('admin.users.block', $customer));
        auth()->logout();

        $this->post('/login', ['email' => $customer->email, 'password' => 'Str0ng!Passw0rd']);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_nobody_can_block_themselves_and_only_super_admins_can_block_super_admins(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.users.block', $admin))->assertForbidden();

        $super = $this->superAdmin();
        $this->actingAs($admin)->patch(route('admin.users.block', $super))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.force-logout', $super))->assertForbidden();
        $this->assertTrue($super->refresh()->is_active);
    }

    public function test_trainers_and_customers_cannot_block(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->userWithRole(RoleName::Trainer))->patch(route('admin.users.block', $customer))->assertForbidden();
        $this->actingAs($this->customer())->patch(route('admin.users.block', $customer))->assertForbidden();
        $this->assertTrue($customer->refresh()->is_active);
    }

    public function test_show_page_offers_block_only_to_those_who_may(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->admin())->get(route('admin.users.show', $customer))
            ->assertOk()->assertSee('Block account')->assertSee('Sign out of all devices');

        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('admin.users.show', $customer))->assertForbidden();
    }

    public function test_users_list_shows_membership_status_and_last_login_and_filters_by_membership(): void
    {
        $plan = MembershipPlan::factory()->create(['duration_days' => 30]);
        $active = $this->customer(['name' => 'Active Annie', 'last_login_at' => now()->subHours(3)]);
        $expired = $this->customer(['name' => 'Expired Eddie']);
        $never = $this->customer(['name' => 'Never Nina']);

        Membership::create(['customer_id' => $active->id, 'plan_id' => $plan->id, 'starts_on' => now()->subDays(5), 'ends_on' => now()->addDays(25), 'amount_paid' => 100, 'payment_method' => 'cash']);
        Membership::create(['customer_id' => $expired->id, 'plan_id' => $plan->id, 'starts_on' => now()->subDays(60), 'ends_on' => now()->subDays(30), 'amount_paid' => 100, 'payment_method' => 'cash']);

        $admin = $this->actingAs($this->admin());

        $admin->get(route('admin.users.index'))->assertOk()->assertSee('3 hours ago')->assertSee('Never');

        $admin->get(route('admin.users.index', ['subscription' => 'active']))
            ->assertSee('Active Annie')->assertDontSee('Expired Eddie')->assertDontSee('Never Nina');
        $admin->get(route('admin.users.index', ['subscription' => 'expired']))
            ->assertSee('Expired Eddie')->assertDontSee('Active Annie')->assertDontSee('Never Nina');
        $admin->get(route('admin.users.index', ['subscription' => 'none']))
            ->assertSee('Never Nina')->assertDontSee('Active Annie')->assertDontSee('Expired Eddie');

        $this->assertSame('active', User::find($active->id)->subscriptionStatus());
        $this->assertSame('expired', User::find($expired->id)->subscriptionStatus());
        $this->assertSame('none', User::find($never->id)->subscriptionStatus());
    }

    public function test_login_page_has_a_show_password_toggle(): void
    {
        $this->get('/login')->assertOk()->assertSee('Show')->assertSee('x-bind:type', false);
    }
}
