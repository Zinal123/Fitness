<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\BodyPart;
use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\Video;

/** The body chart: editable body parts and the muscle groups mapped to them (A10). */
class BodyChartTest extends RbacTestCase
{
    private function muscle(array $overrides = []): MuscleGroup
    {
        return MuscleGroup::create($overrides + ['key' => 'forearms', 'label' => 'Forearms', 'sort_order' => 5, 'is_active' => true, 'is_system' => false]);
    }

    private function video(string $category): Video
    {
        return Video::create(['title' => 'V '.$category, 'category' => $category, 'difficulty' => 'beginner', 'duration_seconds' => 60, 'video_path' => 'videos/x.mp4', 'video_mime' => 'video/mp4', 'video_size' => 1, 'is_published' => true, 'published_at' => now()]);
    }

    private function createExercise(string $group, array $overrides = [])
    {
        return $this->actingAs($this->admin())->post(route('admin.exercises.store'), $overrides + ['name' => 'Wrist Curl', 'muscle_group' => $group, 'is_active' => 1]);
    }

    // ---- what comes with the gym --------------------------------------------------------------------------------

    public function test_the_chart_starts_with_the_ten_built_in_groups_on_five_body_parts(): void
    {
        $this->assertSame(5, BodyPart::count());
        $this->assertSame(array_keys(Exercise::MUSCLE_GROUPS), MuscleGroup::orderBy('id')->pluck('key')->all());
        $this->assertTrue(MuscleGroup::where('is_system', false)->doesntExist());
        $this->assertSame('Upper body', MuscleGroup::where('key', 'chest')->first()->bodyPart->name);
        $this->assertSame('Lower body', MuscleGroup::where('key', 'glutes')->first()->bodyPart->name);

        $this->actingAs($this->admin())->get(route('admin.body-chart.index'))->assertOk()
            ->assertSee('Upper body')->assertSee('Mobility &amp; stretching', false)->assertSee('0 exercises, 0 videos');
    }

    public function test_the_default_permissions(): void
    {
        foreach (['body_chart.view', 'body_chart.create', 'body_chart.edit', 'body_chart.delete'] as $permission) {
            $this->assertTrue($this->admin()->can($permission), $permission);
            $this->assertFalse($this->userWithRole(RoleName::Trainer)->can($permission), $permission);
            $this->assertFalse($this->customer()->can($permission), $permission);
        }
    }

    // ---- body parts ------------------------------------------------------------------------------------------------

    public function test_an_admin_adds_edits_and_deletes_a_body_part(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.body-chart.parts.store'), ['name' => 'Hands and wrists', 'sort_order' => 60])->assertSessionHasNoErrors();
        $part = BodyPart::where('name', 'Hands and wrists')->firstOrFail();
        $this->assertSame(60, $part->sort_order);
        $this->assertTrue($part->is_active);

        $this->actingAs($admin)->put(route('admin.body-chart.parts.update', $part), ['name' => 'Hands', 'sort_order' => 5, 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('Hands', $part->fresh()->name);

        $this->actingAs($admin)->delete(route('admin.body-chart.parts.destroy', $part))->assertSessionHasNoErrors();
        $this->assertNull(BodyPart::find($part->id));
        $this->assertNotNull(AuditLog::where('action', 'bodypart.created')->first());
    }

    public function test_a_body_part_name_must_be_unique_and_present(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.body-chart.parts.store'), ['name' => 'Upper body'])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('admin.body-chart.parts.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('admin.body-chart.parts.store'), ['name' => 'Neck', 'sort_order' => 'abc'])->assertSessionHasErrors('sort_order');

        $this->assertSame(5, BodyPart::count());
    }

    public function test_a_body_part_with_muscle_groups_cannot_be_deleted(): void
    {
        $part = BodyPart::where('name', 'Core')->firstOrFail();

        $this->actingAs($this->admin())->delete(route('admin.body-chart.parts.destroy', $part))->assertSessionHasErrors('body_part');

        $this->assertNotNull($part->fresh());
    }

    public function test_hiding_a_body_part_hides_its_groups_from_new_exercises(): void
    {
        $this->actingAs($this->admin())->put(route('admin.body-chart.parts.update', BodyPart::where('name', 'Core')->first()), ['name' => 'Core', 'sort_order' => 30])->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('core', MuscleGroup::options());
        $this->assertArrayHasKey('core', MuscleGroup::labels());
        $this->createExercise('core')->assertSessionHasErrors('muscle_group');
    }

    // ---- muscle groups ---------------------------------------------------------------------------------------------

    public function test_a_new_muscle_group_is_offered_for_exercises(): void
    {
        $admin = $this->admin();
        $part = BodyPart::where('name', 'Upper body')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => 'Forearms', 'body_part_id' => $part->id, 'sort_order' => 50])->assertSessionHasNoErrors();

