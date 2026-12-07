<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\ExerciseCompletion;
use App\Models\ScheduledExercise;
use App\Models\ScheduleTemplate;
use App\Models\ScheduleTemplateItem;
use App\Models\User;
use Spatie\Permission\Models\Role;

/** Copying a schedule between clients, and schedule templates (T7). */
class ScheduleReuseTest extends RbacTestCase
{
    private User $trainer;

    private User $source;

    private User $target;

    private Exercise $squat;

    private Exercise $press;

    private Exercise $row;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trainer = $this->userWithRole(RoleName::Trainer);
        $this->source = $this->customer(['name' => 'Source Sana', 'trainer_id' => $this->trainer->id]);
        $this->target = $this->customer(['name' => 'Target Tarun', 'trainer_id' => $this->trainer->id]);

        $this->squat = Exercise::factory()->create(['name' => 'Squat']);
        $this->press = Exercise::factory()->create(['name' => 'Bench Press']);
        $this->row = Exercise::factory()->create(['name' => 'Cable Row']);
    }

    private function give(User $client, Exercise $exercise, int $day, int $order, array $overrides = []): ScheduledExercise
    {
        return ScheduledExercise::create($overrides + [
            'customer_id' => $client->id, 'trainer_id' => $this->trainer->id, 'exercise_id' => $exercise->id,
            'day_of_week' => $day, 'sort_order' => $order, 'sets' => 3, 'reps' => 10,
        ]);
    }

    /** Source: Mon squat (4x8, rest 90, a note), Mon press, Wed row (a 20 minute one). */
    private function sourceSchedule(): void
    {
        $this->give($this->source, $this->squat, 1, 1, ['sets' => 4, 'reps' => 8, 'rest_seconds' => 90, 'notes' => 'Slow tempo']);
        $this->give($this->source, $this->press, 1, 2);
        $this->give($this->source, $this->row, 3, 1, ['sets' => 2, 'reps' => null, 'duration_minutes' => 20]);
    }

    private function copy(array $data = [], ?User $by = null, ?User $into = null)
    {
        return $this->actingAs($by ?? $this->trainer)->post(route('admin.schedules.copy', $into ?? $this->target), $data + ['source_id' => $this->source->id, 'mode' => 'add']);
    }

    // ---- copy from another client -------------------------------------------------------------

    public function test_a_schedule_is_copied_with_everything_on_each_exercise(): void
    {
        $this->sourceSchedule();

        $this->copy()->assertRedirect(route('admin.schedules.show', $this->target))
            ->assertSessionHas('success', 'Added 3 exercises from Source Sana.');

        $items = $this->target->scheduledExercises()->orderBy('day_of_week')->orderBy('sort_order')->get();

        $this->assertSame([[1, 'Squat'], [1, 'Bench Press'], [3, 'Cable Row']], $items->map(fn ($i) => [$i->day_of_week, $i->exercise->name])->all());
        $this->assertSame([1, 2, 1], $items->pluck('sort_order')->all());
        $this->assertSame([4, 8, 90, 'Slow tempo'], [$items[0]->sets, $items[0]->reps, $items[0]->rest_seconds, $items[0]->notes]);
        $this->assertSame([2, null, 20], [$items[2]->sets, $items[2]->reps, $items[2]->duration_minutes]);
        // The one copying becomes the trainer on the new items, and the source is untouched.
        $this->assertSame([$this->trainer->id], $items->pluck('trainer_id')->unique()->all());
        $this->assertSame(3, $this->source->scheduledExercises()->count());
    }

    public function test_adding_keeps_what_is_there_skips_duplicates_and_appends_in_order(): void
    {
        $this->sourceSchedule();
        $this->give($this->target, $this->squat, 1, 1, ['sets' => 5]);                 // already on Monday: skipped
        $this->give($this->target, $this->row, 2, 1);                                   // different day: stays

        $this->copy()->assertSessionHas('success', 'Added 2 exercises from Source Sana (1 already on the schedule).');

        $this->assertSame(4, $this->target->scheduledExercises()->count());
        $this->assertSame(5, $this->target->scheduledExercises()->where('exercise_id', $this->squat->id)->value('sets'));   // the target's own version stays
        // The copied press goes after what Monday already had.
        $this->assertSame(2, $this->target->scheduledExercises()->where('exercise_id', $this->press->id)->value('sort_order'));
    }

    public function test_replacing_removes_the_old_schedule_and_its_ticks(): void
    {
        $this->sourceSchedule();
        $old = $this->give($this->target, $this->row, 5, 1);
        ExerciseCompletion::create(['customer_id' => $this->target->id, 'scheduled_exercise_id' => $old->id, 'completed_on' => now()->toDateString()]);

        $this->copy(['mode' => 'replace'])->assertSessionHas('success', 'Schedule replaced: 3 exercises from Source Sana.');

        $this->assertSame(3, $this->target->scheduledExercises()->count());
        $this->assertNull(ScheduledExercise::find($old->id));
        $this->assertSame(0, ExerciseCompletion::count());
        $this->assertTrue(AuditLog::where('action', 'schedule.replaced')->exists());
    }

    public function test_replacing_needs_the_delete_permission(): void
    {
        $this->sourceSchedule();
        $this->give($this->target, $this->row, 5, 1);
        Role::findByName('trainer')->revokePermissionTo('schedules.delete');

        $this->copy(['mode' => 'replace'])->assertSessionHasErrors('mode');
        $this->assertSame(1, $this->target->scheduledExercises()->count());

        $this->copy()->assertSessionHas('success');           // adding is still fine
        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->target))->assertOk()->assertDontSee('value="replace"', false);
    }

    public function test_exercises_switched_off_in_the_library_are_left_out(): void
    {
        $this->sourceSchedule();
        $this->press->update(['is_active' => false]);

        $this->copy()->assertSessionHas('success', 'Added 2 exercises from Source Sana (1 left out: switched off in the exercise library).');

        $this->assertNull($this->target->scheduledExercises()->where('exercise_id', $this->press->id)->first());
    }

    public function test_when_nothing_can_be_copied_nothing_is_removed(): void
    {
        $this->sourceSchedule();
        Exercise::query()->update(['is_active' => false]);
        $keep = $this->give($this->target, $this->squat, 6, 1);

        $this->copy(['mode' => 'replace'])->assertSessionHas('error');

        $this->assertNotNull(ScheduledExercise::find($keep->id));
    }

    public function test_copying_from_a_client_with_nothing_scheduled_says_so(): void
    {
        $empty = $this->customer(['trainer_id' => $this->trainer->id]);
        $this->give($this->target, $this->squat, 1, 1);

        $this->copy(['source_id' => $empty->id, 'mode' => 'replace'])->assertSessionHas('error');

        $this->assertSame(1, $this->target->scheduledExercises()->count());
    }

    public function test_only_own_clients_can_be_the_source_or_the_target(): void
    {
        $this->sourceSchedule();
        $other = $this->customer(['trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);
        $this->give($other, $this->squat, 2, 1);

        $this->copy(['source_id' => $other->id])->assertSessionHasErrors('source_id');          // someone else's client as the source
        $this->copy(['source_id' => $this->target->id])->assertSessionHasErrors('source_id');   // a client onto themselves
        $this->copy(['source_id' => $this->trainer->id])->assertSessionHasErrors('source_id');  // not a customer
        $this->copy(['source_id' => 99999])->assertSessionHasErrors('source_id');
        $this->copy([], null, $other)->assertNotFound();                                        // someone else's client as the target

        $this->assertSame(0, $this->target->scheduledExercises()->count());
        $this->assertSame(1, $other->scheduledExercises()->count());
    }

    public function test_an_admin_can_copy_between_any_clients(): void
    {
        $this->sourceSchedule();
        $stranger = $this->customer();

        $this->copy([], $this->admin(), $stranger)->assertSessionHas('success');

        $this->assertSame(3, $stranger->scheduledExercises()->count());
    }

    public function test_copying_needs_the_schedule_create_permission(): void
    {
        $this->sourceSchedule();

        $this->copy([], $this->customer())->assertForbidden();
        Role::findByName('trainer')->revokePermissionTo('schedules.create');
        $this->copy()->assertForbidden();
        $this->assertSame(0, $this->target->scheduledExercises()->count());
    }

    // ---- templates ----------------------------------------------------------------------------

    private function save(array $data = [], ?User $by = null, ?User $from = null)
    {
        return $this->actingAs($by ?? $this->trainer)->post(route('admin.schedules.templates.store', $from ?? $this->source), $data + ['name' => 'Beginner 3 days', 'description' => 'Full body']);
    }

    private function template(): ScheduleTemplate
    {
        $this->sourceSchedule();
        $this->save();

        return ScheduleTemplate::firstOrFail();
    }

    public function test_a_schedule_can_be_saved_as_a_template(): void
    {
        $this->sourceSchedule();

        $this->save()->assertSessionHas('success', 'Saved as the template Beginner 3 days (3 exercises).');

        $template = ScheduleTemplate::firstOrFail();
        $this->assertSame('Full body', $template->description);
        $this->assertSame($this->trainer->id, $template->created_by);
        $this->assertSame([[1, 1, 'Slow tempo'], [1, 2, null], [3, 1, null]], $template->items->map(fn ($i) => [$i->day_of_week, $i->sort_order, $i->notes])->all());
        $this->assertTrue(AuditLog::where('action', 'scheduletemplate.created')->exists());
    }

    public function test_a_template_needs_a_name_and_something_to_save(): void
    {
        $this->sourceSchedule();

        $this->save(['name' => ''])->assertSessionHasErrors('name');
        $this->save(['name' => 'x'])->assertSessionHasErrors('name');
        $this->save([], null, $this->target)->assertSessionHas('error');        // nothing scheduled on the target

        $this->assertSame(0, ScheduleTemplate::count());
    }

    public function test_saving_is_only_for_own_clients_and_needs_the_permission(): void
    {
        $this->sourceSchedule();
        $other = $this->customer(['trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);

        $this->save([], null, $other)->assertNotFound();

        Role::findByName('trainer')->revokePermissionTo('schedule_templates.create');
        $this->save()->assertForbidden();
        $this->assertSame(0, ScheduleTemplate::count());
    }

    public function test_a_template_can_be_applied_to_a_client(): void
    {
        $template = $this->template();

        $this->actingAs($this->trainer)->post(route('admin.schedules.templates.apply', [$this->target, $template]), ['mode' => 'add'])
            ->assertRedirect(route('admin.schedules.show', $this->target))
            ->assertSessionHas('success', 'Added 3 exercises from the template Beginner 3 days.');

        $this->assertSame(3, $this->target->scheduledExercises()->count());
        $this->assertSame(3, $template->items()->count());
    }

    public function test_a_template_can_replace_a_schedule(): void
    {
        $template = $this->template();
        $this->give($this->target, $this->row, 6, 1);

        $this->actingAs($this->trainer)->post(route('admin.schedules.templates.apply', [$this->target, $template]), ['mode' => 'replace'])->assertSessionHas('success');

        $this->assertSame(3, $this->target->scheduledExercises()->count());
        $this->assertNull($this->target->scheduledExercises()->where('day_of_week', 6)->first());
    }

    public function test_templates_are_shared_between_trainers(): void
    {
        $template = $this->template();
        $colleague = $this->userWithRole(RoleName::Trainer);
        $theirs = $this->customer(['trainer_id' => $colleague->id]);

        $this->actingAs($colleague)->post(route('admin.schedules.templates.apply', [$theirs, $template]), ['mode' => 'add'])->assertSessionHas('success');
        $this->actingAs($colleague)->get(route('admin.schedules.show', $theirs))->assertOk()->assertSee('Beginner 3 days');

        // Applying one to someone else's client is still not allowed.
        $this->actingAs($colleague)->post(route('admin.schedules.templates.apply', [$this->target, $template]), ['mode' => 'add'])->assertNotFound();
    }

    public function test_applying_a_template_needs_the_view_permission(): void
    {
        $template = $this->template();
        Role::findByName('trainer')->revokePermissionTo('schedule_templates.view');

        $this->actingAs($this->trainer)->post(route('admin.schedules.templates.apply', [$this->target, $template]), ['mode' => 'add'])->assertForbidden();
        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->target))->assertOk()->assertDontSee('Beginner 3 days');
    }

    public function test_only_the_author_or_an_admin_can_delete_a_template_and_clients_keep_their_schedules(): void
    {
        $template = $this->template();
        $this->actingAs($this->trainer)->post(route('admin.schedules.templates.apply', [$this->target, $template]), ['mode' => 'add']);
        $colleague = $this->userWithRole(RoleName::Trainer);

        $this->actingAs($colleague)->delete(route('admin.schedule-templates.destroy', $template))->assertForbidden();
        $this->assertNotNull(ScheduleTemplate::find($template->id));

        $this->actingAs($this->trainer)->delete(route('admin.schedule-templates.destroy', $template))->assertSessionHas('success');
        $this->assertSame(0, ScheduleTemplate::count());
        $this->assertSame(0, ScheduleTemplateItem::count());
        $this->assertSame(3, $this->target->scheduledExercises()->count());

        $this->save(['name' => 'Second template']);
        $again = ScheduleTemplate::where('name', 'Second template')->firstOrFail();
        $this->actingAs($this->admin())->delete(route('admin.schedule-templates.destroy', $again))->assertSessionHas('success');
        $this->assertSame(0, ScheduleTemplate::count());
    }

    public function test_deleting_an_exercise_only_removes_it_from_templates(): void
    {
        $template = $this->template();
        ScheduledExercise::where('exercise_id', $this->press->id)->delete();   // as if it were on nobody's schedule

        $this->press->delete();

        $this->assertSame(2, $template->items()->count());
    }

    // ---- the page -----------------------------------------------------------------------------

    public function test_the_schedule_page_offers_other_clients_and_templates(): void
    {
        $this->sourceSchedule();
        $this->save();
        $emptyClient = $this->customer(['name' => 'No Plan Nadia', 'trainer_id' => $this->trainer->id]);
        $other = $this->customer(['name' => 'Someone Elses', 'trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);
        $this->give($other, $this->squat, 2, 1);

        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->target))
            ->assertOk()
            ->assertSee('Copy or reuse a schedule')
            ->assertSee('Source Sana (3 exercises)')
            ->assertSee('Beginner 3 days (3 exercises)')
            ->assertSee('value="replace"', false)
            ->assertDontSee('No Plan Nadia')->assertDontSee('Someone Elses')
            ->assertDontSee('Target Tarun (');                      // never offered as a source for itself
    }

    public function test_the_save_form_waits_for_a_schedule(): void
    {
        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->target))->assertOk()->assertSee('There is nothing on the schedule to save yet');
    }

    public function test_the_panel_is_hidden_without_the_create_permission(): void
    {
        Role::findByName('trainer')->revokePermissionTo('schedules.create');

        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->target))->assertOk()->assertDontSee('Copy or reuse a schedule');
    }

    public function test_trainers_and_admins_get_the_template_permissions_by_default(): void
    {
        foreach (['trainer', 'admin'] as $role) {
            foreach (['view', 'create', 'delete'] as $action) {
                $this->assertTrue(Role::findByName($role)->hasPermissionTo("schedule_templates.{$action}"), "{$role} should have schedule_templates.{$action}");
            }
        }

        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('schedule_templates.view'));
    }
}
