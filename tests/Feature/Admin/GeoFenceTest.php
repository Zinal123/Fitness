<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Models\Video;
use App\Notifications\SessionLimitNotification;
use App\Services\GeoFence;
use App\Services\GymSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Geo-fence settings, location checks, the session limit and its alerts (A15). */
class GeoFenceTest extends RbacTestCase
{
    // The gym is here. 0.001 degrees of latitude is about 111 metres.
    private const LAT = 19.0760;

    private const LNG = 72.8777;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function settings(array $values = []): GymSettings
    {
        $s = app(GymSettings::class);
        $s->setMany($values + ['geo.enabled' => true, 'geo.latitude' => self::LAT, 'geo.longitude' => self::LNG, 'geo.radius_m' => 150]);

        return $s;
    }

    private function ping(User $member, float $north = 0.0, ?float $accuracy = 10)
    {
        return $this->actingAs($member)->postJson(route('my-location'), ['lat' => self::LAT + $north, 'lng' => self::LNG, 'accuracy' => $accuracy]);
    }

    private function visit(User $member, string $in = '2026-11-20 09:00', array $overrides = []): Attendance
    {
        return Attendance::create($overrides + ['customer_id' => $member->id, 'checked_in_by' => $this->admin()->id, 'checked_in_at' => Carbon::parse($in, config('app.timezone'))]);
    }

    // ---- the maths ----------------------------------------------------------------------------------------------------

    public function test_distance_is_measured_in_metres(): void
    {
        $fence = app(GeoFence::class);

        $this->assertEqualsWithDelta(111.2, $fence->distanceMetres(self::LAT, self::LNG, self::LAT + 0.001, self::LNG), 1.0);
        $this->assertEqualsWithDelta(0.0, $fence->distanceMetres(self::LAT, self::LNG, self::LAT, self::LNG), 0.001);
        // Mumbai to Delhi is about 1,150 km
        $this->assertEqualsWithDelta(1153000, $fence->distanceMetres(19.0760, 72.8777, 28.6139, 77.2090), 15000);
    }

    public function test_inside_outside_and_unknown(): void
    {
        $this->settings();
        $fence = app(GeoFence::class);

        $this->assertSame('inside', $fence->check(self::LAT, self::LNG, 10)['state']);
        $this->assertSame('inside', $fence->check(self::LAT + 0.001, self::LNG, 10)['state']);          // ~111 m
        $this->assertSame('outside', $fence->check(self::LAT + 0.01, self::LNG, 10)['state']);          // ~1.1 km
        $this->assertSame('unknown', $fence->check(self::LAT + 0.0016, self::LNG, 60)['state']);        // ~178 m, but could be 118 m
        $this->assertSame('unknown', $fence->check(self::LAT + 0.01, self::LNG, 900)['state']);         // too vague to say
        $this->assertSame('unknown', $fence->check(self::LAT, self::LNG, 900)['state']);                // even right at the gym
    }

    public function test_it_only_counts_when_switched_on_and_the_position_is_known(): void
    {
        $this->assertFalse(app(GeoFence::class)->configured());

        $this->settings(['geo.enabled' => false]);
        $this->assertFalse(app(GeoFence::class)->configured());

        $this->settings(['geo.enabled' => true, 'geo.latitude' => null]);
        $this->assertFalse(app(GeoFence::class)->configured());

        $this->settings();
        $this->assertTrue(app(GeoFence::class)->configured());
    }

    // ---- the settings page ---------------------------------------------------------------------------------------------

