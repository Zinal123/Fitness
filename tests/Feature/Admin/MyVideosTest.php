<?php

namespace Tests\Feature\Admin;

use App\Models\Video;
use App\Models\VideoWatch;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/** Customer portal: browsing, watching and marking training videos (C7). */
class MyVideosTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    private function video(array $overrides = []): Video
    {
        Storage::disk('local')->put('videos/seed.mp4', 'not really a video');

        return Video::create($overrides + [
            'title' => 'Seed video', 'category' => 'legs', 'difficulty' => 'intermediate', 'duration_seconds' => 600,
            'video_path' => 'videos/seed.mp4', 'video_mime' => 'video/mp4', 'video_size' => 18,
            'is_published' => true, 'published_at' => now(),
        ]);
    }

    public function test_a_customer_sees_published_videos_only(): void
    {
        $this->video(['title' => 'Leg day basics']);
        $this->video(['title' => 'Secret draft', 'is_published' => false, 'published_at' => null]);

        $this->actingAs($this->customer())->get(route('my-videos'))
            ->assertOk()->assertSee('Leg day basics')->assertSee('10:00')->assertDontSee('Secret draft');
    }

    public function test_the_empty_library_says_so(): void
    {
        $this->actingAs($this->customer())->get(route('my-videos'))->assertOk()->assertSee('No videos have been published yet');
    }

    public function test_the_list_filters_by_body_part_difficulty_length_and_search(): void
    {
        $this->video(['title' => 'Quick squats', 'category' => 'legs', 'difficulty' => 'beginner', 'duration_seconds' => 120]);
        $this->video(['title' => 'Chest builder', 'category' => 'chest', 'difficulty' => 'advanced', 'duration_seconds' => 1200, 'description' => 'heavy pressing']);
        $this->video(['title' => 'Back basics', 'category' => 'back', 'difficulty' => 'intermediate', 'duration_seconds' => 600]);
        $me = $this->customer();

        $this->actingAs($me)->get(route('my-videos', ['category' => 'chest']))->assertSee('Chest builder')->assertDontSee('Quick squats')->assertDontSee('Back basics');
        $this->actingAs($me)->get(route('my-videos', ['difficulty' => 'beginner']))->assertSee('Quick squats')->assertDontSee('Chest builder');
        $this->actingAs($me)->get(route('my-videos', ['length' => 'short']))->assertSee('Quick squats')->assertDontSee('Back basics')->assertDontSee('Chest builder');
        $this->actingAs($me)->get(route('my-videos', ['length' => 'medium']))->assertSee('Back basics')->assertDontSee('Quick squats')->assertDontSee('Chest builder');
        $this->actingAs($me)->get(route('my-videos', ['length' => 'long']))->assertSee('Chest builder')->assertDontSee('Back basics');
        $this->actingAs($me)->get(route('my-videos', ['search' => 'pressing']))->assertSee('Chest builder')->assertDontSee('Quick squats');
        // Nonsense in the address bar is ignored, not an error.
        $this->actingAs($me)->get(route('my-videos', ['category' => 'wings', 'length' => 'huge', 'watched' => 'maybe']))->assertOk()->assertSee('Back basics');
    }

    public function test_the_watched_filter_and_counter_are_personal(): void
    {
        $seen = $this->video(['title' => 'Seen it']);
        $this->video(['title' => 'Brand new']);
        $me = $this->customer();
        $other = $this->customer();
        VideoWatch::create(['video_id' => $seen->id, 'customer_id' => $me->id, 'watched_at' => now()]);

        $this->actingAs($me)->get(route('my-videos', ['watched' => 'yes']))->assertSee('Seen it')->assertDontSee('Brand new');
        $this->actingAs($me)->get(route('my-videos', ['watched' => 'no']))->assertSee('Brand new')->assertDontSee('Seen it');
        $this->actingAs($me)->get(route('my-videos'))->assertSee('1</span> of 2 videos', false);

        // Someone else's mark changes nothing for me, and mine shows nothing for them.
        $this->actingAs($other)->get(route('my-videos', ['watched' => 'yes']))->assertDontSee('Seen it');
        $this->actingAs($other)->get(route('my-videos'))->assertSee('0</span> of 2 videos', false);
    }

    public function test_a_customer_can_open_and_stream_a_published_video(): void
    {
        $video = $this->video(['title' => 'Squat form', 'description' => 'Knees out.']);
        $this->video(['title' => 'Lunge form']);
        $me = $this->customer();

        $this->actingAs($me)->get(route('my-videos.show', $video))
            ->assertOk()->assertSee('Squat form')->assertSee('Knees out.')->assertSee(route('my-videos.stream', $video), false)
            ->assertSee('Mark as watched')->assertSee('Lunge form');

        $this->actingAs($me)->get(route('my-videos.stream', $video))->assertOk()->assertHeader('content-type', 'video/mp4');
    }

    public function test_an_unpublished_video_is_a_404_everywhere_for_customers(): void
    {
        $draft = $this->video(['is_published' => false, 'published_at' => null]);
        $me = $this->customer();

        $this->actingAs($me)->get(route('my-videos.show', $draft))->assertNotFound();
        $this->actingAs($me)->get(route('my-videos.stream', $draft))->assertNotFound();
        $this->actingAs($me)->post(route('my-videos.watched', $draft))->assertNotFound();
        $this->actingAs($me)->delete(route('my-videos.unwatched', $draft))->assertNotFound();
        $this->assertSame(0, VideoWatch::count());
    }

    public function test_a_hidden_video_stops_working_at_once(): void
    {
        $video = $this->video();
        $me = $this->customer();
        $this->actingAs($me)->get(route('my-videos.stream', $video))->assertOk();

        $video->update(['is_published' => false]);

        $this->actingAs($me)->get(route('my-videos.stream', $video))->assertNotFound();
    }

    public function test_a_video_can_be_marked_watched_once_and_unmarked(): void
    {
        $video = $this->video();
        $me = $this->customer();

        $this->actingAs($me)->post(route('my-videos.watched', $video))->assertSessionHas('success');
        $this->actingAs($me)->post(route('my-videos.watched', $video))->assertSessionHas('success');
        $this->assertSame(1, VideoWatch::where('customer_id', $me->id)->count());
        $this->actingAs($me)->get(route('my-videos.show', $video))->assertSee('Watched')->assertSee('Undo');

        $this->actingAs($me)->delete(route('my-videos.unwatched', $video))->assertSessionHas('success');
        $this->assertSame(0, VideoWatch::count());
    }

    public function test_one_customers_mark_does_not_touch_another(): void
    {
        $video = $this->video();
        $a = $this->customer();
        $b = $this->customer();

        $this->actingAs($a)->post(route('my-videos.watched', $video));
        $this->actingAs($b)->delete(route('my-videos.unwatched', $video));

        $this->assertSame(1, VideoWatch::where('customer_id', $a->id)->count());
    }

    public function test_the_admin_page_counts_who_watched(): void
    {
        $video = $this->video();
        VideoWatch::create(['video_id' => $video->id, 'customer_id' => $this->customer()->id, 'watched_at' => now()]);
        VideoWatch::create(['video_id' => $video->id, 'customer_id' => $this->customer()->id, 'watched_at' => now()]);

        $this->actingAs($this->admin())->get(route('admin.videos.show', $video))->assertOk()->assertSee('2 members');
    }

    public function test_the_permission_controls_the_page_the_marks_and_the_menu(): void
    {
        $video = $this->video();
        $me = $this->customer();
        $this->actingAs($me)->get(route('dashboard'))->assertSee('Training videos');

        Role::findByName('customer')->revokePermissionTo('my_videos.track');
        $this->actingAs($me)->post(route('my-videos.watched', $video))->assertForbidden();
        $this->actingAs($me)->get(route('my-videos.show', $video))->assertOk()->assertDontSee('Mark as watched');

        Role::findByName('customer')->revokePermissionTo('my_videos.view');
        $this->actingAs($me)->get(route('my-videos'))->assertForbidden();
        $this->actingAs($me)->get(route('my-videos.stream', $video))->assertForbidden();
        $this->actingAs($me)->get(route('dashboard'))->assertDontSee('Training videos');
    }

    public function test_guests_are_sent_to_login(): void
    {
        $video = $this->video();

        $this->get(route('my-videos'))->assertRedirect(route('login'));
        $this->get(route('my-videos.stream', $video))->assertRedirect(route('login'));
    }

    public function test_deleting_a_video_removes_the_marks(): void
    {
        $video = $this->video();
        VideoWatch::create(['video_id' => $video->id, 'customer_id' => $this->customer()->id, 'watched_at' => now()]);

        $video->delete();

        $this->assertSame(0, VideoWatch::count());
    }
}
