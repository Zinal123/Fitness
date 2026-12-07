<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MuscleGroup;
use App\Models\Video;
use App\Models\VideoWatch;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Customer portal: the body chart, tap a muscle to see its exercises and videos (C8). */
class MyBodyChartTest extends RbacTestCase
{
    private function exercise(string $name, string $group = 'chest', array $overrides = []): Exercise
    {
        return Exercise::factory()->create($overrides + [
            'name' => $name, 'muscle_group' => $group, 'difficulty' => 'beginner', 'intensity' => 'moderate',
            'equipment' => null, 'description' => null, 'avoid_for' => [],
        ]);
    }

    private function video(string $title, string $category = 'chest', array $overrides = []): Video
    {
        return Video::create($overrides + [
            'title' => $title, 'category' => $category, 'difficulty' => 'beginner', 'duration_seconds' => 90,
            'video_path' => 'videos/seed.mp4', 'video_mime' => 'video/mp4', 'video_size' => 18,
            'is_published' => true, 'published_at' => now(),
        ]);
    }

    private function revokeFromCustomers(string $permission): void
    {
        Role::findByName(RoleName::Customer->value)->revokePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function page(?string $muscle = null): string
    {
        return route('my-body-chart', $muscle === null ? [] : ['muscle' => $muscle]);
    }

    public function test_the_chart_lists_the_body_parts_and_muscles_and_links_the_drawing(): void
    {
        $this->exercise('Push-ups');

        $this->actingAs($this->customer())->get($this->page())
            ->assertOk()
            ->assertSeeInOrder(['Upper body', 'Chest', 'Lower body', 'Legs'])
            ->assertSee('Mobility &amp; stretching', false)
            // A tappable area on the drawing.
            ->assertSee('aria-label="Chest, front"', false)
            ->assertSee('aria-label="Glutes, back"', false)
            ->assertSee($this->page('chest').'#muscle', false)
            // Nothing is picked yet, so no exercise is shown.
            ->assertDontSee('Push-ups');
    }

    public function test_picking_a_muscle_shows_only_its_active_exercises(): void
    {
        $this->exercise('Push-ups', 'chest', ['equipment' => 'Bodyweight', 'description' => 'Keep your back straight.', 'video_url' => 'https://example.com/push']);
        $this->exercise('Retired press', 'chest', ['is_active' => false]);
        $this->exercise('Back squat', 'legs');

        $this->actingAs($this->customer())->get($this->page('chest'))
            ->assertOk()
            ->assertSee('Push-ups')->assertSee('Bodyweight')->assertSee('Keep your back straight.')
            ->assertSee('https://example.com/push', false)->assertSee('rel="noopener noreferrer"', false)
            ->assertDontSee('Retired press')->assertDontSee('Back squat')
            ->assertSee('aria-current="page"', false);
    }

    public function test_easier_exercises_come_first(): void
    {
        $this->exercise('Alpha advanced', 'chest', ['difficulty' => 'advanced']);
        $this->exercise('Zulu beginner', 'chest', ['difficulty' => 'beginner']);
        $this->exercise('Mike intermediate', 'chest', ['difficulty' => 'intermediate']);

        $this->actingAs($this->customer())->get($this->page('chest'))
            ->assertSeeInOrder(['Zulu beginner', 'Mike intermediate', 'Alpha advanced']);
    }

    public function test_an_exercise_that_clashes_with_my_injury_is_marked_and_listed_last(): void
    {
        $this->exercise('Aaa risky press', 'chest', ['avoid_for' => ['shoulder', 'knee']]);
        $this->exercise('Zzz safe press');
        $me = $this->customer();
        $me->fitnessProfile()->create(['limitations' => ['shoulder']]);

        $this->actingAs($me)->get($this->page('chest'))
            ->assertSeeInOrder(['Zzz safe press', 'Aaa risky press', 'Not advised with: Shoulder problem.'])
            // Only my own limitation is named, not everything the exercise is tagged with.
            ->assertDontSee('Knee problem')
            ->assertDontSee('Add it to your fitness profile');
    }

    public function test_hard_exercises_are_marked_for_a_heart_condition_or_pregnancy(): void
    {
        $this->exercise('Heavy bench', 'chest', ['intensity' => 'high']);
        $this->exercise('Wall push', 'chest', ['intensity' => 'low']);
        $me = $this->customer();
        $me->fitnessProfile()->create(['limitations' => ['heart_bp']]);

        $response = $this->actingAs($me)->get($this->page('chest'))
            ->assertSeeInOrder(['Wall push', 'Heavy bench', 'Not advised with: Heart or blood-pressure condition.']);

        $this->assertSame(1, substr_count($response->getContent(), 'Take care.</strong>'));
    }

    public function test_without_limitations_nothing_is_marked_and_the_profile_is_suggested(): void
    {
        $this->exercise('Heavy bench', 'chest', ['intensity' => 'high', 'avoid_for' => ['shoulder']]);

        $this->actingAs($this->customer())->get($this->page('chest'))
            ->assertDontSee('Take care.')->assertSee('Add it to your fitness profile')->assertSee('not a plan or medical advice');
    }

    public function test_one_members_injuries_do_not_mark_anothers_page(): void
    {
        $this->exercise('Risky press', 'chest', ['avoid_for' => ['shoulder']]);
        $injured = $this->customer();
        $injured->fitnessProfile()->create(['limitations' => ['shoulder']]);

        $this->actingAs($this->customer())->get($this->page('chest'))->assertDontSee('Take care.');
    }

    public function test_published_videos_of_the_muscle_are_listed_with_my_watched_mark(): void
    {
        $watched = $this->video('Chest basics');
        $this->video('Hidden chest draft', 'chest', ['is_published' => false, 'published_at' => null]);
        $this->video('Leg basics', 'legs');
        $me = $this->customer();
        VideoWatch::create(['video_id' => $watched->id, 'customer_id' => $me->id, 'watched_at' => now()]);

        $this->actingAs($me)->get($this->page('chest'))
            ->assertSee('Chest basics')->assertSee(route('my-videos.show', $watched), false)->assertSee('1:30')->assertSee('Watched')
            ->assertDontSee('Hidden chest draft')->assertDontSee('Leg basics')
            ->assertDontSee('See all');

        $this->actingAs($this->customer())->get($this->page('chest'))->assertSee('Chest basics')->assertDontSee('Watched');
    }

    public function test_many_videos_point_to_the_video_library(): void
    {
        foreach (range(1, 8) as $i) {
            $this->video("Chest clip {$i}");
        }

        $this->actingAs($this->customer())->get($this->page('chest'))
            ->assertSee('See all 8 videos')->assertSee(route('my-videos', ['category' => 'chest']), false);
    }

    public function test_videos_are_left_out_for_someone_who_may_not_watch_them(): void
    {
        $this->video('Chest basics');
        $this->exercise('Push-ups');
        $this->revokeFromCustomers('my_videos.view');

        $this->actingAs($this->customer())->get($this->page('chest'))->assertOk()->assertSee('Push-ups')->assertDontSee('Chest basics');
    }

    public function test_a_hidden_group_is_not_on_the_members_chart(): void
    {
        $this->exercise('Push-ups');
        MuscleGroup::where('key', 'chest')->firstOrFail()->update(['is_active' => false]);

        $this->actingAs($this->customer())->get($this->page('chest'))
            ->assertOk()
            ->assertDontSee('Push-ups')
            ->assertDontSee('aria-label="Chest, front"', false)
            ->assertDontSee($this->page('chest').'#muscle', false);
    }

    public function test_a_group_the_gym_added_is_in_the_list_and_opens(): void
    {
        $part = MuscleGroup::where('key', 'legs')->firstOrFail()->body_part_id;
        MuscleGroup::create(['key' => 'calves', 'label' => 'Calves', 'body_part_id' => $part, 'sort_order' => 5, 'is_active' => true]);
        $this->exercise('Calf raise', 'calves');

        $this->actingAs($this->customer())->get($this->page('calves'))->assertSee('Calves')->assertSee('Calf raise');
    }

    public function test_a_renamed_group_shows_its_new_name_on_the_drawing(): void
    {
        MuscleGroup::where('key', 'core')->firstOrFail()->update(['label' => 'Abs and trunk']);

        $this->actingAs($this->customer())->get($this->page())->assertSee('aria-label="Abs and trunk, front"', false);
    }

    public function test_nonsense_in_the_address_is_ignored(): void
    {
        $me = $this->customer();

        $this->actingAs($me)->get($this->page('<script>alert(1)</script>'))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
        $this->actingAs($me)->get($this->page().'?muscle[]=chest')->assertOk()->assertDontSee('id="muscle"', false);
    }

    public function test_a_muscle_with_nothing_says_so(): void
    {
        $this->actingAs($this->customer())->get($this->page('glutes'))->assertOk()->assertSee('No exercises for this muscle yet.')->assertDontSee('Videos</h3>', false);
    }

    public function test_the_permission_controls_the_page_and_the_menu(): void
    {
        $me = $this->customer();
        $this->actingAs($me)->get(route('dashboard'))->assertSee('Exercises by muscle');

        $this->revokeFromCustomers('my_body_chart.view');

        $this->actingAs($me->fresh())->get($this->page())->assertForbidden();
        $this->actingAs($me->fresh())->get(route('dashboard'))->assertDontSee('Exercises by muscle');
    }

    public function test_trainers_have_no_member_body_chart(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get($this->page())->assertForbidden();
    }

    public function test_a_member_whose_membership_ended_is_sent_to_renew(): void
    {
        $me = $this->customer();
        Membership::create([
            'customer_id' => $me->id, 'plan_id' => MembershipPlan::factory()->create(['grace_days' => 0])->id,
            'starts_on' => now()->subDays(60)->toDateString(), 'ends_on' => now()->subDays(30)->toDateString(),
            'amount_paid' => 1000, 'payment_method' => 'cash',
        ]);

        $this->actingAs($me)->get($this->page())->assertRedirect(route('my-membership'));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get($this->page('chest'))->assertRedirect(route('login'));
    }
}