    public function test_an_admin_saves_the_settings_and_sees_the_map(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.location.edit'))->assertOk()->assertSee('Geo-fence')->assertDontSee('openstreetmap.org/export');

        $this->actingAs($admin)->put(route('admin.location.update'), [
            'geo_enabled' => '1', 'latitude' => '19.0760', 'longitude' => '72.8777', 'radius_m' => 200,
            'videos_inside_only' => '1', 'end_visit_outside' => '1',
            'limit_minutes' => 90, 'alert_minutes' => 10, 'auto_checkout' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.location.edit'));

        $s = app(GymSettings::class);
        $this->assertTrue($s->get('geo.enabled'));
        $this->assertSame(19.076, $s->get('geo.latitude'));
        $this->assertSame(200, $s->get('geo.radius_m'));
        $this->assertTrue($s->get('geo.videos_inside_only'));
        $this->assertTrue($s->get('geo.end_visit_outside'));
        $this->assertSame(90, $s->get('session.limit_minutes'));
        $this->assertSame(10, $s->get('session.alert_minutes'));

        $this->actingAs($admin)->get(route('admin.location.edit'))->assertOk()->assertSee('openstreetmap.org/export/embed.html', false)->assertSee('value="200"', false);
        $this->assertNotNull(AuditLog::where('action', 'location.updated')->first());
    }

    public function test_the_defaults_are_a_two_hour_limit_and_the_fence_off(): void
    {
        $s = app(GymSettings::class);

        $this->assertFalse($s->get('geo.enabled'));
        $this->assertSame(120, $s->get('session.limit_minutes'));
        $this->assertSame(15, $s->get('session.alert_minutes'));
        $this->assertTrue($s->get('session.auto_checkout'));
    }

    public function test_the_settings_are_validated(): void
    {
        $admin = $this->admin();
        $ok = ['radius_m' => 150, 'limit_minutes' => 120, 'alert_minutes' => 15];

        // switching it on needs a position
        $this->actingAs($admin)->put(route('admin.location.update'), $ok + ['geo_enabled' => '1'])->assertSessionHasErrors(['latitude', 'longitude']);
        $this->actingAs($admin)->put(route('admin.location.update'), $ok + ['latitude' => '91', 'longitude' => '72'])->assertSessionHasErrors('latitude');
        $this->actingAs($admin)->put(route('admin.location.update'), $ok + ['latitude' => '19', 'longitude' => '181'])->assertSessionHasErrors('longitude');
        $this->actingAs($admin)->put(route('admin.location.update'), ['radius_m' => 5] + $ok)->assertSessionHasErrors('radius_m');
        $this->actingAs($admin)->put(route('admin.location.update'), ['radius_m' => 9000] + $ok)->assertSessionHasErrors('radius_m');
        $this->actingAs($admin)->put(route('admin.location.update'), ['limit_minutes' => 721] + $ok)->assertSessionHasErrors('limit_minutes');
        // the warning must come before the limit
        $this->actingAs($admin)->put(route('admin.location.update'), ['alert_minutes' => 120] + $ok)->assertSessionHasErrors('alert_minutes');
        // but with no limit the warning does not matter
        $this->actingAs($admin)->put(route('admin.location.update'), ['limit_minutes' => 0, 'alert_minutes' => 30] + $ok)->assertSessionHasNoErrors();

        $this->assertFalse(app(GymSettings::class)->get('geo.enabled'));
    }

    public function test_only_staff_with_the_permission_reach_the_settings(): void
    {
        $viewer = $this->userWithRole(RoleName::Trainer);

        foreach ([$this->customer(), $viewer] as $user) {
            $this->actingAs($user)->get(route('admin.location.edit'))->assertForbidden();
            $this->actingAs($user)->put(route('admin.location.update'), ['radius_m' => 150, 'limit_minutes' => 120, 'alert_minutes' => 15])->assertForbidden();
        }

        $viewer->givePermissionTo('location.view');
        $this->actingAs($viewer)->get(route('admin.location.edit'))->assertOk();
        $this->actingAs($viewer)->put(route('admin.location.update'), ['radius_m' => 150, 'limit_minutes' => 120, 'alert_minutes' => 15])->assertForbidden();

        foreach (['location.view', 'location.edit'] as $permission) {
            $this->assertTrue($this->admin()->can($permission));
        }
    }

    // ---- reporting a position ------------------------------------------------------------------------------------------

    public function test_when_the_fence_is_off_the_answer_is_off(): void
    {
        $this->ping($this->customer())->assertOk()->assertJson(['state' => 'off']);
    }

    public function test_the_report_is_validated_and_needs_the_permission(): void
    {
        $this->settings();
        $member = $this->customer();

        $this->actingAs($member)->postJson(route('my-location'), ['lat' => 'x', 'lng' => 1])->assertStatus(422);
        $this->actingAs($member)->postJson(route('my-location'), ['lat' => 95, 'lng' => 1])->assertStatus(422);
        $this->actingAs($member)->postJson(route('my-location'), ['lat' => 1])->assertStatus(422);

        Role::findByName('customer')->revokePermissionTo('my_location.report');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->ping($member)->assertForbidden();

        auth()->logout();
        $this->postJson(route('my-location'), ['lat' => 1, 'lng' => 1])->assertUnauthorized();
    }

    public function test_being_inside_says_so_and_gives_a_short_pass(): void
    {
        $this->settings();
        $member = $this->customer();

        $this->ping($member, 0.0005)->assertOk()->assertJson(['state' => 'inside'])->assertSessionHas('geo.inside_until', now()->addMinutes(10)->timestamp);
    }

    public function test_being_outside_without_a_visit_changes_nothing(): void
    {
        $this->settings(['geo.end_visit_outside' => true]);
        $member = $this->customer();

        $this->ping($member, 0.02)->assertOk()->assertJson(['state' => 'outside', 'ended' => false])->assertSessionMissing('geo.inside_until');
        $this->assertAuthenticatedAs($member);
    }

    public function test_leaving_during_a_visit_closes_it_and_logs_the_member_out(): void
    {
        $this->settings(['geo.end_visit_outside' => true]);
        $member = $this->customer();
        $visit = $this->visit($member);

        $this->ping($member, 0.02)->assertOk()->assertJson(['state' => 'outside', 'ended' => true, 'redirect' => route('login')]);

        $visit->refresh();
        $this->assertNotNull($visit->checked_out_at);
        $this->assertSame('left_area', $visit->checkout_reason);
        $this->assertGuest();
        $this->assertNotNull(AuditLog::where('action', 'attendance.auto_checkout')->first());
    }

    public function test_leaving_does_nothing_when_the_option_is_off_or_the_reading_is_unsure(): void
    {
        $this->settings(['geo.end_visit_outside' => false]);
        $member = $this->customer();
        $visit = $this->visit($member);

        $this->ping($member, 0.02)->assertJson(['state' => 'outside', 'ended' => false]);
        $this->assertNull($visit->fresh()->checked_out_at);

        $this->settings(['geo.end_visit_outside' => true]);
        $this->ping($member, 0.02, 900)->assertJson(['state' => 'unknown']);
        $this->ping($member, 0.0016, 60)->assertJson(['state' => 'unknown']);
        $this->assertNull($visit->fresh()->checked_out_at);
        $this->assertAuthenticatedAs($member);
    }

    public function test_an_old_forgotten_visit_is_not_closed_by_a_report(): void
    {
        $this->settings(['geo.end_visit_outside' => true]);
        $member = $this->customer();
        $old = $this->visit($member, '2026-11-18 09:00');

        $this->ping($member, 0.02)->assertJson(['ended' => false]);

        $this->assertNull($old->fresh()->checked_out_at);
    }

    public function test_the_page_keeps_reporting_only_during_a_visit_when_leaving_ends_it(): void
    {
        $member = $this->customer();
        $this->visit($member);

        $this->settings(['geo.end_visit_outside' => false]);
        $this->actingAs($member)->get(route('my-attendance'))->assertDontSee(route('my-location'), false);

        $this->settings(['geo.end_visit_outside' => true]);
        $this->actingAs($member)->get(route('my-attendance'))->assertSee(route('my-location'), false);
        // someone not checked in does not get it
        $this->actingAs($this->customer())->get(route('my-attendance'))->assertDontSee(route('my-location'), false);
        // and neither does staff
        $this->actingAs($this->admin())->get(route('admin.attendance.index'))->assertDontSee(route('my-location'), false);
    }

    // ---- videos at the gym -------------------------------------------------------------------------------------------

    private function video(): Video
    {
        Storage::disk('local')->put('videos/x.mp4', 'fake');

        return Video::create(['title' => 'Warm up', 'category' => 'legs', 'difficulty' => 'beginner', 'duration_seconds' => 60, 'video_path' => 'videos/x.mp4', 'video_mime' => 'video/mp4', 'video_size' => 4, 'is_published' => true, 'published_at' => now()]);
    }

    public function test_videos_play_anywhere_unless_the_gym_limits_them(): void
    {
        $member = $this->customer();
        $video = $this->video();

        $this->actingAs($member)->get(route('my-videos.show', $video))->assertOk()->assertSee('<video', false);

        $this->settings(['geo.videos_inside_only' => false]);
        $this->actingAs($member)->get(route('my-videos.show', $video))->assertOk()->assertSee('<video', false);
        $this->actingAs($member)->get(route('my-videos.stream', $video))->assertOk();
    }

    public function test_videos_need_a_position_inside_when_the_gym_limits_them(): void
    {
        $this->settings(['geo.videos_inside_only' => true]);
        $member = $this->customer();
        $video = $this->video();

        $this->actingAs($member)->get(route('my-videos.show', $video))->assertOk()->assertSee('This video plays at the gym')->assertDontSee('<video', false);
        $this->actingAs($member)->get(route('my-videos.stream', $video))->assertForbidden();

        // outside: still locked
        $this->ping($member, 0.02)->assertJson(['state' => 'outside']);
        $this->actingAs($member)->get(route('my-videos.stream', $video))->assertForbidden();

        // inside: it opens
        $this->ping($member, 0.0005)->assertJson(['state' => 'inside']);
        $this->actingAs($member)->get(route('my-videos.show', $video))->assertOk()->assertSee('<video', false);
        $this->actingAs($member)->get(route('my-videos.stream', $video))->assertOk();
    }

    public function test_the_pass_runs_out_after_ten_minutes(): void
    {
        $this->settings(['geo.videos_inside_only' => true]);
        $member = $this->customer();
        $video = $this->video();

        $this->ping($member, 0.0005);
        $this->actingAs($member)->get(route('my-videos.stream', $video))->assertOk();

        Carbon::setTestNow(now()->addMinutes(11));
        $this->actingAs($member)->get(route('my-videos.stream', $video))->assertForbidden();
    }

    public function test_the_limit_does_nothing_while_the_fence_is_off_or_has_no_position(): void
    {
        app(GymSettings::class)->setMany(['geo.videos_inside_only' => true]); // fence itself is not switched on
        $video = $this->video();

        $this->actingAs($this->customer())->get(route('my-videos.stream', $video))->assertOk();
    }

    public function test_staff_can_always_preview_videos(): void
    {
        $this->settings(['geo.videos_inside_only' => true]);
        $video = $this->video();

        $this->actingAs($this->admin())->get(route('admin.videos.stream', $video))->assertOk();
    }

    // ---- the session limit ---------------------------------------------------------------------------------------------

    public function test_a_visit_is_warned_shortly_before_the_limit_once(): void
    {
        Notification::fake();
        $member = $this->customer();
        // limit 120, warn 15 before: 105 minutes in is due
        $due = $this->visit($member, '2026-11-20 08:15');
        $early = $this->visit($this->customer(), '2026-11-20 08:45');

        $this->artisan('gym:enforce-session-limits')->assertSuccessful();

        Notification::assertSentTo($member, SessionLimitNotification::class, fn ($n) => $n->event === 'soon');
        Notification::assertSentToTimes($member, SessionLimitNotification::class, 1);
        $this->assertNotNull($due->fresh()->limit_alerted_at);
        $this->assertNull($due->fresh()->checked_out_at);
        $this->assertNull($early->fresh()->limit_alerted_at);

        $this->artisan('gym:enforce-session-limits')->assertSuccessful();
        Notification::assertSentToTimes($member, SessionLimitNotification::class, 1);
    }

    public function test_a_visit_at_the_limit_is_closed_at_the_limit_and_the_member_told(): void
    {
        Notification::fake();
        $member = $this->customer();
        $visit = $this->visit($member, '2026-11-20 07:30'); // 150 minutes ago

        $this->artisan('gym:enforce-session-limits')->assertSuccessful();

        $visit->refresh();
        $this->assertSame('2026-11-20 09:30', $visit->checked_out_at->format('Y-m-d H:i'));
        $this->assertSame('session_limit', $visit->checkout_reason);
        $this->assertSame(120, $visit->duration_minutes);
        Notification::assertSentTo($member, SessionLimitNotification::class, fn ($n) => $n->event === 'ended');
        $this->assertNotNull(AuditLog::where('action', 'attendance.auto_checkout')->first());
    }

    public function test_with_auto_checkout_off_the_visit_stays_open_and_is_flagged(): void
    {
        Notification::fake();
        app(GymSettings::class)->setMany(['session.auto_checkout' => false]);
        $member = $this->customer();
        $visit = $this->visit($member, '2026-11-20 07:30');

        $this->artisan('gym:enforce-session-limits')->assertSuccessful();

        $this->assertNull($visit->fresh()->checked_out_at);
        Notification::assertSentTo($member, SessionLimitNotification::class, fn ($n) => $n->event === 'over');
        $this->actingAs($this->admin())->get(route('admin.attendance.index'))->assertOk()->assertSee('Over the limit');
    }

    public function test_no_limit_means_nothing_happens(): void
    {
        Notification::fake();
        app(GymSettings::class)->setMany(['session.limit_minutes' => 0]);
        $visit = $this->visit($this->customer(), '2026-11-20 05:00');

        $this->artisan('gym:enforce-session-limits')->expectsOutputToContain('no session limit')->assertSuccessful();

        $this->assertNull($visit->fresh()->checked_out_at);
        Notification::assertNothingSent();
    }

    public function test_old_forgotten_visits_and_finished_ones_are_left_alone(): void
    {
        Notification::fake();
        $forgotten = $this->visit($this->customer(), '2026-11-18 09:00');
        $done = $this->visit($this->customer(), '2026-11-20 06:00', ['checked_out_at' => Carbon::parse('2026-11-20 07:00', config('app.timezone'))]);

        $this->artisan('gym:enforce-session-limits')->assertSuccessful();

        $this->assertNull($forgotten->fresh()->checked_out_at);
        $this->assertSame('2026-11-20 07:00', $done->fresh()->checked_out_at->format('Y-m-d H:i'));
        Notification::assertNothingSent();
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        Notification::fake();
        $visit = $this->visit($this->customer(), '2026-11-20 07:30');

        $this->artisan('gym:enforce-session-limits --dry-run')->expectsOutputToContain('would close: 1')->assertSuccessful();

        $this->assertNull($visit->fresh()->checked_out_at);
        Notification::assertNothingSent();
    }

    public function test_a_mail_problem_does_not_stop_the_other_visits(): void
    {
        $this->mock(\Illuminate\Contracts\Notifications\Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('mail down'));
        $first = $this->visit($this->customer(), '2026-11-20 07:30');
        $second = $this->visit($this->customer(), '2026-11-20 07:00');

        $this->artisan('gym:enforce-session-limits')->assertSuccessful();

        $this->assertNotNull($first->fresh()->checked_out_at);
        $this->assertNotNull($second->fresh()->checked_out_at);
    }

    public function test_the_command_is_scheduled_every_few_minutes(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('gym:enforce-session-limits')->assertSuccessful();
    }

    public function test_the_desk_sees_why_a_visit_ended(): void
    {
        $member = $this->customer(['name' => 'Wandering Wanda']);
        $this->visit($member, '2026-11-20 07:00', ['checked_out_at' => Carbon::parse('2026-11-20 09:00', config('app.timezone')), 'checkout_reason' => 'session_limit']);
        $this->visit($member, '2026-11-20 05:00', ['checked_out_at' => Carbon::parse('2026-11-20 05:40', config('app.timezone')), 'checkout_reason' => 'left_area']);

        $this->actingAs($this->admin())->get(route('admin.attendance.index'))->assertOk()
            ->assertSee('closed at the session limit')->assertSee('left the gym area');
    }

    public function test_the_menu_link_is_only_for_those_who_may_open_the_page(): void
    {
        $this->actingAs($this->admin())->get(route('admin.attendance.index'))->assertSee(route('admin.location.edit'), false);
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertDontSee(route('admin.location.edit'), false);
        $this->assertTrue($this->customer()->can('my_location.report'));
        $this->assertFalse($this->admin()->can('my_location.report'));

        // a member with an ended membership can still be reported on (it is a visit rule, not a membership page)
        $member = $this->customer();
        Membership::create([
            'customer_id' => $member->id,
            'plan_id' => MembershipPlan::factory()->create(['duration_days' => 30, 'grace_days' => 0])->id,
            'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', 'amount_paid' => 1000, 'payment_method' => 'cash',
        ]);
        $this->settings();
        $this->ping($member, 0.0005)->assertOk()->assertJson(['state' => 'inside']);
    }
}
