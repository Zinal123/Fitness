<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\User;
use App\Models\Video;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/** Training video management (A9): upload, thumbnail, details, publish and hide, delete, preview. */
class VideoManagementTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    private function trainer(): User
    {
        return $this->userWithRole(RoleName::Trainer);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Perfect push-up',
            'description' => 'Hands under shoulders.',
            'category' => 'chest',
            'difficulty' => 'beginner',
            'duration_minutes' => 2,
            'duration_seconds' => 30,
            'video' => UploadedFile::fake()->create('pushup.mp4', 5000, 'video/mp4'),
        ];
    }

    private function upload(array $overrides = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->admin())->post(route('admin.videos.store'), $this->payload($overrides));
    }

    private function video(array $overrides = []): Video
    {
        Storage::disk('local')->put('videos/seed.mp4', 'not really a video');

        return Video::create($overrides + [
            'title' => 'Seed video', 'category' => 'legs', 'difficulty' => 'intermediate', 'duration_seconds' => 95,
            'video_path' => 'videos/seed.mp4', 'video_mime' => 'video/mp4', 'video_size' => 18,
        ]);
    }

    // ---- upload ------------------------------------------------------------------------------

    public function test_a_video_can_be_uploaded_with_its_details_and_starts_unpublished(): void
    {
        $exercise = Exercise::factory()->create();

        $this->upload(['exercise_id' => $exercise->id, 'thumbnail' => UploadedFile::fake()->image('cover.jpg', 640, 360)])
            ->assertRedirect()->assertSessionHasNoErrors();

        $video = Video::firstOrFail();
        $this->assertSame('Perfect push-up', $video->title);
        $this->assertSame('chest', $video->category);
        $this->assertSame('beginner', $video->difficulty);
        $this->assertSame(150, $video->duration_seconds);
        $this->assertSame('2:30', $video->duration_label);
        $this->assertSame($exercise->id, $video->exercise_id);
        $this->assertFalse($video->is_published);
        $this->assertNull($video->published_at);

        $this->assertSame('video/mp4', $video->video_mime);
        $this->assertStringStartsWith('videos/', $video->video_path);
        Storage::disk('local')->assertExists($video->video_path);
        Storage::disk('public')->assertExists($video->thumbnail_path);
        // The video itself is on the private disk, never on the public one.
        Storage::disk('public')->assertMissing($video->video_path);
    }

    public function test_the_stored_name_is_random_and_ignores_the_uploaded_name(): void
    {
        $this->upload(['video' => UploadedFile::fake()->create('../../evil.php.mp4', 100, 'video/mp4')]);

        $path = Video::firstOrFail()->video_path;
        $this->assertMatchesRegularExpression('#^videos/[0-9a-f]{32}\.mp4$#', $path);
    }

    public function test_webm_and_mov_files_are_accepted(): void
    {
        $this->upload(['video' => UploadedFile::fake()->create('a.webm', 100, 'video/webm')])->assertSessionHasNoErrors();
        $this->upload(['title' => 'Second', 'video' => UploadedFile::fake()->create('b.mov', 100, 'video/quicktime')])->assertSessionHasNoErrors();

        $this->assertSame(['video/webm', 'video/quicktime'], Video::orderBy('id')->pluck('video_mime')->all());
    }

    public function test_other_file_types_are_refused(): void
    {
        $this->upload(['video' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')])->assertSessionHasErrors('video');
        $this->upload(['video' => UploadedFile::fake()->create('script.php', 10, 'text/x-php')])->assertSessionHasErrors('video');
        $this->upload(['video' => UploadedFile::fake()->create('renamed.mp4', 100, 'application/pdf')])->assertSessionHasErrors('video');

        $this->assertSame(0, Video::count());
    }

    public function test_a_video_over_the_size_limit_is_refused(): void
    {
        config(['gym.videos.max_mb' => 10]);

        $this->upload(['video' => UploadedFile::fake()->create('big.mp4', 11 * 1024, 'video/mp4')])
            ->assertSessionHasErrors(['video' => 'The video is too big. The limit is 10 MB.']);
        $this->assertSame(0, Video::count());
    }

    public function test_the_thumbnail_must_be_a_picture(): void
    {
        $this->upload(['thumbnail' => UploadedFile::fake()->create('cover.pdf', 10, 'application/pdf')])->assertSessionHasErrors('thumbnail');
        $this->upload(['thumbnail' => UploadedFile::fake()->create('cover.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('thumbnail');
        $this->assertSame(0, Video::count());
    }

    public function test_the_details_are_required_and_checked(): void
    {
        $this->upload(['video' => null])->assertSessionHasErrors('video');
        $this->upload(['title' => ''])->assertSessionHasErrors('title');
        $this->upload(['category' => 'wings'])->assertSessionHasErrors('category');
        $this->upload(['difficulty' => 'godlike'])->assertSessionHasErrors('difficulty');
        $this->upload(['duration_seconds' => 75])->assertSessionHasErrors('duration_seconds');
        $this->upload(['exercise_id' => 9999])->assertSessionHasErrors('exercise_id');
        $this->upload(['duration_minutes' => 0, 'duration_seconds' => 0])->assertSessionHasErrors('duration_minutes');
        $this->assertSame(0, Video::count());
    }

    // ---- publishing --------------------------------------------------------------------------

    public function test_an_admin_can_publish_and_hide_a_video_and_it_is_audited(): void
    {
        $video = $this->video();
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.videos.publish', $video))->assertSessionHas('success');
        $this->assertTrue($video->fresh()->is_published);
        $this->assertNotNull($video->fresh()->published_at);
        $this->assertSame([$video->id], Video::published()->pluck('id')->all());

        $this->actingAs($admin)->patch(route('admin.videos.unpublish', $video))->assertSessionHas('success');
        $this->assertFalse($video->fresh()->is_published);
        $this->assertNull($video->fresh()->published_at);
        $this->assertSame(0, Video::published()->count());

        $this->assertTrue(AuditLog::where('action', 'video.published')->exists());
        $this->assertTrue(AuditLog::where('action', 'video.unpublished')->exists());
    }

    public function test_trainers_can_upload_but_not_publish_or_delete(): void
    {
        $trainer = $this->trainer();

        $this->upload([], $trainer)->assertRedirect()->assertSessionHasNoErrors();
        $video = Video::firstOrFail();
        $this->assertSame($trainer->id, $video->creator?->id);

        $this->actingAs($trainer)->patch(route('admin.videos.publish', $video))->assertForbidden();
        $this->actingAs($trainer)->delete(route('admin.videos.destroy', $video))->assertForbidden();
        $this->assertFalse($video->fresh()->is_published);
        $this->assertNotNull(Video::find($video->id));
    }

    // ---- edit and delete ---------------------------------------------------------------------

    public function test_editing_details_keeps_the_file_and_replacing_it_removes_the_old_one(): void
    {
        $this->upload();
        $video = Video::firstOrFail();
        $oldPath = $video->video_path;

        $this->actingAs($this->admin())->put(route('admin.videos.update', $video), [
            'title' => 'Better title', 'category' => 'chest', 'difficulty' => 'advanced', 'duration_minutes' => 1, 'duration_seconds' => 5,
        ])->assertSessionHasNoErrors();

        $video->refresh();
        $this->assertSame('Better title', $video->title);
        $this->assertSame('advanced', $video->difficulty);
        $this->assertSame(65, $video->duration_seconds);
        $this->assertSame($oldPath, $video->video_path);
        Storage::disk('local')->assertExists($oldPath);

        $this->actingAs($this->admin())->put(route('admin.videos.update', $video), [
            'title' => 'Better title', 'category' => 'chest', 'difficulty' => 'advanced', 'duration_minutes' => 1, 'duration_seconds' => 5,
            'video' => UploadedFile::fake()->create('new.webm', 200, 'video/webm'),
        ])->assertSessionHasNoErrors();

        $video->refresh();
        $this->assertNotSame($oldPath, $video->video_path);
        $this->assertSame('video/webm', $video->video_mime);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($video->video_path);
    }

    public function test_a_thumbnail_can_be_replaced_or_removed(): void
    {
        $this->upload(['thumbnail' => UploadedFile::fake()->image('one.jpg')]);
        $video = Video::firstOrFail();
        $first = $video->thumbnail_path;
        $base = ['title' => 'T', 'category' => 'chest', 'difficulty' => 'beginner', 'duration_minutes' => 1, 'duration_seconds' => 0];

        $this->actingAs($this->admin())->put(route('admin.videos.update', $video), $base + ['thumbnail' => UploadedFile::fake()->image('two.png')]);
        $second = $video->fresh()->thumbnail_path;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->actingAs($this->admin())->put(route('admin.videos.update', $video), $base + ['remove_thumbnail' => '1']);
        $this->assertNull($video->fresh()->thumbnail_path);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_deleting_a_video_removes_its_files(): void
    {
        $this->upload(['thumbnail' => UploadedFile::fake()->image('cover.jpg')]);
        $video = Video::firstOrFail();
        [$file, $thumb] = [$video->video_path, $video->thumbnail_path];

        $this->actingAs($this->admin())->delete(route('admin.videos.destroy', $video))->assertRedirect(route('admin.videos.index'));

        $this->assertSame(0, Video::count());
        Storage::disk('local')->assertMissing($file);
        Storage::disk('public')->assertMissing($thumb);
    }

    public function test_deleting_an_exercise_keeps_the_video(): void
    {
        $exercise = Exercise::factory()->create();
        $video = $this->video(['exercise_id' => $exercise->id]);

        $exercise->delete();

        $this->assertNull($video->fresh()->exercise_id);
    }

    // ---- looking at them ---------------------------------------------------------------------

    public function test_the_list_filters_by_search_category_difficulty_and_status(): void
    {
        $this->video(['title' => 'Leg day basics', 'category' => 'legs', 'difficulty' => 'beginner', 'is_published' => true]);
        $this->video(['title' => 'Chest fly', 'category' => 'chest', 'difficulty' => 'advanced']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.videos.index'))->assertOk()->assertSee('Leg day basics')->assertSee('Chest fly');
        $this->actingAs($admin)->get(route('admin.videos.index', ['search' => 'fly']))->assertSee('Chest fly')->assertDontSee('Leg day basics');
        $this->actingAs($admin)->get(route('admin.videos.index', ['category' => 'legs']))->assertSee('Leg day basics')->assertDontSee('Chest fly');
        $this->actingAs($admin)->get(route('admin.videos.index', ['difficulty' => 'advanced']))->assertSee('Chest fly')->assertDontSee('Leg day basics');
        $this->actingAs($admin)->get(route('admin.videos.index', ['status' => 'published']))->assertSee('Leg day basics')->assertDontSee('Chest fly');
        $this->actingAs($admin)->get(route('admin.videos.index', ['status' => 'draft']))->assertSee('Chest fly')->assertDontSee('Leg day basics');
    }

    public function test_the_detail_page_shows_the_player_and_the_details(): void
    {
        $video = $this->video(['title' => 'Squat form']);

        $this->actingAs($this->admin())->get(route('admin.videos.show', $video))
            ->assertOk()->assertSee('Squat form')->assertSee('1:35')->assertSee('Legs')->assertSee('Intermediate')
            ->assertSee(route('admin.videos.stream', $video), false)->assertSee('Publish');
    }

    public function test_staff_can_stream_the_file_but_nobody_else(): void
    {
        $video = $this->video();

        $response = $this->actingAs($this->admin())->get(route('admin.videos.stream', $video));
        $response->assertOk()->assertHeader('content-type', 'video/mp4');

        $this->actingAs($this->customer())->get(route('admin.videos.stream', $video))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.videos.stream', $video))->assertRedirect(route('login'));
    }

    public function test_a_missing_file_gives_a_404_not_an_error(): void
    {
        $video = $this->video();
        Storage::disk('local')->delete($video->video_path);

        $this->actingAs($this->admin())->get(route('admin.videos.stream', $video))->assertNotFound();
    }

    public function test_customers_cannot_reach_any_video_page(): void
    {
        $video = $this->video();
        $customer = $this->customer();

        $this->actingAs($customer)->get(route('admin.videos.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.videos.show', $video))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.videos.create'))->assertForbidden();
        $this->upload([], $customer)->assertForbidden();
        $this->assertSame(1, Video::count());
    }

    public function test_the_menu_link_follows_the_permission(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertSee('Video library');

        Role::findByName('admin')->revokePermissionTo('videos.view');
        $this->actingAs($this->admin())->get(route('dashboard'))->assertDontSee('Video library');
    }
}
