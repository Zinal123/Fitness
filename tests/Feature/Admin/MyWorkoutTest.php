<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\ExerciseCompletion;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MuscleGroup;
use App\Models\ScheduledExercise;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Services\ExerciseSuggester;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * A member builds their own weekly workout from the library (C9), next to the trainer's plan.
 * Half of this file is about the member; the other half makes sure the trainer's tools never delete, change,
 * copy or count what the member added.
 */
class MyWorkoutTest extends RbacTestCase
{
    private const WEDNESDAY = 3;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', config('app.timezone'))); // a Wednesday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function exercise(string $name, array $overrides = []): Exercise
    {
        return Exercise::factory()->create($overrides + ['name' => $name, 'muscle_group' => 'chest', 'intensity' => 'moderate', 'difficulty' => 'beginner', 'avoid_for' => []]);
    }

    private function trainerItem(User $client, Exercise $exercise, int $day = self::WEDNESDAY, int $order = 1, ?User $trainer = null, array $overrides = []): ScheduledExercise
    {
        return ScheduledExercise::create($overrides + [
            'customer_id' => $client->id, 'trainer_id' => ($trainer ?? $this->admin())->id, 'exercise_id' => $exercise->id,
            'day_of_week' => $day, 'sort_order' => $order, 'sets' => 4, 'reps' => 8,
        ]);
    }

    private function ownItem(User $member, Exercise $exercise, int $day = self::WEDNESDAY, int $order = 1, array $overrides = []): ScheduledExercise
    {
        return ScheduledExercise::create($overrides + [
            'customer_id' => $member->id, 'exercise_id' => $exercise->id, 'day_of_week' => $day,
            'sort_order' => $order, 'sets' => 2, 'reps' => 15, 'by_member' => true,
        ]);
    }

    private function tick(ScheduledExercise $item, ?string $date = null): ExerciseCompletion
    {
        return ExerciseCompletion::create(['customer_id' => $item->customer_id, 'scheduled_exercise_id' => $item->id, 'completed_on' => $date ?? now()->toDateString()]);
    }

    private function add(User $member, Exercise $exercise, array $days = [self::WEDNESDAY], array $extra = [])
    {
        return $this->actingAs($member)->from(route('my-schedule'))
            ->post(route('my-schedule.exercises.store'), $extra + ['form' => 'add', 'exercise_id' => $exercise->id, 'days' => $days, 'sets' => 3, 'reps' => 12, 'rest_seconds' => 45]);
    }

    private function rows(User $member, int $day = self::WEDNESDAY, bool $own = true): array
    {
        return ScheduledExercise::with('exercise')->where('customer_id', $member->id)->where('day_of_week', $day)->where('by_member', $own)
            ->orderBy('sort_order')->get()->mapWithKeys(fn ($i) => [$i->exercise->name => $i->sort_order])->all();
    }

    // ---- adding -----------------------------------------------------------------------------------------------

    public function test_the_page_offers_the_builder_even_before_a_trainer_has_planned_anything(): void
    {
        $this->exercise('Push-ups');

        $this->actingAs($this->customer())->get(route('my-schedule'))
            ->assertOk()->assertSee('No workouts assigned yet')->assertSee('Add my own exercise')->assertSee('Push-ups')->assertSee('Add to my week');
    }

    public function test_a_member_adds_an_exercise_to_several_days(): void
    {
        $push = $this->exercise('Push-ups');
        $me = $this->customer();

        $this->add($me, $push, [5, 1], ['notes' => 'Slow on the way down'])
            ->assertRedirect(route('my-schedule', ['day' => 1]))->assertSessionHas('success', 'Push-ups added to 2 days.');

        $items = ScheduledExercise::where('customer_id', $me->id)->orderBy('day_of_week')->get();
        $this->assertSame([1, 5], $items->pluck('day_of_week')->all());

        foreach ($items as $item) {
            $this->assertTrue($item->by_member);
            $this->assertNull($item->trainer_id);
            $this->assertSame([3, 12, 45, 1, 'Slow on the way down'], [$item->sets, $item->reps, $item->rest_seconds, $item->sort_order, $item->notes]);
        }

        $this->actingAs($me)->get(route('my-schedule', ['day' => 1]))
            ->assertSee('Added by me')->assertSee('My note:')->assertSee('Slow on the way down')->assertDontSee('Trainer note:');
    }

