<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\BodyMeasurement;
use App\Models\Exercise;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Trainers only reach the customers assigned to them, can read (not change) those clients' progress,
 * and admins decide who is assigned to whom.
 */
class TrainerClientsTest extends RbacTestCase
{
    private User $trainer;

    private User $mine;

    private User $theirs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trainer = $this->userWithRole(RoleName::Trainer);
        $other = $this->userWithRole(RoleName::Trainer);
        $this->mine = $this->customer(['name' => 'Mina Mine', 'trainer_id' => $this->trainer->id]);
        $this->theirs = $this->customer(['name' => 'Tara Theirs', 'trainer_id' => $other->id]);
    }

    private function measure(User $customer, string $date, array $values): BodyMeasurement
    {
        return BodyMeasurement::create(['customer_id' => $customer->id, 'measured_on' => $date] + $values);
    }

    // ---- who a trainer can see ------------------------------------------

    public function test_a_trainer_lists_only_their_own_clients(): void
    {
        $this->customer(['name' => 'Nobody Unassigned']);

        $this->actingAs($this->trainer)->get(route('admin.schedules.index'))
            ->assertOk()
            ->assertSee('Mina Mine')
            ->assertDontSee('Tara Theirs')
            ->assertDontSee('Nobody Unassigned');
    }

    public function test_a_trainer_with_no_clients_sees_an_explanation(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('admin.schedules.index'))
            ->assertOk()->assertSee('No clients are assigned to you yet');
    }

    public function test_a_trainer_cannot_open_or_change_someone_elses_client(): void
    {
        $exercise = Exercise::factory()->create();
        $this->actingAs($this->trainer);

        $this->get(route('admin.schedules.show', $this->theirs))->assertNotFound();
        $this->get(route('admin.schedules.profile.edit', $this->theirs))->assertNotFound();
        $this->put(route('admin.schedules.profile.update', $this->theirs), ['goal' => 'muscle_gain', 'experience' => 'beginner'])->assertNotFound();
        $this->get(route('admin.schedules.suggestions', $this->theirs))->assertNotFound();
        $this->get(route('admin.schedules.progress', $this->theirs))->assertNotFound();
        $this->post(route('admin.schedules.items.store', $this->theirs), ['exercise_id' => $exercise->id, 'days' => [1], 'sets' => 3, 'reps' => 10])->assertNotFound();

        $this->assertSame(0, $this->theirs->scheduledExercises()->count());
        $this->assertNull($this->theirs->fitnessProfile);

        // Their own client is fine.
        $this->get(route('admin.schedules.show', $this->mine))->assertOk();
        $this->post(route('admin.schedules.items.store', $this->mine), ['exercise_id' => $exercise->id, 'days' => [1], 'sets' => 3, 'reps' => 10])->assertRedirect();
        $this->assertSame(1, $this->mine->scheduledExercises()->count());
    }

    public function test_an_unassigned_customer_is_out_of_reach_for_every_trainer(): void
    {
        $nobodys = $this->customer();

        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $nobodys))->assertNotFound();
    }

    public function test_admins_see_everyone_and_can_filter_the_ones_without_a_trainer(): void
    {
        $this->customer(['name' => 'Nobody Unassigned']);

        $this->actingAs($this->admin())->get(route('admin.schedules.index'))
            ->assertOk()
            ->assertSee('Mina Mine')->assertSee('Tara Theirs')->assertSee('Nobody Unassigned')
            ->assertSee('Not assigned');

        $this->get(route('admin.schedules.index', ['unassigned' => 1]))
            ->assertOk()
            ->assertSee('Nobody Unassigned')
            ->assertDontSee('Mina Mine')->assertDontSee('Tara Theirs');

        $this->get(route('admin.schedules.show', $this->theirs))->assertOk();
    }

    public function test_the_unassigned_filter_is_ignored_for_trainers(): void
    {
        $this->actingAs($this->trainer)->get(route('admin.schedules.index', ['unassigned' => 1]))
            ->assertOk()->assertSee('Mina Mine');
    }

    public function test_a_trainer_role_can_be_given_access_to_all_clients_in_the_roles_screen(): void
    {
        Role::findByName('trainer')->givePermissionTo('schedules.all');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->trainer->fresh())->get(route('admin.schedules.show', $this->theirs))->assertOk();
    }

    public function test_default_permissions(): void
    {
        $this->assertFalse(Role::findByName('trainer')->hasPermissionTo('schedules.all'));
        $this->assertTrue(Role::findByName('trainer')->hasPermissionTo('client_progress.view'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('schedules.all'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('client_progress.view'));
        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('client_progress.view'));
        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('schedules.all'));
        // The customer's own schedule screen is on by default.
        $this->assertTrue(Role::findByName('customer')->hasPermissionTo('my_schedule.view'));
        $this->assertTrue(Role::findByName('customer')->hasPermissionTo('my_schedule.complete'));
    }

    // ---- client progress (read-only) ------------------------------------

    public function test_a_trainer_reads_their_clients_progress(): void
    {
        $this->measure($this->mine, '2026-09-01', ['weight_kg' => 82.0, 'waist_cm' => 95]);
        $this->measure($this->mine, '2026-10-01', ['weight_kg' => 79.5, 'waist_cm' => 92]);
        $this->measure($this->theirs, '2026-10-01', ['weight_kg' => 55.5]);

        $this->actingAs($this->trainer)->get(route('admin.schedules.progress', $this->mine))
            ->assertOk()
            ->assertSee('Mina Mine')
            ->assertSee('79.5 kg')
            ->assertSee('2.5 kg')
            ->assertSee('<circle', false)
            ->assertDontSee('55.5 kg')
            // Read-only: nothing to log or delete.
            ->assertDontSee('Log measurements')
            ->assertDontSee('Delete');

        $this->get(route('admin.schedules.progress', [$this->mine, 'metric' => 'waist_cm']))
            ->assertOk()->assertSee('92 cm');

        // A made-up measurement name falls back to weight instead of failing.
        $this->get(route('admin.schedules.progress', [$this->mine, 'metric' => 'nonsense']))->assertOk()->assertSee('79.5 kg');
    }

    public function test_progress_page_handles_a_client_who_has_logged_nothing(): void
    {
        $this->actingAs($this->trainer)->get(route('admin.schedules.progress', $this->mine))
            ->assertOk()->assertSee('has not logged anything yet');
    }

    public function test_the_schedule_page_links_to_progress_only_for_those_who_may_see_it(): void
    {
        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->mine))
            ->assertSee(route('admin.schedules.progress', $this->mine));

        Role::findByName('trainer')->revokePermissionTo('client_progress.view');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->trainer->fresh())->get(route('admin.schedules.show', $this->mine))
            ->assertOk()->assertDontSee(route('admin.schedules.progress', $this->mine));
        $this->get(route('admin.schedules.progress', $this->mine))->assertForbidden();
    }

    public function test_customers_and_guests_cannot_open_the_client_progress_page(): void
    {
        $this->get(route('admin.schedules.progress', $this->mine))->assertRedirect(route('login'));

        $this->actingAs($this->mine)->get(route('admin.schedules.progress', $this->mine))->assertForbidden();
    }

    public function test_the_customers_own_progress_page_still_works(): void
    {
        $this->measure($this->mine, '2026-10-01', ['weight_kg' => 79.5]);

        $this->actingAs($this->mine)->get(route('my-progress'))
            ->assertOk()->assertSee('79.5 kg')->assertSee('Log measurements');
    }

    // ---- assigning a trainer ----------------------------------------------

    private function form(User $user, array $overrides = []): array
    {
        return $overrides + [
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => '1',
            'roles' => $user->roles->pluck('id')->map(fn ($id) => (string) $id)->all(),
        ];
    }

    public function test_an_admin_assigns_and_unassigns_a_trainer_on_the_user_form(): void
    {
        $newTrainer = $this->userWithRole(RoleName::Trainer);
        $this->mine->load('roles');

        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $this->mine), $this->form($this->mine, ['trainer_id' => (string) $newTrainer->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($newTrainer->id, $this->mine->fresh()->trainer_id);

        // The old trainer loses access, the new one gains it.
        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->mine))->assertNotFound();
        $this->actingAs($newTrainer)->get(route('admin.schedules.show', $this->mine))->assertOk();

        // The empty option means "not assigned".
        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $this->mine), $this->form($this->mine, ['trainer_id' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($this->mine->fresh()->trainer_id);
    }

    public function test_editing_a_user_without_the_trainer_field_keeps_the_trainer(): void
    {
        $this->mine->load('roles');

        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $this->mine), $this->form($this->mine, ['phone' => '9876543210']))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->trainer->id, $this->mine->fresh()->trainer_id);
    }

    public function test_only_people_with_the_trainer_role_can_be_chosen(): void
    {
        $admin = $this->admin();
        $this->mine->load('roles');

        foreach ([$admin->id, $this->theirs->id, 999999] as $notATrainer) {
            $this->actingAs($admin)
                ->put(route('admin.users.update', $this->mine), $this->form($this->mine, ['trainer_id' => (string) $notATrainer]))
                ->assertSessionHasErrors('trainer_id');
        }

        $this->assertSame($this->trainer->id, $this->mine->fresh()->trainer_id);
    }

    public function test_a_deleted_trainer_cannot_be_chosen(): void
    {
        $gone = $this->userWithRole(RoleName::Trainer);
        $gone->delete();
        $this->mine->load('roles');

        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $this->mine), $this->form($this->mine, ['trainer_id' => (string) $gone->id]))
            ->assertSessionHasErrors('trainer_id');
    }

    public function test_a_trainer_can_be_picked_when_creating_a_customer(): void
    {
        $customerRole = Role::findByName('customer');

        $this->actingAs($this->admin())->post(route('admin.users.store'), [
            'name' => 'Newly Joined',
            'email' => 'newly@gym.test',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
            'is_active' => '1',
            'roles' => [(string) $customerRole->id],
            'trainer_id' => (string) $this->trainer->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->trainer->id, User::where('email', 'newly@gym.test')->value('trainer_id'));
    }

    public function test_the_trainer_link_is_dropped_when_the_person_stops_being_a_customer(): void
    {
        $this->mine->load('roles');
        $staffRole = Role::findByName('admin');

        $this->actingAs($this->superAdmin())
            ->put(route('admin.users.update', $this->mine), $this->form($this->mine, ['roles' => [(string) $staffRole->id], 'trainer_id' => (string) $this->trainer->id]))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->mine->fresh()->trainer_id);
    }

    public function test_the_user_form_lists_trainers_and_the_detail_page_shows_the_assignment(): void
    {
        $inactive = $this->userWithRole(RoleName::Trainer, ['name' => 'Sleeping Trainer', 'is_active' => false]);

        $this->actingAs($this->admin());

        $this->get(route('admin.users.edit', $this->mine))
            ->assertOk()
            ->assertSee('Assigned trainer')
            ->assertSee($this->trainer->name)
            ->assertDontSee('Sleeping Trainer');

        $this->get(route('admin.users.show', $this->mine))->assertOk()->assertSee($this->trainer->name);
        $this->get(route('admin.users.create'))->assertOk()->assertSee('Assigned trainer');

        // A trainer who was deactivated after being assigned stays visible on that customer's form.
        $this->mine->update(['trainer_id' => $inactive->id]);
        $this->get(route('admin.users.edit', $this->mine))->assertSee('Sleeping Trainer');
    }
}