        $group = MuscleGroup::where('key', 'forearms')->firstOrFail();
        $this->assertSame($part->id, $group->body_part_id);
        $this->assertFalse($group->is_system);

        $this->actingAs($admin)->get(route('admin.exercises.create'))->assertOk()->assertSee('Forearms');
        $this->createExercise('forearms')->assertSessionHasNoErrors();
        $this->assertSame('Forearms', Exercise::firstOrFail()->muscle_group_label);
    }

    public function test_the_key_is_made_from_the_label_and_is_always_unique(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => 'Chest']);
        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => 'Chest']);
        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => 'Neck & traps / upper']);
        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => 'पीठ']);

        $keys = MuscleGroup::where('is_system', false)->pluck('key')->all();

        $this->assertCount(4, $keys);
        $this->assertCount(4, array_unique($keys));
        $this->assertContains('chest_2', $keys);
        $this->assertContains('chest_3', $keys);
        $this->assertContains('neck_traps_upper', $keys);

        foreach ($keys as $key) {
            $this->assertLessThanOrEqual(20, strlen($key));
            $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $key);
        }
    }

    public function test_the_label_is_validated(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => ''])->assertSessionHasErrors('label');
        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => str_repeat('x', 61)])->assertSessionHasErrors('label');
        $this->actingAs($admin)->post(route('admin.body-chart.muscles.store'), ['label' => 'Calves', 'body_part_id' => 9999])->assertSessionHasErrors('body_part_id');

        $this->assertSame(10, MuscleGroup::count());
    }

    public function test_renaming_and_moving_a_group_shows_everywhere_but_keeps_its_key(): void
    {
        $admin = $this->admin();
        $exercise = Exercise::factory()->create(['muscle_group' => 'chest']);
        $video = $this->video('chest');
        $lower = BodyPart::where('name', 'Lower body')->firstOrFail();
        $chest = MuscleGroup::where('key', 'chest')->firstOrFail();

        $this->actingAs($admin)->put(route('admin.body-chart.muscles.update', $chest), ['label' => 'Pecs', 'body_part_id' => $lower->id, 'sort_order' => 1, 'is_active' => '1'])->assertSessionHasNoErrors();

        $chest->refresh();
        $this->assertSame('chest', $chest->key);
        $this->assertSame('Pecs', $chest->label);
        $this->assertSame($lower->id, $chest->body_part_id);
        $this->assertSame('Pecs', $exercise->fresh()->muscle_group_label);
        $this->assertSame('Pecs', $video->fresh()->category_label);
        $this->assertSame('chest', $exercise->fresh()->muscle_group);

        $this->actingAs($admin)->get(route('admin.exercises.index'))->assertSee('Pecs');
        $this->actingAs($admin)->get(route('admin.body-chart.index'))->assertSee('1 exercises, 1 videos');
    }

    public function test_a_hidden_group_is_not_offered_but_old_records_keep_it(): void
    {
        $admin = $this->admin();
        $this->muscle();
        $exercise = Exercise::factory()->create(['muscle_group' => 'forearms', 'name' => 'Old Curl']);

        $this->actingAs($admin)->put(route('admin.body-chart.muscles.update', MuscleGroup::where('key', 'forearms')->first()), ['label' => 'Forearms', 'sort_order' => 5])->assertSessionHasNoErrors();

        $this->assertFalse(MuscleGroup::where('key', 'forearms')->first()->is_active);
        $this->assertArrayNotHasKey('forearms', MuscleGroup::options());
        $this->assertArrayHasKey('forearms', MuscleGroup::options(['forearms']));
        $this->assertSame('Forearms', $exercise->fresh()->muscle_group_label);

        // not for a new exercise ...
        $this->createExercise('forearms', ['name' => 'New Curl'])->assertSessionHasErrors('muscle_group');
        // ... but the old one can still be saved with it
        $this->actingAs($admin)->put(route('admin.exercises.update', $exercise), ['name' => 'Old Curl 2', 'muscle_group' => 'forearms', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Old Curl 2', $exercise->fresh()->name);
        // the edit form still lists it for that exercise
        $this->actingAs($admin)->get(route('admin.exercises.edit', $exercise))->assertSee('Forearms');
    }

    public function test_an_unused_custom_group_can_be_deleted(): void
    {
        $group = $this->muscle();

        $this->actingAs($this->admin())->delete(route('admin.body-chart.muscles.destroy', $group))->assertSessionHasNoErrors();

        $this->assertNull(MuscleGroup::find($group->id));
        $this->assertArrayNotHasKey('forearms', MuscleGroup::labels());
    }

    public function test_a_group_that_is_in_use_or_built_in_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $used = $this->muscle();
        Exercise::factory()->create(['muscle_group' => 'forearms']);
        $byVideo = $this->muscle(['key' => 'neck', 'label' => 'Neck']);
        $this->video('neck');

        $this->actingAs($admin)->delete(route('admin.body-chart.muscles.destroy', $used))->assertSessionHasErrors('muscle');
        $this->actingAs($admin)->delete(route('admin.body-chart.muscles.destroy', $byVideo))->assertSessionHasErrors('muscle');
        $this->actingAs($admin)->delete(route('admin.body-chart.muscles.destroy', MuscleGroup::where('key', 'cardio')->first()))->assertSessionHasErrors('muscle');

        $this->assertSame(12, MuscleGroup::count());
    }

    public function test_a_group_without_a_body_part_still_works_and_is_listed_separately(): void
    {
        $this->muscle(['body_part_id' => null]);

        $this->assertArrayHasKey('Other', MuscleGroup::grouped());
        $this->actingAs($this->admin())->get(route('admin.body-chart.index'))->assertSee('Not on a body part')->assertSee('Forearms');
        $this->createExercise('forearms')->assertSessionHasNoErrors();
    }

    public function test_deleting_a_body_part_that_is_empty_leaves_other_groups_alone(): void
    {
        $part = BodyPart::create(['name' => 'Temp', 'sort_order' => 1]);
        $group = $this->muscle(['body_part_id' => $part->id]);
        $group->update(['body_part_id' => null]);

        $this->actingAs($this->admin())->delete(route('admin.body-chart.parts.destroy', $part))->assertSessionHasNoErrors();

        $this->assertNotNull($group->fresh());
    }

    public function test_the_chart_order_follows_body_part_then_position(): void
    {
        $upper = BodyPart::where('name', 'Upper body')->firstOrFail();
        $this->muscle(['body_part_id' => $upper->id, 'sort_order' => 1, 'key' => 'traps', 'label' => 'Traps']);

        $keys = array_keys(MuscleGroup::options());

        $this->assertSame('traps', $keys[0]);
        $this->assertSame(['Upper body', 'Lower body', 'Core', 'Whole body', 'Flexibility'], array_keys(MuscleGroup::grouped()));
    }

    // ---- who may do what ---------------------------------------------------------------------------------------------

    public function test_only_staff_with_the_permission_can_use_the_chart(): void
    {
        $part = BodyPart::first();
        $group = MuscleGroup::first();

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user)->get(route('admin.body-chart.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.body-chart.parts.store'), ['name' => 'Hack'])->assertForbidden();
            $this->actingAs($user)->put(route('admin.body-chart.muscles.update', $group), ['label' => 'Hack'])->assertForbidden();
            $this->actingAs($user)->delete(route('admin.body-chart.parts.destroy', $part))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('admin.body-chart.index'))->assertRedirect(route('login'));
        $this->assertSame(5, BodyPart::count());
    }

    public function test_each_permission_is_enforced_separately(): void
    {
        $viewer = $this->userWithRole(RoleName::Trainer);
        $viewer->givePermissionTo('body_chart.view');
        $group = MuscleGroup::where('key', 'legs')->firstOrFail();

        $this->actingAs($viewer)->get(route('admin.body-chart.index'))->assertOk()->assertDontSee('Add a body part')->assertDontSee('>Edit<', false);
        $this->actingAs($viewer)->post(route('admin.body-chart.muscles.store'), ['label' => 'Calves'])->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.body-chart.muscles.update', $group), ['label' => 'Legs 2'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('admin.body-chart.parts.destroy', BodyPart::first()))->assertForbidden();

        $this->assertSame('Legs', $group->fresh()->label);
    }

    public function test_the_menu_shows_the_link_only_to_those_who_may_open_it(): void
    {
        $this->actingAs($this->admin())->get(route('admin.exercises.index'))->assertSee(route('admin.body-chart.index'), false);
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('admin.exercises.index'))->assertDontSee(route('admin.body-chart.index'), false);
    }

    public function test_labels_fall_back_for_unknown_keys(): void
    {
        $this->assertSame('Full body', MuscleGroup::label('full_body'));
        $this->assertSame('Old group', MuscleGroup::label('old_group'));
        $this->assertSame('', MuscleGroup::label(null));
    }
}