    public function test_my_exercises_follow_the_trainers_and_are_numbered_on(): void
    {
        $me = $this->customer();
        $this->trainerItem($me, $this->exercise('Trainer squat'));
        $this->add($me, $this->exercise('My curl'));

        // Each side counts from 1; on screen the trainer's come first.
        $this->assertSame(['My curl' => 1], $this->rows($me));
        $this->actingAs($me)->get(route('my-schedule'))->assertSeeInOrder(['Exercise 1 of 2', 'Trainer squat', 'Exercise 2 of 2', 'My curl']);
        $this->actingAs($me)->get(route('dashboard'))->assertSeeInOrder(['Trainer squat', 'My curl']);
    }

    public function test_a_day_that_already_has_the_exercise_is_skipped(): void
    {
        $squat = $this->exercise('Squat');
        $me = $this->customer();
        $this->trainerItem($me, $squat, 1);

        $this->add($me, $squat, [1, 2])->assertSessionHas('success', 'Squat added to 1 day (1 already had it).');
        $this->add($me, $squat, [1, 2])->assertSessionHas('error', 'Squat added to 0 days (2 already had it).');

        $this->assertSame(2, ScheduledExercise::where('customer_id', $me->id)->count());
        $this->assertSame(4, ScheduledExercise::where('customer_id', $me->id)->where('day_of_week', 1)->value('sets'));
    }

    public function test_a_day_holds_only_so_many_of_my_own(): void
    {
        $me = $this->customer();

        foreach (range(1, ScheduledExercise::MEMBER_LIMIT_PER_DAY) as $i) {
            $this->ownItem($me, $this->exercise("Own {$i}"), 1, $i);
        }

        // The trainer's exercises do not count against the limit.
        $this->trainerItem($me, $this->exercise('Trainer one'), 2);

        $this->add($me, $this->exercise('One more'), [1, 2])->assertSessionHas('success');

        $this->assertSame(ScheduledExercise::MEMBER_LIMIT_PER_DAY, ScheduledExercise::addedByMember()->where('day_of_week', 1)->count());
        $this->assertSame(1, ScheduledExercise::addedByMember()->where('day_of_week', 2)->count());
    }

    public function test_only_active_exercises_from_shown_muscle_groups_can_be_added(): void
    {
        $me = $this->customer();
        $retired = $this->exercise('Retired move', ['is_active' => false]);
        $hidden = $this->exercise('Hidden group move', ['muscle_group' => 'glutes']);
        MuscleGroup::where('key', 'glutes')->firstOrFail()->update(['is_active' => false]);

        foreach ([$retired, $hidden] as $exercise) {
            $this->add($me, $exercise)->assertSessionHasErrors('exercise_id');
        }

        $this->actingAs($me)->post(route('my-schedule.exercises.store'), ['exercise_id' => 99999, 'days' => [1], 'sets' => 3, 'reps' => 10])->assertSessionHasErrors('exercise_id');
        $this->assertSame(0, ScheduledExercise::count());
        $this->actingAs($me)->get(route('my-schedule'))->assertDontSee('Retired move')->assertDontSee('Hidden group move');
    }

