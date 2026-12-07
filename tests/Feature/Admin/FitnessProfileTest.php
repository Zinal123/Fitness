<?php

namespace Tests\Feature\Admin;

use App\Enums\CyclePhase;
use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\FitnessProfile;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Services\ExerciseSuggester;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

class FitnessProfileTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->giveCustomersTheSchedule();

        // Wednesday 7 Oct 2026, 10:00 in the app timezone.
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private ?User $theTrainer = null;

    /** One trainer per test; every customer made with customer() is assigned to them (trainers only reach their own clients). */
    private function trainer(): User
    {
        return $this->theTrainer ??= $this->userWithRole(RoleName::Trainer);
    }

    protected function customer(array $attributes = []): User
    {
        return parent::customer($attributes + ['trainer_id' => $this->trainer()->id]);
    }

    /** A customer with a profile; $cycleDay (if given) is today's day of the cycle. */
    private function customerWithProfile(array $profile = [], ?int $cycleDay = null, array $user = []): User
    {
        $customer = $this->customer($user);

        $defaults = ['goal' => 'muscle_gain', 'experience' => 'beginner', 'limitations' => []];

        if ($cycleDay !== null) {
            $defaults += [
                'tracks_cycle' => true,
                'cycle_length_days' => 28,
                'period_length_days' => 5,
                'last_period_start' => now()->subDays($cycleDay - 1)->toDateString(),
            ];
        }

        $customer->fitnessProfile()->create($profile + $defaults);

        return $customer->refresh();
    }

    private function exercise(string $name, string $intensity = 'moderate', string $difficulty = 'beginner', array $goals = [], array $avoid = [], string $group = 'chest'): Exercise
    {
        return Exercise::factory()->create([
            'name' => $name, 'muscle_group' => $group, 'intensity' => $intensity,
            'difficulty' => $difficulty, 'goals' => $goals, 'avoid_for' => $avoid,
        ]);
    }

    private function names($suggestions): array
    {
        return $suggestions->pluck('exercise.name')->all();
    }

    // ---- cycle maths ------------------------------------------------------

    public function test_phases_for_a_28_day_cycle(): void
    {
        $profile = new FitnessProfile(['cycle_length_days' => 28, 'period_length_days' => 5]);

        $expected = [
            1 => CyclePhase::Menstrual, 5 => CyclePhase::Menstrual,
            6 => CyclePhase::Follicular, 12 => CyclePhase::Follicular,
            13 => CyclePhase::Ovulatory, 15 => CyclePhase::Ovulatory,
            16 => CyclePhase::Luteal, 28 => CyclePhase::Luteal,
        ];

        foreach ($expected as $day => $phase) {
            $this->assertSame($phase, $profile->phaseForDay($day), "day {$day}");
        }
    }

    public function test_short_cycles_and_long_periods_never_overlap_phases(): void
    {
        // 21-day cycle, 5-day period: no follicular gap, ovulation starts right after the period.
        $short = new FitnessProfile(['cycle_length_days' => 21, 'period_length_days' => 5]);
        $this->assertSame(CyclePhase::Menstrual, $short->phaseForDay(5));
        $this->assertSame(CyclePhase::Ovulatory, $short->phaseForDay(6));
        $this->assertSame(CyclePhase::Luteal, $short->phaseForDay(9));

        // A 10-day period just shortens the follicular phase; ovulation still starts at day 13.
        $long = new FitnessProfile(['cycle_length_days' => 28, 'period_length_days' => 10]);
        $this->assertSame(CyclePhase::Menstrual, $long->phaseForDay(10));
        $this->assertSame(CyclePhase::Follicular, $long->phaseForDay(11));
        $this->assertSame(CyclePhase::Ovulatory, $long->phaseForDay(13));

        // A period longer than the usual ovulation day pushes ovulation to right after it.
        $veryLong = new FitnessProfile(['cycle_length_days' => 21, 'period_length_days' => 10]);
        $this->assertSame(CyclePhase::Menstrual, $veryLong->phaseForDay(10));
        $this->assertSame(CyclePhase::Ovulatory, $veryLong->phaseForDay(11));
    }

    public function test_day_of_cycle_repeats_every_cycle(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 1); // period started today

        $profile = $customer->fitnessProfile;

        $this->assertSame(1, $profile->cycleDayOn(now()));
        $this->assertSame(28, $profile->cycleDayOn(now()->addDays(27)));
        $this->assertSame(1, $profile->cycleDayOn(now()->addDays(28))); // next cycle
        $this->assertNull($profile->cycleDayOn(now()->subDay()));        // before the first recorded period
    }

    public function test_cycle_status_explains_why_there_is_no_phase(): void
    {
        $this->assertSame('off', (new FitnessProfile(['tracks_cycle' => false]))->cycleStatus());
        $this->assertSame('incomplete', (new FitnessProfile(['tracks_cycle' => true]))->cycleStatus());

        $irregular = new FitnessProfile(['tracks_cycle' => true, 'cycle_irregular' => true, 'last_period_start' => now()->subDays(3)->toDateString()]);
        $this->assertSame('irregular', $irregular->cycleStatus());
        $this->assertNull($irregular->phaseOn(now()));

        $stale = new FitnessProfile(['tracks_cycle' => true, 'cycle_length_days' => 28, 'last_period_start' => now()->subDays(120)->toDateString()]);
        $this->assertSame('stale', $stale->cycleStatus());
        $this->assertNull($stale->phaseOn(now()));

        $ok = new FitnessProfile(['tracks_cycle' => true, 'cycle_length_days' => 28, 'last_period_start' => now()->subDays(10)->toDateString()]);
        $this->assertSame('ok', $ok->cycleStatus());
        $this->assertNotNull($ok->phaseOn(now()));
    }

    public function test_outlook_covers_28_days_from_today_only_when_usable(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 10);
        $outlook = $customer->fitnessProfile->outlook(28);

        $this->assertCount(28, $outlook);
        $this->assertSame('2026-10-07', $outlook[0]['date']->toDateString());
        $this->assertSame(10, $outlook[0]['day']);

        $this->assertSame([], $this->customerWithProfile()->fitnessProfile->outlook(28));
    }

    public function test_cycle_details_are_encrypted_in_the_database(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 4, profile: ['cycle_length_days' => 31, 'period_length_days' => 6, 'cycle_irregular' => false]);

        $raw = \DB::table('fitness_profiles')->where('user_id', $customer->id)->first();

        // Plain columns no longer exist...
        foreach (['last_period_start', 'cycle_length_days', 'period_length_days', 'cycle_irregular'] as $column) {
            $this->assertFalse(\Schema::hasColumn('fitness_profiles', $column), "{$column} should not be a plain column any more");
        }

        // ...and the stored block reveals nothing without the app key.
        $this->assertNotEmpty($raw->cycle_data);
        $this->assertStringNotContainsString('2026-10-04', $raw->cycle_data);
        $this->assertStringNotContainsString('last_period_start', $raw->cycle_data);
        $this->assertStringNotContainsString('31', $raw->cycle_data);

        // With the key it decrypts to exactly what we stored.
        $this->assertEquals(
            ['last_period_start' => '2026-10-04', 'cycle_length_days' => 31, 'period_length_days' => 6],
            json_decode(\Crypt::decryptString($raw->cycle_data), true),
        );

        // And the model still reads them as ordinary attributes.
        $profile = $customer->fresh()->fitnessProfile;
        $this->assertSame('2026-10-04', $profile->last_period_start->toDateString());
        $this->assertSame(31, $profile->cycle_length_days);
        $this->assertSame(6, $profile->period_length_days);
        $this->assertFalse($profile->cycle_irregular);
    }

    public function test_default_cycle_values_are_not_stored_and_switching_off_leaves_nothing(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 4); // 28-day cycle, 5-day period: the defaults

        $stored = json_decode(\Crypt::decryptString(\DB::table('fitness_profiles')->where('user_id', $customer->id)->value('cycle_data')), true);
        $this->assertSame(['last_period_start' => '2026-10-04'], $stored);

        $customer->fitnessProfile->update(['tracks_cycle' => false, 'last_period_start' => null]);

        $this->assertNull(\DB::table('fitness_profiles')->where('user_id', $customer->id)->value('cycle_data'), 'no encrypted block left behind');
    }

    public function test_the_encrypted_block_is_never_serialised(): void
    {
        $profile = $this->customerWithProfile(cycleDay: 4)->fitnessProfile;

        $this->assertArrayNotHasKey('cycle_data', $profile->toArray());
        $this->assertStringNotContainsString('cycle_data', $profile->toJson());
    }

    public function test_the_migration_converts_existing_plain_cycle_data_without_losing_it(): void
    {
        $migration = require database_path('migrations/2026_10_11_100100_encrypt_cycle_data_on_fitness_profiles.php');
        $customer = $this->customer();

        // Go back to the old plain-column layout and insert a row the way the old app stored it.
        $migration->down();
        \DB::table('fitness_profiles')->insert([
            'user_id' => $customer->id, 'goal' => 'strength', 'tracks_cycle' => true,
            'cycle_length_days' => 33, 'period_length_days' => 4, 'last_period_start' => '2026-09-20', 'cycle_irregular' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $migration->up();

        $profile = $customer->fresh()->fitnessProfile;

        $this->assertSame('2026-09-20', $profile->last_period_start->toDateString());
        $this->assertSame(33, $profile->cycle_length_days);
        $this->assertSame(4, $profile->period_length_days);
        $this->assertTrue($profile->tracks_cycle);
        $this->assertSame('strength', $profile->goal, 'other fields are untouched');
        $this->assertStringNotContainsString('2026-09-20', \DB::table('fitness_profiles')->value('cycle_data'));
    }

    public function test_bmi_is_a_plain_number(): void
    {
        $profile = new FitnessProfile(['height_cm' => 170, 'weight_kg' => 72.3]);
        $this->assertSame(25.0, $profile->bmi);
        $this->assertNull((new FitnessProfile(['height_cm' => 170]))->bmi);
    }

    // ---- suggestions ------------------------------------------------------

    public function test_limitations_remove_unsuitable_exercises(): void
    {
        $this->exercise('Squat', avoid: ['knee']);
        $this->exercise('Row', avoid: ['lower_back']);
        $this->exercise('Bridge');

        $customer = $this->customerWithProfile(['limitations' => ['knee']]);

        $names = $this->names(app(ExerciseSuggester::class)->suggest($customer));

        $this->assertNotContains('Squat', $names);
        $this->assertContains('Row', $names);
        $this->assertContains('Bridge', $names);
    }

    public function test_experience_level_limits_difficulty(): void
    {
        $this->exercise('Easy', difficulty: 'beginner');
        $this->exercise('Medium', difficulty: 'intermediate');
        $this->exercise('Hard', difficulty: 'advanced');

        $suggest = fn (string $level) => $this->names(app(ExerciseSuggester::class)->suggest($this->customerWithProfile(['experience' => $level])));

        $this->assertEqualsCanonicalizing(['Easy'], $suggest('beginner'));
        $this->assertEqualsCanonicalizing(['Easy', 'Medium'], $suggest('intermediate'));
        $this->assertEqualsCanonicalizing(['Easy', 'Medium', 'Hard'], $suggest('advanced'));
    }

    public function test_no_profile_means_safe_beginner_defaults(): void
    {
        $this->exercise('Easy');
        $this->exercise('Hard', difficulty: 'advanced');

        $names = $this->names(app(ExerciseSuggester::class)->suggest($this->customer()));

        $this->assertSame(['Easy'], $names);
    }

    public function test_goal_matches_rank_first(): void
    {
        $this->exercise('Aardvark Stretch', goals: ['flexibility']);
        $this->exercise('Zebra Press', goals: ['muscle_gain']);

        $customer = $this->customerWithProfile(['goal' => 'muscle_gain']);
        $suggestions = app(ExerciseSuggester::class)->suggest($customer);

        // Alphabetically Aardvark is first, but the goal match wins.
        $this->assertSame(['Zebra Press', 'Aardvark Stretch'], $this->names($suggestions));
        $this->assertStringContainsString('muscle', $suggestions->first()['reasons'][0]);
    }

    public function test_cycle_phase_changes_what_is_recommended_first(): void
    {
        $this->exercise('Gentle Walk', intensity: 'low', group: 'cardio');
        $this->exercise('Hard Sprint', intensity: 'high', group: 'legs');

        $customer = $this->customerWithProfile();
        $suggester = app(ExerciseSuggester::class);

        $this->assertSame(['Gentle Walk', 'Hard Sprint'], $this->names($suggester->suggest($customer, CyclePhase::Menstrual)));
        $this->assertSame(['Hard Sprint', 'Gentle Walk'], $this->names($suggester->suggest($customer, CyclePhase::Ovulatory)));
    }

    public function test_hard_exercises_are_hidden_for_pregnancy_and_heart_conditions(): void
    {
        $this->exercise('Walk', intensity: 'low');
        $this->exercise('Sprint', intensity: 'high');

        foreach (['pregnancy', 'heart_bp'] as $condition) {
            $names = $this->names(app(ExerciseSuggester::class)->suggest($this->customerWithProfile(['limitations' => [$condition]])));

            $this->assertSame(['Walk'], $names, $condition);
        }
    }

    public function test_assigned_and_inactive_exercises_are_not_suggested(): void
    {
        $assigned = $this->exercise('Assigned');
        $this->exercise('Fresh');
        Exercise::factory()->inactive()->create(['name' => 'Retired']);

        $customer = $this->customerWithProfile();
        ScheduledExercise::create(['customer_id' => $customer->id, 'exercise_id' => $assigned->id, 'day_of_week' => 1, 'sets' => 3, 'reps' => 10]);

        $this->assertSame(['Fresh'], $this->names(app(ExerciseSuggester::class)->suggest($customer)));
    }

    public function test_suggestions_are_capped_per_muscle_group(): void
    {
        foreach (range(1, 8) as $i) {
            $this->exercise("Chest {$i}", group: 'chest');
        }
        $this->exercise('Back 1', group: 'back');

        $names = $this->names(app(ExerciseSuggester::class)->suggest($this->customerWithProfile(), perGroup: 3));

        $this->assertCount(4, $names); // 3 chest + 1 back
        $this->assertContains('Back 1', $names);
    }

    // ---- customer: my fitness profile ------------------------------------

    public function test_customer_can_save_their_profile(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)
            ->put(route('my-fitness.update'), [
                'goal' => 'fat_loss', 'experience' => 'beginner', 'height_cm' => 165, 'weight_kg' => 68.5,
                'target_weight_kg' => 62, 'days_per_week' => 4, 'limitations' => ['knee', 'wrist'], 'notes' => 'Desk job',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('my-fitness'));

        $profile = $customer->fresh()->fitnessProfile;
        $this->assertSame('fat_loss', $profile->goal);
        $this->assertSame(['knee', 'wrist'], $profile->limitations);
        $this->assertSame(165, $profile->height_cm);
        $this->assertFalse($profile->tracks_cycle);

        // The page renders with the saved values.
        $this->get(route('my-fitness'))->assertOk()->assertSee('Desk job');
    }

    public function test_profile_validation(): void
    {
        $this->actingAs($this->customer())
            ->put(route('my-fitness.update'), [
                'goal' => 'world_domination', 'height_cm' => 50, 'weight_kg' => 5, 'days_per_week' => 9, 'limitations' => ['alien'],
            ])
            ->assertSessionHasErrors(['goal', 'height_cm', 'weight_kg', 'days_per_week', 'limitations.0']);
    }

    public function test_unticking_all_limitations_clears_them(): void
    {
        $customer = $this->customerWithProfile(['limitations' => ['knee']]);

        $this->actingAs($customer)->put(route('my-fitness.update'), ['goal' => 'strength'])->assertSessionHasNoErrors();

        $this->assertSame([], $customer->fresh()->fitnessProfile->limitations);
    }

    public function test_customer_can_opt_in_to_cycle_tracking(): void
    {
        $customer = $this->customer(['gender' => 'female']);

        $this->actingAs($customer)->put(route('my-fitness.update'), [
            'goal' => 'general', 'tracks_cycle' => 1, 'last_period_start' => '2026-09-27',
            'cycle_length_days' => 30, 'period_length_days' => 4,
        ])->assertSessionHasNoErrors();

        $profile = $customer->fresh()->fitnessProfile;
        $this->assertTrue($profile->tracks_cycle);
        $this->assertSame(30, $profile->cycle_length_days);
        $this->assertSame(11, $profile->cycleDayOn(now())); // 27 Sep -> 7 Oct = day 11

        $this->get(route('my-fitness'))->assertOk()->assertSee('Follicular phase')->assertSee('day 11');
    }

    public function test_cycle_validation(): void
    {
        $this->actingAs($this->customer(['gender' => 'female']));
        $url = route('my-fitness.update');

        // Needs a date unless irregular.
        $this->put($url, ['tracks_cycle' => 1])->assertSessionHasErrors('last_period_start');
        $this->put($url, ['tracks_cycle' => 1, 'cycle_irregular' => 1])->assertSessionHasNoErrors();

        $this->put($url, ['tracks_cycle' => 1, 'last_period_start' => '2026-10-20'])->assertSessionHasErrors('last_period_start');   // future
        $this->put($url, ['tracks_cycle' => 1, 'last_period_start' => '2024-01-01'])->assertSessionHasErrors('last_period_start');   // > 1 year ago
        $this->put($url, ['tracks_cycle' => 1, 'last_period_start' => '2026-10-01', 'cycle_length_days' => 10])->assertSessionHasErrors('cycle_length_days');
        $this->put($url, ['tracks_cycle' => 1, 'last_period_start' => '2026-10-01', 'period_length_days' => 20])->assertSessionHasErrors('period_length_days');
    }

    public function test_switching_cycle_tracking_off_deletes_the_data(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 8, user: ['gender' => 'female']);
        $customer->fitnessProfile->update(['cycle_irregular' => true, 'cycle_length_days' => 33]);

        $this->actingAs($customer)->put(route('my-fitness.update'), ['goal' => 'strength', 'tracks_cycle' => 0])->assertSessionHasNoErrors();

        $profile = $customer->fresh()->fitnessProfile;
        $this->assertFalse($profile->tracks_cycle);
        $this->assertNull($profile->last_period_start);
        $this->assertFalse($profile->cycle_irregular);
        $this->assertSame(28, $profile->cycle_length_days);
    }

    public function test_cycle_section_is_not_available_to_male_users(): void
    {
        $man = $this->customer(['gender' => 'male']);

        $this->actingAs($man)->get(route('my-fitness'))->assertOk()->assertDontSee('Cycle-aware training');

        // Even a crafted request cannot switch it on.
        $this->put(route('my-fitness.update'), ['tracks_cycle' => 1, 'last_period_start' => '2026-10-01'])->assertSessionHasNoErrors();
        $this->assertFalse($man->fresh()->fitnessProfile->tracks_cycle);

        $woman = $this->customer(['gender' => 'female']);
        $this->actingAs($woman)->get(route('my-fitness'))->assertSee('Cycle-aware training');
    }

    public function test_period_started_today_button(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 20, user: ['gender' => 'female']);

        $this->actingAs($customer)->post(route('my-fitness.period-started'))->assertRedirect(route('my-fitness'));

        $this->assertSame('2026-10-07', $customer->fresh()->fitnessProfile->last_period_start->toDateString());
        $this->assertSame(1, $customer->fresh()->fitnessProfile->cycleDayOn(now()));
    }

    public function test_period_started_requires_tracking_to_be_on(): void
    {
        $customer = $this->customerWithProfile(user: ['gender' => 'female']);

        $this->actingAs($customer)->post(route('my-fitness.period-started'))->assertSessionHas('error');
        $this->assertNull($customer->fresh()->fitnessProfile->last_period_start);
    }

    // ---- trainer: profile and suggestions --------------------------------

    public function test_trainer_can_record_a_customers_requirements_but_not_their_cycle(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 9, user: ['gender' => 'female']);

        $this->actingAs($this->trainer())
            ->put(route('admin.schedules.profile.update', $customer), [
                'goal' => 'strength', 'experience' => 'intermediate', 'limitations' => ['shoulder'],
                // A trainer tries to change cycle data: it must be ignored.
                'tracks_cycle' => 0, 'last_period_start' => '2020-01-01', 'cycle_irregular' => 1,
            ])
            ->assertRedirect(route('admin.schedules.suggestions', $customer));

        $profile = $customer->fresh()->fitnessProfile;
        $this->assertSame('strength', $profile->goal);
        $this->assertSame(['shoulder'], $profile->limitations);
        $this->assertTrue($profile->tracks_cycle);
        $this->assertSame('2026-09-29', $profile->last_period_start->toDateString());
        $this->assertFalse($profile->cycle_irregular);
    }

    public function test_trainer_sees_the_cycle_phase_only_with_permission_and_opt_in(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 20, user: ['gender' => 'female']); // luteal
        $opted_out = $this->customerWithProfile(user: ['gender' => 'female']);

        // Trainer: has cycle.view.
        $this->actingAs($this->trainer());
        $this->get(route('admin.schedules.suggestions', $customer))->assertOk()->assertSee('Luteal phase')->assertSee('day 20');
        $this->get(route('admin.schedules.suggestions', $opted_out))->assertOk()->assertDontSee('Cycle-aware suggestions');

        // Admin: can see the requirements but not the cycle (no cycle.view by default).
        $this->actingAs($this->admin());
        $page = $this->get(route('admin.schedules.suggestions', $customer))->assertOk();
        $page->assertSee('requirements')->assertDontSee('Luteal')->assertDontSee('Cycle-aware suggestions');
        $this->get(route('admin.schedules.profile.edit', $customer))->assertOk()->assertDontSee('shared by the customer');
    }

    public function test_cycle_data_is_not_leaked_in_the_page_source_without_permission(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 20, user: ['gender' => 'female']);
        $customer->fitnessProfile->update(['notes' => 'visible note']);

        $this->actingAs($this->admin());

        foreach ([route('admin.schedules.suggestions', $customer), route('admin.schedules.profile.edit', $customer), route('admin.schedules.show', $customer)] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertStringNotContainsString('2026-09-18', $html, $url); // the period date
            $this->assertStringNotContainsString('last_period_start', $html, $url);
        }
    }

    public function test_suggestions_page_adapts_to_phase_preview(): void
    {
        $this->exercise('Gentle Walk', intensity: 'low', group: 'cardio');
        $this->exercise('Hard Sprint', intensity: 'high', group: 'legs');
        $customer = $this->customerWithProfile(cycleDay: 2, user: ['gender' => 'female']); // menstrual today

        $this->actingAs($this->trainer());

        $today = $this->get(route('admin.schedules.suggestions', $customer))->assertOk();
        $today->assertSee('Gentle Walk')->assertSee('Hard Sprint')->assertSee('suits the menstrual phase');

        $ovulatory = $this->get(route('admin.schedules.suggestions', [$customer, 'phase' => 'ovulatory']))->assertOk();
        $ovulatory->assertSee('suits the ovulation window');

        // A phase parameter does nothing for staff who cannot see cycle data.
        $this->actingAs($this->admin());
        $this->get(route('admin.schedules.suggestions', [$customer, 'phase' => 'ovulatory']))->assertDontSee('suits the');
    }

    public function test_suggestions_respect_limitations_on_the_page(): void
    {
        $this->exercise('Knee Killer Squat', avoid: ['knee']);
        $this->exercise('Friendly Bridge');
        $customer = $this->customerWithProfile(['limitations' => ['knee']]);

        $this->actingAs($this->trainer())
            ->get(route('admin.schedules.suggestions', $customer))
            ->assertOk()
            ->assertSee('Friendly Bridge')
            ->assertDontSee('Knee Killer Squat')
            ->assertSee('Knee problem');
    }

    public function test_quick_add_from_suggestions_assigns_and_returns_to_suggestions(): void
    {
        $exercise = $this->exercise('Goblet Squat');
        $customer = $this->customerWithProfile();

        $this->actingAs($this->trainer())
            ->post(route('admin.schedules.items.store', $customer), [
                'exercise_id' => $exercise->id, 'days' => [3], 'sets' => 3, 'reps' => 10, 'rest_seconds' => 60,
                'return_to' => 'suggestions', 'phase' => 'luteal',
            ])
            ->assertRedirect(route('admin.schedules.suggestions', [$customer, 'phase' => 'luteal']));

        $this->assertSame(1, $customer->scheduledExercises()->where('day_of_week', 3)->count());

        // Now it is in the plan, so it is no longer suggested.
        $this->get(route('admin.schedules.suggestions', $customer))->assertDontSee('Goblet Squat');
    }

    public function test_return_to_cannot_redirect_elsewhere(): void
    {
        $exercise = $this->exercise('Squat');
        $customer = $this->customer();

        $this->actingAs($this->trainer())
            ->post(route('admin.schedules.items.store', $customer), [
                'exercise_id' => $exercise->id, 'days' => [1], 'sets' => 3, 'reps' => 10, 'return_to' => 'https://evil.example',
            ])
            ->assertRedirect(route('admin.schedules.show', $customer));
    }

    public function test_access_rules(): void
    {
        $customer = $this->customerWithProfile();

        // A customer cannot use trainer tools.
        $this->actingAs($customer);
        $this->get(route('admin.schedules.suggestions', $customer))->assertForbidden();
        $this->get(route('admin.schedules.profile.edit', $customer))->assertForbidden();
        $this->put(route('admin.schedules.profile.update', $customer), ['goal' => 'strength'])->assertForbidden();

        // A trainer has no personal fitness profile page.
        $this->actingAs($this->trainer());
        $this->get(route('my-fitness'))->assertForbidden();

        // Profiles exist only for customers.
        $this->get(route('admin.schedules.suggestions', $this->admin()))->assertNotFound();
        $this->get(route('admin.schedules.profile.edit', $this->admin()))->assertNotFound();

        // Guests are sent to log in.
        auth()->logout();
        $this->get(route('my-fitness'))->assertRedirect(route('login'));
    }

    public function test_default_permissions(): void
    {
        $this->assertTrue(Role::findByName('trainer')->hasPermissionTo('cycle.view'));
        $this->assertTrue(Role::findByName('trainer')->hasPermissionTo('fitness_profiles.edit'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('fitness_profiles.edit'));
        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('cycle.view'));
        $this->assertTrue(Role::findByName('customer')->hasPermissionTo('my_fitness.edit'));
        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('cycle.view'));
    }

    // ---- customer schedule page ------------------------------------------

    public function test_schedule_page_shows_the_cycle_phase_and_a_hint_on_hard_exercises(): void
    {
        $customer = $this->customerWithProfile(cycleDay: 2, user: ['gender' => 'female']); // menstrual, today = Wednesday
        $hard = $this->exercise('Heavy Squat', intensity: 'high', group: 'legs');
        $easy = $this->exercise('Gentle Row', intensity: 'low', group: 'back');

        foreach ([$hard, $easy] as $i => $exercise) {
            ScheduledExercise::create(['customer_id' => $customer->id, 'exercise_id' => $exercise->id, 'day_of_week' => 3, 'sort_order' => $i + 1, 'sets' => 3, 'reps' => 8]);
        }

        $page = $this->actingAs($customer)->get(route('my-schedule'))->assertOk();

        $page->assertSee('Cycle: Menstrual phase (day 2)')
            ->assertSee('Light to moderate')
            ->assertSee('lower the weight or do fewer sets');
        $this->assertSame(1, substr_count($page->getContent(), 'lower the weight or do fewer sets')); // hard one only
    }

    public function test_schedule_page_uses_the_phase_of_the_day_being_viewed(): void
    {
        // Today (Wed) is cycle day 2; Saturday is 3 days later = day 5 (still menstrual), Monday of this week was before the period.
        $customer = $this->customerWithProfile(cycleDay: 2, user: ['gender' => 'female']);
        ScheduledExercise::create(['customer_id' => $customer->id, 'exercise_id' => $this->exercise('X')->id, 'day_of_week' => 6, 'sets' => 1, 'reps' => 5]);

        $this->actingAs($customer);

        $this->get(route('my-schedule', ['day' => 6]))->assertSee('(day 5)');
        $this->get(route('my-schedule', ['day' => 7]))->assertSee('Follicular phase (day 6)');
        // Before the first recorded period there is nothing to estimate.
        $this->get(route('my-schedule', ['day' => 1]))->assertDontSee('Cycle:');
    }

    public function test_no_cycle_banner_when_tracking_is_off(): void
    {
        $customer = $this->customerWithProfile(user: ['gender' => 'female']);
        ScheduledExercise::create(['customer_id' => $customer->id, 'exercise_id' => $this->exercise('X', 'high')->id, 'day_of_week' => 3, 'sets' => 1, 'reps' => 5]);

        $this->actingAs($customer)->get(route('my-schedule'))->assertOk()->assertDontSee('Cycle:')->assertDontSee('lower the weight');
    }

    public function test_incomplete_profile_gets_a_nudge(): void
    {
        $this->actingAs($this->customer())->get(route('my-schedule'))->assertSee('Complete my fitness profile');

        $complete = $this->customerWithProfile();
        $this->actingAs($complete)->get(route('my-schedule'))->assertDontSee('Complete my fitness profile');
    }

    // ---- exercise tags ----------------------------------------------------

    public function test_trainer_can_tag_exercises(): void
    {
        $this->actingAs($this->trainer());

        $this->post(route('admin.exercises.store'), [
            'name' => 'Tagged Lunge', 'muscle_group' => 'legs', 'is_active' => 1,
            'intensity' => 'high', 'difficulty' => 'advanced', 'goals' => ['strength', 'fat_loss'], 'avoid_for' => ['knee'],
        ])->assertSessionHasNoErrors();

        $exercise = Exercise::where('name', 'Tagged Lunge')->firstOrFail();
        $this->assertSame('high', $exercise->intensity);
        $this->assertSame('advanced', $exercise->difficulty);
        $this->assertSame(['strength', 'fat_loss'], $exercise->goals);
        $this->assertSame(['knee'], $exercise->avoid_for);

        // Unticking every box clears the tags.
        $this->put(route('admin.exercises.update', $exercise), [
            'name' => 'Tagged Lunge', 'muscle_group' => 'legs', 'is_active' => 1, 'intensity' => 'low', 'difficulty' => 'beginner',
        ])->assertSessionHasNoErrors();

        $exercise->refresh();
        $this->assertSame([], $exercise->goals);
        $this->assertSame([], $exercise->avoid_for);
    }

    public function test_exercise_tag_validation(): void
    {
        $this->actingAs($this->trainer())
            ->post(route('admin.exercises.store'), [
                'name' => 'Bad Tags', 'muscle_group' => 'legs', 'is_active' => 1,
                'intensity' => 'extreme', 'difficulty' => 'god', 'goals' => ['nope'], 'avoid_for' => ['toe'],
            ])
            ->assertSessionHasErrors(['intensity', 'difficulty', 'goals.0', 'avoid_for.0']);
    }

    public function test_untagged_exercises_default_to_moderate_beginner(): void
    {
        $this->actingAs($this->trainer())
            ->post(route('admin.exercises.store'), ['name' => 'Plain', 'muscle_group' => 'legs', 'is_active' => 1])
            ->assertSessionHasNoErrors();

        $exercise = Exercise::where('name', 'Plain')->firstOrFail();
        $this->assertSame('moderate', $exercise->intensity);
        $this->assertSame('beginner', $exercise->difficulty);
    }

    public function test_seeder_tags_old_exercises_but_never_overwrites_a_trainers_tags(): void
    {
        // An exercise from before tags existed (goals = null) and one a trainer already tagged.
        Exercise::create(['name' => 'Back Squat', 'muscle_group' => 'legs', 'is_active' => true]);
        Exercise::create(['name' => 'Push-ups', 'muscle_group' => 'chest', 'is_active' => true, 'intensity' => 'low', 'difficulty' => 'beginner', 'goals' => ['flexibility'], 'avoid_for' => []]);

        $this->seed(ExerciseSeeder::class);

        $squat = Exercise::where('name', 'Back Squat')->first();
        $this->assertSame('high', $squat->intensity);
        $this->assertContains('knee', $squat->avoid_for);

        $pushups = Exercise::where('name', 'Push-ups')->first();
        $this->assertSame(['flexibility'], $pushups->goals); // the trainer's choice survives
        $this->assertSame('low', $pushups->intensity);

        $this->assertDatabaseHas('exercises', ['name' => 'Brisk Walk', 'intensity' => 'low']);
    }

    public function test_sidebar_links_follow_permissions(): void
    {
        $this->actingAs($this->customer())->get(route('dashboard'))->assertSee(route('my-fitness'));
        $this->actingAs($this->trainer())->get(route('dashboard'))->assertDontSee(route('my-fitness'));
    }
}
