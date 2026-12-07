<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\CheckInService;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AuditLogTest extends RbacTestCase
{
    private const STRONG = 'Str0ng-Passw0rd!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->giveCustomersTheSchedule();

        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function last(string $action): AuditLog
    {
        return AuditLog::where('action', $action)->latest('id')->firstOrFail();
    }

    private function plan(): MembershipPlan
    {
        return MembershipPlan::factory()->create(['duration_days' => 30, 'price' => 1500]);
    }

    // ---- models -----------------------------------------------------------

    public function test_creating_a_user_is_recorded_with_who_did_it_and_without_the_password(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Audit Subject', 'email' => 'subject@example.com', 'is_active' => 1,
            'password' => self::STRONG, 'password_confirmation' => self::STRONG,
            'roles' => [Role::findByName('customer')->id],
        ])->assertSessionHasNoErrors();

        $log = $this->last('user.created');

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('User #'.User::where('email', 'subject@example.com')->value('id').' (Audit Subject) created: '.implode(', ', array_keys($log->changes)), $log->description);
        $this->assertSame('subject@example.com', $log->changes['email'][1]);
        $this->assertSame(['[hidden]', '[hidden]'], $log->changes['password'], 'the fact is recorded, never the value');
        $this->assertStringNotContainsString(self::STRONG, json_encode($log->toArray()));
        $this->assertStringNotContainsString('$2y$', json_encode($log->toArray()), 'no password hash either');

        $roles = $this->last('user.roles_set');
        $this->assertSame([[], ['customer']], $roles->changes['roles']);
    }

    public function test_updates_record_old_and_new_values_and_changes_to_roles(): void
    {
        $member = $this->customer(['name' => 'Old Name']);
        $adminRole = Role::findByName('admin');

        $this->actingAs($this->admin())->put(route('admin.users.update', $member), [
            'name' => 'New Name', 'email' => $member->email, 'is_active' => 1, 'roles' => [$adminRole->id],
        ])->assertSessionHasNoErrors();

        $updated = $this->last('user.updated');
        $this->assertSame(['Old Name', 'New Name'], $updated->changes['name']);
        $this->assertArrayNotHasKey('updated_at', $updated->changes);

        $roles = $this->last('user.roles_changed');
        $this->assertSame([['customer'], ['admin']], $roles->changes['roles']);
        $this->assertStringContainsString('customer → admin', $roles->description);
    }

    public function test_saves_that_change_nothing_or_only_noisy_fields_are_not_logged(): void
    {
        $member = $this->customer();
        $before = AuditLog::count();

        $member->save();                                   // nothing changed
        $member->forceFill(['last_login_at' => now()])->save(); // ignored field
        $member->forceFill(['remember_token' => 'abc'])->save(); // ignored field

        $this->assertSame($before, AuditLog::count());
    }

    public function test_deleting_and_restoring_a_user_is_recorded(): void
    {
        $member = $this->customer();
        $this->actingAs($this->admin());

        $this->delete(route('admin.users.destroy', $member))->assertRedirect();
        $this->patch(route('admin.users.restore', $member))->assertRedirect();

        $this->assertSame($member->id, $this->last('user.deleted')->subject_id);
        $this->assertSame($member->id, $this->last('user.restored')->subject_id);
    }

    public function test_membership_sales_cancellations_and_plan_price_changes_are_recorded(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $plan = $this->plan();

        $this->actingAs($admin)->post(route('admin.memberships.store'), [
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-07',
            'amount_paid' => 1200, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $sold = $this->last('membership.created');
        $this->assertSame($admin->id, $sold->user_id);
        $this->assertEquals('1200', $sold->changes['amount_paid'][1]);

        $membership = Membership::firstOrFail();
        $this->patch(route('admin.memberships.cancel', $membership))->assertRedirect();
        $this->assertStringContainsString('cancelled', $this->last('membership.cancelled')->description);
        $this->assertStringContainsString('₹1,200', $this->last('membership.cancelled')->description);

        $this->put(route('admin.plans.update', $plan), [
            'name' => $plan->name, 'price' => 999, 'duration_days' => 30, 'is_featured' => 0, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(['1500.00', '999'], array_map('strval', $this->last('membershipplan.updated')->changes['price']));
    }

    public function test_health_values_are_never_stored_only_which_fields_changed(): void
    {
        $customer = $this->customer(['gender' => 'female']);

        $this->actingAs($customer)->put(route('my-fitness.update'), [
            'goal' => 'fat_loss', 'height_cm' => 165, 'weight_kg' => 71.5, 'limitations' => ['knee'],
            'notes' => 'my very private note',
            'tracks_cycle' => 1, 'last_period_start' => '2026-09-26', 'cycle_length_days' => 31,
        ])->assertSessionHasNoErrors();

        $logs = AuditLog::where('subject_type', 'like', '%FitnessProfile')->get();
        $this->assertNotEmpty($logs);

        $dump = json_encode($logs->toArray());
        foreach (['my very private note', 'knee', '71.5', '165', '2026-09-26', '31', 'fat_loss'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump, "'{$secret}' must not appear in the audit log");
        }

        $changed = $logs->first()->changes;
        $this->assertArrayHasKey('cycle_data', $changed);
        $this->assertArrayHasKey('limitations', $changed);
        $this->assertSame(['[hidden]', '[hidden]'], $changed['notes']);
    }

    // ---- explicit events --------------------------------------------------

    public function test_role_permission_changes_record_exactly_what_was_added_and_removed(): void
    {
        $role = Role::create(['name' => 'front-desk']);
        $role->givePermissionTo(['users.view', 'users.edit']);
        $keep = Permission::findByName('users.view')->id;
        $add = Permission::findByName('plans.view')->id;

        $this->actingAs($this->superAdmin())->put(route('admin.roles.update', $role), ['name' => 'front-desk', 'permissions' => [$keep, $add]])
            ->assertSessionHasNoErrors();

        $log = $this->last('role.permissions_changed');
        $this->assertSame([[], ['plans.view']], $log->changes['permissions_added']);
        $this->assertSame([['users.edit'], []], $log->changes['permissions_removed']);
        $this->assertStringContainsString('+1 / -1', $log->description);
    }

    public function test_unchanged_role_saves_are_not_logged(): void
    {
        $role = Role::create(['name' => 'front-desk']);
        $role->givePermissionTo('users.view');
        $before = AuditLog::where('action', 'like', 'role.%')->count();

        $this->actingAs($this->superAdmin())->put(route('admin.roles.update', $role), ['name' => 'front-desk', 'permissions' => [Permission::findByName('users.view')->id]]);

        $this->assertSame($before, AuditLog::where('action', 'like', 'role.%')->count());
    }

    public function test_role_and_permission_lifecycle_is_recorded(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.roles.store'), ['name' => 'coach', 'permissions' => [Permission::findByName('users.view')->id]]);
        $this->assertSame([[], ['users.view']], $this->last('role.created')->changes['permissions']);

        $this->post(route('admin.permissions.store'), ['module' => 'lockers', 'action' => 'view']);
        $permission = Permission::findByName('lockers.view');
        $this->put(route('admin.permissions.update', $permission), ['module' => 'lockers', 'action' => 'list']);
        $this->assertSame(['lockers.view', 'lockers.list'], $this->last('permission.updated')->changes['name']);

        $this->delete(route('admin.permissions.destroy', $permission));
        $this->delete(route('admin.roles.destroy', Role::findByName('coach')));

        $this->assertStringContainsString('lockers.list', $this->last('permission.deleted')->description);
        $this->assertStringContainsString('coach', $this->last('role.deleted')->description);
    }

    public function test_override_admissions_and_visit_deletions_are_recorded(): void
    {
        $desk = $this->admin();
        $nobody = $this->customer(['name' => 'Walk In']);

        $visit = app(CheckInService::class)->checkIn($nobody, $desk, override: true, reason: 'Paid cash at the desk');

        $log = $this->last('attendance.override');
        $this->assertSame($desk->id, $log->user_id);
        $this->assertSame($visit->id, $log->subject_id);
        $this->assertStringContainsString('Walk In', $log->description);
        $this->assertSame('Paid cash at the desk', $log->changes['reason'][1]);

        $this->actingAs($desk)->delete(route('admin.attendance.destroy', $visit))->assertRedirect();
        $this->assertStringContainsString('override admission', $this->last('attendance.deleted')->description);
    }

    public function test_a_normal_check_in_is_not_an_audit_event(): void
    {
        $member = $this->customer();
        $plan = $this->plan();
        Membership::create(['customer_id' => $member->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-30', 'amount_paid' => 1500, 'payment_method' => 'cash']);

        app(CheckInService::class)->checkIn($member, $this->admin());

        $this->assertSame(0, AuditLog::where('action', 'like', 'attendance.%')->count());
    }

    public function test_sign_ins_failures_and_sign_outs_are_recorded_without_passwords(): void
    {
        $user = $this->customer();

        $this->post('/login', ['email' => $user->email, 'password' => 'definitely-wrong'])->assertSessionHasErrors('email');
        $failed = $this->last('auth.login_failed');
        $this->assertNull($failed->user_id);
        $this->assertStringContainsString($user->email, $failed->description);
        $this->assertStringNotContainsString('definitely-wrong', json_encode($failed->toArray()));

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertSame($user->id, $this->last('auth.login')->user_id);

        $this->post('/logout');
        $this->assertSame($user->id, $this->last('auth.logout')->user_id);
    }

    // ---- viewing cycle data ----------------------------------------------

    private function customerWhoShares(): User
    {
        $customer = $this->customer(['gender' => 'female']);
        $customer->fitnessProfile()->create(['goal' => 'strength', 'experience' => 'beginner', 'tracks_cycle' => true, 'last_period_start' => now()->subDays(5)->toDateString()]);

        return $customer;
    }

    public function test_staff_looking_at_cycle_data_is_recorded_once_per_ten_minutes(): void
    {
        $customer = $this->customerWhoShares();
        $trainer = $this->userWithRole(RoleName::Trainer);
        $customer->update(['trainer_id' => $trainer->id]);
        $this->actingAs($trainer);

        $this->get(route('admin.schedules.suggestions', $customer))->assertOk();
        $this->get(route('admin.schedules.suggestions', $customer))->assertOk();
        $this->get(route('admin.schedules.profile.edit', $customer))->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'cycle.viewed')->count(), 'refreshing does not flood the log');

        $log = $this->last('cycle.viewed');
        $this->assertSame($trainer->id, $log->user_id);
        $this->assertStringContainsString($customer->name, $log->description);
        $this->assertNull($log->changes, 'no health values');

        Carbon::setTestNow(now()->addMinutes(11));
        $this->get(route('admin.schedules.suggestions', $customer))->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'cycle.viewed')->count());
    }

    public function test_cycle_views_are_not_logged_when_nothing_was_shown(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $optedOut = $this->customer(['gender' => 'female', 'trainer_id' => $trainer->id]);
        $optedOut->fitnessProfile()->create(['goal' => 'strength', 'tracks_cycle' => false]);

        $this->actingAs($trainer)->get(route('admin.schedules.suggestions', $optedOut))->assertOk();
        $this->actingAs($this->admin())->get(route('admin.schedules.suggestions', $this->customerWhoShares()))->assertOk(); // admin lacks cycle.view

        $this->assertSame(0, AuditLog::where('action', 'cycle.viewed')->count());
    }

    public function test_a_customer_viewing_their_own_cycle_is_not_logged(): void
    {
        $customer = $this->customerWhoShares();

        $this->actingAs($customer)->get(route('my-fitness'))->assertOk();
        $this->actingAs($customer)->get(route('my-schedule'))->assertOk();

        $this->assertSame(0, AuditLog::where('action', 'cycle.viewed')->count());
    }

    // ---- the screen -------------------------------------------------------

    public function test_only_super_admins_can_open_the_audit_log(): void
    {
        $this->get(route('admin.audit.index'))->assertRedirect(route('login'));

        foreach ([$this->admin(), $this->userWithRole(RoleName::Trainer), $this->customer()] as $user) {
            $this->actingAs($user)->get(route('admin.audit.index'))->assertForbidden();
        }

        $this->actingAs($this->superAdmin())->get(route('admin.audit.index'))->assertOk();
    }

    public function test_the_log_can_be_read_but_never_changed_through_the_website(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'audit'));

        $this->assertCount(1, $routes);
        $this->assertSame(['GET', 'HEAD'], $routes->first()->methods());
    }

    public function test_the_screen_shows_who_what_and_the_details(): void
    {
        $super = $this->superAdmin();
        $member = $this->customer(['name' => 'Renamed Rani']);

        $this->actingAs($super)->put(route('admin.users.update', $member), [
            'name' => 'Rani Updated', 'email' => $member->email, 'is_active' => 1, 'roles' => [Role::findByName('customer')->id],
        ]);

        $this->get(route('admin.audit.index'))
            ->assertOk()
            ->assertSee($super->name)
            ->assertSee('user.updated')
            ->assertSee('Details')
            ->assertSee('Renamed Rani')
            ->assertSee('Rani Updated');
    }

    public function test_filters(): void
    {
        $super = $this->superAdmin();
        $this->actingAs($super);

        $a = $this->customer(['name' => 'Alpha Person']);
        Audit::record('custom.alpha', $a, 'Alpha thing happened');
        Audit::record('custom.beta', $a, 'Beta thing happened');
        AuditLog::where('action', 'custom.beta')->update(['created_at' => '2026-08-01 09:00:00', 'ip_address' => '203.0.113.9']);

        $this->get(route('admin.audit.index', ['action' => 'custom.alpha']))->assertSee('Alpha thing')->assertDontSee('Beta thing');
        $this->get(route('admin.audit.index', ['search' => 'Beta thing']))->assertSee('Beta thing')->assertDontSee('Alpha thing');
        $this->get(route('admin.audit.index', ['search' => '203.0.113']))->assertSee('Beta thing')->assertDontSee('Alpha thing');
        $this->get(route('admin.audit.index', ['from' => '2026-10-01']))->assertSee('Alpha thing')->assertDontSee('Beta thing');
        $this->get(route('admin.audit.index', ['to' => '2026-08-31']))->assertSee('Beta thing')->assertDontSee('Alpha thing');
        $this->get(route('admin.audit.index', ['from' => 'garbage']))->assertOk();
    }

    public function test_the_screen_marks_visitors_and_paginates(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (range(1, 35) as $i) {
            AuditLog::create(['action' => 'custom.bulk', 'description' => "Bulk entry {$i}"]);
        }

        $page = $this->get(route('admin.audit.index', ['action' => 'custom.bulk']))->assertOk();
        $page->assertSee('visitor / system')->assertSee('Bulk entry 35')->assertDontSee('Bulk entry 1<');
        $this->get(route('admin.audit.index', ['action' => 'custom.bulk', 'page' => 2]))->assertSee('Bulk entry 5');
    }

    // ---- helper and housekeeping -----------------------------------------

    public function test_a_failure_while_logging_never_breaks_the_action(): void
    {
        // A description that is far too long for any column would normally throw; the helper truncates it.
        $entry = Audit::record('custom.long', null, str_repeat('x', 5000));

        $this->assertNotNull($entry);
        $this->assertSame(255, mb_strlen($entry->description));
    }

    public function test_pruning_removes_only_old_entries_and_never_recent_history(): void
    {
        $old = AuditLog::create(['action' => 'custom.old', 'description' => 'old']);
        AuditLog::where('id', $old->id)->update(['created_at' => now()->subDays(800)]);
        $middle = AuditLog::create(['action' => 'custom.middle', 'description' => 'middle']);
        AuditLog::where('id', $middle->id)->update(['created_at' => now()->subDays(400)]);
        AuditLog::create(['action' => 'custom.new', 'description' => 'new']);

        $this->artisan('audit:prune')->assertSuccessful();
        $this->assertSame(['custom.middle', 'custom.new'], AuditLog::orderBy('id')->pluck('action')->all());

        // A careless "--days=1" is raised to 30: last week's history survives, the 400-day-old entry does not.
        $week = AuditLog::create(['action' => 'custom.week', 'description' => 'last week']);
        AuditLog::where('id', $week->id)->update(['created_at' => now()->subDays(7)]);

        $this->artisan('audit:prune --days=1')->assertSuccessful();
        $this->assertSame(['custom.new', 'custom.week'], AuditLog::orderBy('id')->pluck('action')->sort()->values()->all());
    }

    public function test_the_audit_permission_is_not_given_to_any_role_by_default(): void
    {
        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('audit.view'));
        $this->assertFalse(Role::findByName('trainer')->hasPermissionTo('audit.view'));
        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('audit.view'));
    }
}