    public function test_the_form_is_validated(): void
    {
        $me = $this->customer();
        $push = $this->exercise('Push-ups');

        $this->actingAs($me)->post(route('my-schedule.exercises.store'), ['exercise_id' => $push->id, 'days' => [], 'sets' => 0])
            ->assertSessionHasErrors(['days', 'sets', 'reps', 'duration_minutes']);
        $this->add($me, $push, [8])->assertSessionHasErrors('days.0');
        $this->add($me, $push, [1, 1])->assertSessionHasErrors();
        $this->add($me, $push, [1], ['sets' => 21, 'reps' => 500, 'notes' => str_repeat('a', 501)])->assertSessionHasErrors(['sets', 'reps', 'notes']);
        $this->assertSame(0, ScheduledExercise::count());
    }

    public function test_a_member_cannot_pass_their_addition_off_as_the_trainers(): void
    {
        $me = $this->customer();
        $other = $this->customer();

        $this->add($me, $this->exercise('Push-ups'), [1], ['by_member' => 0, 'trainer_id' => $other->id, 'customer_id' => $other->id]);

        $item = ScheduledExercise::sole();
        $this->assertSame([$me->id, null, true], [$item->customer_id, $item->trainer_id, $item->by_member]);
    }

    public function test_an_exercise_against_my_injury_needs_a_yes_first(): void
    {
        $me = $this->customer();
        $me->fitnessProfile()->create(['limitations' => ['shoulder']]);
        $press = $this->exercise('Overhead press', ['avoid_for' => ['shoulder', 'neck']]);

        $this->add($me, $press)->assertSessionHasErrors('accept_caution');
        $this->assertSame(0, ScheduledExercise::count());
        $this->actingAs($me)->get(route('my-schedule'))->assertSee('Overhead press (take care: Shoulder problem)')->assertSee('Add it anyway');

        $this->add($me, $press, [self::WEDNESDAY], ['accept_caution' => 1])->assertSessionHas('success');

        // The warning stays on the card afterwards.
        $this->actingAs($me)->get(route('my-schedule'))->assertSee('Not advised with: Shoulder problem.');
    }

    public function test_without_limitations_there_is_nothing_to_confirm(): void
    {
        $this->exercise('Overhead press', ['avoid_for' => ['shoulder']]);

        $this->actingAs($this->customer())->get(route('my-schedule'))->assertDontSee('take care:')->assertDontSee('Add it anyway');
    }

    public function test_the_body_chart_links_into_the_form_with_the_exercise_picked(): void
    {
        $me = $this->customer();
        $push = $this->exercise('Push-ups');

        $this->actingAs($me)->get(route('my-body-chart', ['muscle' => 'chest']))->assertSee(route('my-schedule', ['add' => $push->id]).'#add', false);
        $html = $this->actingAs($me)->get(route('my-schedule', ['add' => $push->id]))
            ->assertSee('<option value="'.$push->id.'" selected', false)->getContent();
        $this->assertMatchesRegularExpression('/<details id="add"[^>]*\sopen\s*>/', $html);

        // Without the link the form stays folded away.
        $html = $this->actingAs($me)->get(route('my-schedule'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/<details id="add"[^>]*\sopen\s*>/', $html);
    }

    // ---- changing my own --------------------------------------------------------------------------------------

    public function test_my_own_exercise_can_be_changed(): void
    {
        $me = $this->customer();
        $item = $this->ownItem($me, $this->exercise('Plank'), 3, 1, ['notes' => 'old']);

        $this->actingAs($me)->put(route('my-schedule.exercises.update', $item), ['sets' => 5, 'duration_minutes' => 2, 'rest_seconds' => 30])
            ->assertRedirect(route('my-schedule', ['day' => 3]))->assertSessionHas('success');

        $item->refresh();
        $this->assertSame([5, null, 2, 30, null, true], [$item->sets, $item->reps, $item->duration_minutes, $item->rest_seconds, $item->notes, $item->by_member]);

        $this->actingAs($me)->put(route('my-schedule.exercises.update', $item), ['sets' => 5])->assertSessionHasErrors('reps');
    }

    public function test_changing_cannot_move_it_to_another_day_or_exercise(): void
    {
        $me = $this->customer();
        $item = $this->ownItem($me, $this->exercise('Plank'));
        $other = $this->exercise('Other');

        $this->actingAs($me)->put(route('my-schedule.exercises.update', $item), ['sets' => 2, 'reps' => 5, 'day_of_week' => 6, 'exercise_id' => $other->id, 'by_member' => 0]);

        $item->refresh();
        $this->assertSame([self::WEDNESDAY, true], [$item->day_of_week, $item->by_member]);
        $this->assertNotSame($other->id, $item->exercise_id);
    }

    public function test_i_reorder_my_own_without_touching_the_trainers(): void
    {
        $me = $this->customer();
        $this->trainerItem($me, $this->exercise('T1'), self::WEDNESDAY, 1);
        $this->trainerItem($me, $this->exercise('T2'), self::WEDNESDAY, 2);
        $this->ownItem($me, $this->exercise('Mine A'), self::WEDNESDAY, 1);
        $b = $this->ownItem($me, $this->exercise('Mine B'), self::WEDNESDAY, 2);

        $this->actingAs($me)->post(route('my-schedule.exercises.move', $b), ['direction' => 'up'])->assertRedirect();
        // Already first among mine: it cannot climb above the trainer's.
        $this->actingAs($me)->post(route('my-schedule.exercises.move', $b), ['direction' => 'up']);

        $this->assertSame(['Mine B' => 1, 'Mine A' => 2], $this->rows($me));
        $this->assertSame(['T1' => 1, 'T2' => 2], $this->rows($me, own: false));
        $this->actingAs($me)->post(route('my-schedule.exercises.move', $b), ['direction' => 'sideways'])->assertSessionHasErrors('direction');
    }

    public function test_i_can_remove_my_own_and_the_rest_close_up(): void
    {
        $me = $this->customer();
        $this->trainerItem($me, $this->exercise('T1'));
        $a = $this->ownItem($me, $this->exercise('Mine A'), self::WEDNESDAY, 1);
        $this->ownItem($me, $this->exercise('Mine B'), self::WEDNESDAY, 2);
        $this->tick($a);

        $this->actingAs($me)->delete(route('my-schedule.exercises.destroy', $a))->assertSessionHas('success');

        $this->assertSame(['Mine B' => 1], $this->rows($me));
        $this->assertSame(['T1' => 1], $this->rows($me, own: false));
        $this->assertSame(0, ExerciseCompletion::count());
    }

    public function test_the_trainers_exercises_cannot_be_changed_through_my_routes(): void
    {
        $me = $this->customer();
        $item = $this->trainerItem($me, $this->exercise('Trainer squat'));

        $this->actingAs($me)->put(route('my-schedule.exercises.update', $item), ['sets' => 1, 'reps' => 1])->assertNotFound();
        $this->actingAs($me)->post(route('my-schedule.exercises.move', $item), ['direction' => 'up'])->assertNotFound();
        $this->actingAs($me)->delete(route('my-schedule.exercises.destroy', $item))->assertNotFound();

        $this->assertSame(4, $item->fresh()->sets);
        $this->actingAs($me)->get(route('my-schedule'))->assertDontSee(route('my-schedule.exercises.destroy', $item), false)->assertDontSee('Added by me');
    }

    public function test_another_members_exercises_cannot_be_touched(): void
    {
        $owner = $this->customer();
        $item = $this->ownItem($owner, $this->exercise('Theirs'));
        $me = $this->customer();

        $this->actingAs($me)->put(route('my-schedule.exercises.update', $item), ['sets' => 1, 'reps' => 1])->assertNotFound();
        $this->actingAs($me)->post(route('my-schedule.exercises.move', $item), ['direction' => 'up'])->assertNotFound();
        $this->actingAs($me)->delete(route('my-schedule.exercises.destroy', $item))->assertNotFound();
        $this->actingAs($me)->get(route('my-schedule'))->assertDontSee(route('my-schedule.exercises.destroy', $item), false);

        $this->assertSame(2, $item->fresh()->sets);
    }

    public function test_i_tick_off_my_own_exercise_like_any_other(): void
    {
        $me = $this->customer();
        $item = $this->ownItem($me, $this->exercise('Mine'));

        $this->actingAs($me)->post(route('my-schedule.complete', $item));

        $this->assertSame(1, ExerciseCompletion::where('scheduled_exercise_id', $item->id)->count());
        $this->actingAs($me)->get(route('my-schedule'))->assertSee('1 of 1 exercises done');
    }

    // ---- who may build ----------------------------------------------------------------------------------------

    public function test_without_the_permission_there_is_no_builder_and_the_routes_are_closed(): void
    {
        $me = $this->customer();
        $item = $this->ownItem($me, $this->exercise('Mine'));
        $push = $this->exercise('Push-ups');
        Role::findByName(RoleName::Customer->value)->revokePermissionTo('my_schedule.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $me = $me->fresh();

        $this->actingAs($me)->get(route('my-schedule'))->assertOk()->assertSee('Mine')
            ->assertDontSee('Add my own exercise')->assertDontSee(route('my-schedule.exercises.destroy', $item), false);
        $this->actingAs($me)->get(route('my-body-chart', ['muscle' => 'chest']))->assertDontSee('Add to my week');
        $this->add($me, $push)->assertForbidden();
        $this->actingAs($me)->put(route('my-schedule.exercises.update', $item), ['sets' => 1, 'reps' => 1])->assertForbidden();
        $this->actingAs($me)->delete(route('my-schedule.exercises.destroy', $item))->assertForbidden();
    }

    public function test_an_expired_member_cannot_build(): void
    {
        $me = $this->customer();
        Membership::create([
            'customer_id' => $me->id, 'plan_id' => MembershipPlan::factory()->create(['grace_days' => 0])->id,
            'starts_on' => now()->subDays(60)->toDateString(), 'ends_on' => now()->subDays(30)->toDateString(),
            'amount_paid' => 1000, 'payment_method' => 'cash',
        ]);

        $this->add($me, $this->exercise('Push-ups'))->assertRedirect(route('my-membership'));
        $this->assertSame(0, ScheduledExercise::count());
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->post(route('my-schedule.exercises.store'))->assertRedirect(route('login'));
    }

    // ---- the trainer's side -----------------------------------------------------------------------------------

    private function client(User $trainer, string $name = 'Client'): User
    {
        return $this->customer(['name' => $name, 'trainer_id' => $trainer->id]);
    }

    public function test_the_trainer_sees_the_additions_read_only(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->client($trainer);
        $planned = $this->trainerItem($client, $this->exercise('Planned squat'), trainer: $trainer);
        $own = $this->ownItem($client, $this->exercise('Their curl'), overrides: ['notes' => 'felt good']);

        $this->actingAs($trainer)->get(route('admin.schedules.show', $client))
            ->assertOk()->assertSee('Added by the client (read-only)')->assertSee('Their curl')->assertSee('felt good')
            ->assertSee(route('admin.schedules.items.edit', [$client, $planned]), false)
            ->assertDontSee(route('admin.schedules.items.edit', [$client, $own]), false)
            ->assertDontSee(route('admin.schedules.items.destroy', [$client, $own]), false);

        $this->actingAs($trainer)->get(route('admin.schedules.items.edit', [$client, $own]))->assertNotFound();
        $this->actingAs($trainer)->put(route('admin.schedules.items.update', [$client, $own]), ['exercise_id' => $own->exercise_id, 'day_of_week' => 3, 'sets' => 9, 'reps' => 9])->assertNotFound();
        $this->actingAs($trainer)->post(route('admin.schedules.items.move', [$client, $own]), ['direction' => 'up'])->assertNotFound();
        $this->actingAs($trainer)->delete(route('admin.schedules.items.destroy', [$client, $own]))->assertNotFound();
        $this->assertSame(2, $own->fresh()->sets);
    }

    public function test_the_trainer_is_warned_about_a_risky_addition_only_with_profile_access(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->client($trainer);
        $client->fitnessProfile()->create(['limitations' => ['knee']]);
        $this->ownItem($client, $this->exercise('Jump squat', ['avoid_for' => ['knee']]));

        $this->actingAs($trainer)->get(route('admin.schedules.show', $client))->assertSee('Check with them:')->assertSee('not advised with Knee problem');

        Role::findByName(RoleName::Trainer->value)->revokePermissionTo('fitness_profiles.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($trainer->fresh())->get(route('admin.schedules.show', $client))->assertSee('Jump squat')->assertDontSee('Check with them:')->assertDontSee('Knee problem');
    }

    public function test_the_trainers_progress_figures_leave_the_additions_out(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->client($trainer);
        $this->trainerItem($client, $this->exercise('Planned'), trainer: $trainer);
        $own = $this->ownItem($client, $this->exercise('Own'));
        $this->tick($own);

        $this->actingAs($trainer)->get(route('admin.schedules.show', $client))->assertSee('0 of 1 done');

        $page = $this->actingAs($trainer)->get(route('admin.schedules.index'))->assertOk();
        $this->assertSame(1, $page->viewData('customers')->firstWhere('id', $client->id)->scheduled_exercises_count);

        $panel = $this->actingAs($trainer)->get(route('dashboard'))->viewData('trainerPanel');
        $this->assertSame([1, 0], [$panel['today']->first()['planned'], $panel['today']->first()['done']]);
    }

    public function test_a_client_who_only_added_their_own_still_needs_a_plan(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->client($trainer);
        $this->ownItem($client, $this->exercise('Own'));

        $panel = $this->actingAs($trainer)->get(route('dashboard'))->viewData('trainerPanel');

        $this->assertSame(1, $panel['withoutPlan']);
        $this->assertCount(0, $panel['today']);
    }

    public function test_assigning_what_the_member_already_added_takes_it_over_and_keeps_the_ticks(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->client($trainer);
        $squat = $this->exercise('Squat');
        $this->trainerItem($client, $this->exercise('Planned'), self::WEDNESDAY, 1, $trainer);
        $own = $this->ownItem($client, $squat, self::WEDNESDAY, 1, ['notes' => 'my note']);
        $this->ownItem($client, $this->exercise('Other own'), self::WEDNESDAY, 2);
        $this->tick($own);

        $this->actingAs($trainer)->post(route('admin.schedules.items.store', $client), ['exercise_id' => $squat->id, 'days' => [self::WEDNESDAY], 'sets' => 5, 'reps' => 5])
            ->assertSessionHas('success', 'Added to 1 day.');

        $item = $own->fresh();
        $this->assertSame([false, $trainer->id, 5, 5, null, 2], [$item->by_member, $item->trainer_id, $item->sets, $item->reps, $item->notes, $item->sort_order]);
        $this->assertSame(1, $item->completions()->count());
        $this->assertSame(['Other own' => 1], $this->rows($client));
        $this->assertSame(['Planned' => 1, 'Squat' => 2], $this->rows($client, own: false));
    }

    public function test_a_trainer_moving_an_item_onto_the_members_copy_replaces_it(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->client($trainer);
        $squat = $this->exercise('Squat');
        $planned = $this->trainerItem($client, $squat, 1, 1, $trainer);
        $own = $this->ownItem($client, $squat, self::WEDNESDAY);
        $this->tick($own);

        $this->actingAs($trainer)->put(route('admin.schedules.items.update', [$client, $planned]), ['exercise_id' => $squat->id, 'day_of_week' => self::WEDNESDAY, 'sets' => 4, 'reps' => 8])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertNull($own->fresh());
        $this->assertSame(self::WEDNESDAY, $planned->fresh()->day_of_week);
        $this->assertSame(1, $planned->completions()->count());
    }

    public function test_a_trainer_changing_the_exercise_to_one_the_member_added_replaces_it(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->client($trainer);
        $planned = $this->trainerItem($client, $this->exercise('Old'), trainer: $trainer);
        $curl = $this->exercise('Curl');
        $own = $this->ownItem($client, $curl);

        $this->actingAs($trainer)->put(route('admin.schedules.items.update', [$client, $planned]), ['exercise_id' => $curl->id, 'day_of_week' => self::WEDNESDAY, 'sets' => 4, 'reps' => 8])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertNull($own->fresh());
        $this->assertSame($curl->id, $planned->fresh()->exercise_id);
    }

    public function test_replacing_a_schedule_keeps_what_the_member_added(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $source = $this->client($trainer, 'Source');
        $target = $this->client($trainer, 'Target');
        $this->trainerItem($source, $this->exercise('New plan move'), 1, 1, $trainer);
        $old = $this->trainerItem($target, $this->exercise('Old plan move'), 2, 1, $trainer);
        $own = $this->ownItem($target, $this->exercise('Target own'), 2);
        $this->tick($own);
        Role::findByName(RoleName::Trainer->value)->givePermissionTo('schedules.delete');

        $this->actingAs($trainer)->post(route('admin.schedules.copy', $target), ['source_id' => $source->id, 'mode' => 'replace'])->assertSessionHas('success');

        $this->assertNull($old->fresh());
        $this->assertNotNull($own->fresh());
        $this->assertSame(1, ExerciseCompletion::count());
        $this->assertSame(['Target own' => 1], $this->rows($target, 2));
        $this->assertSame(['New plan move' => 1], $this->rows($target, 1, false));
    }

    public function test_copies_and_templates_never_carry_the_members_own_picks(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $source = $this->client($trainer, 'Source');
        $target = $this->client($trainer, 'Target');
        $this->trainerItem($source, $this->exercise('Plan move'), 1, 1, $trainer);
        $this->ownItem($source, $this->exercise('Private pick'), 1, 1, ['notes' => 'private note']);

        $this->actingAs($trainer)->post(route('admin.schedules.copy', $target), ['source_id' => $source->id, 'mode' => 'add']);
        $this->actingAs($trainer)->post(route('admin.schedules.templates.store', $source), ['name' => 'From source']);

        $this->assertSame(['Plan move'], $target->scheduledExercises()->get()->map->exercise->pluck('name')->all());
        $this->assertSame(['Plan move'], ScheduleTemplate::sole()->items()->get()->map->exercise->pluck('name')->all());
    }

    public function test_a_client_with_only_own_picks_is_not_a_source_to_copy_from(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $source = $this->client($trainer, 'Only own');
        $target = $this->client($trainer, 'Target');
        $this->ownItem($source, $this->exercise('Private pick'));

        $this->assertCount(0, $this->actingAs($trainer)->get(route('admin.schedules.show', $target))->viewData('sources'));
        $this->actingAs($trainer)->post(route('admin.schedules.copy', $target), ['source_id' => $source->id, 'mode' => 'add'])->assertSessionHas('error');
        $this->assertSame(0, $target->scheduledExercises()->count());
    }

    public function test_suggestions_still_include_what_the_member_added_themselves(): void
    {
        $client = $this->customer();
        $this->trainerItem($client, $this->exercise('Already planned'));
        $this->ownItem($client, $this->exercise('Own pick'));

        $names = app(ExerciseSuggester::class)->suggest($client)->pluck('exercise.name')->all();

        $this->assertContains('Own pick', $names);
        $this->assertNotContains('Already planned', $names);
    }

    public function test_the_user_page_says_which_exercises_the_member_added(): void
    {
        $client = $this->customer();
        $this->ownItem($client, $this->exercise('Own pick'));

        $this->actingAs($this->admin())->get(route('admin.users.show', [$client, 'tab' => 'workout']))->assertSee('Own pick')->assertSee('added by them');
    }
}
