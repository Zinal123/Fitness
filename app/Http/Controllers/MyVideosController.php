<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Services\GeoFence;
use App\Models\Video;
use App\Models\VideoWatch;
use App\Services\VideoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Customer portal: browse the published training videos, watch them, and mark the ones I have watched.
 * Routes are guarded by "can:my_videos.view" (and "my_videos.track" for the watched mark). A video that is
 * not published answers 404, exactly like one that does not exist, and so does a mark on someone else's behalf
 * (the mark is always for the logged-in person).
 */
class MyVideosController extends Controller
{
    public function __construct(private VideoService $videos)
    {
    }

    public function index(Request $request): View
    {
        $me = $request->user()->id;
        $category = array_key_exists((string) $request->query('category'), \App\Models\MuscleGroup::labels()) ? $request->query('category') : null;
        $difficulty = array_key_exists((string) $request->query('difficulty'), Exercise::DIFFICULTIES) ? $request->query('difficulty') : null;
        $length = array_key_exists((string) $request->query('length'), Video::LENGTHS) ? $request->query('length') : null;
        $watched = in_array($request->query('watched'), ['yes', 'no'], true) ? $request->query('watched') : null;

        $videos = Video::published()
            ->withExists(['watches as watched' => fn ($q) => $q->where('customer_id', $me)])
            ->search($request->query('search'))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($difficulty, fn ($q) => $q->where('difficulty', $difficulty))
            ->ofLength($length)
            ->when($watched, fn ($q) => $q->whereHas('watches', fn ($w) => $w->where('customer_id', $me), $watched === 'yes' ? '>=' : '<', 1))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return view('my-videos', [
            'videos' => $videos,
            'watchedCount' => VideoWatch::where('customer_id', $me)->whereHas('video', fn ($q) => $q->published())->count(),
            'publishedCount' => Video::published()->count(),
        ]);
    }

    public function show(Request $request, Video $video, GeoFence $fence): View
    {
        $this->ensurePublished($video);

        // The gym limits videos to members who are at the gym: ask for their position first.
        if (! $this->mayWatchHere($request, $fence)) {
            return view('my-video-locked', ['video' => $video, 'radius' => $fence->radius()]);
        }

        $me = $request->user();

        return view('my-video', [
            'video' => $video->load('exercise:id,name'),
            'watched' => $video->watches()->where('customer_id', $me->id)->first(),
            'more' => Video::published()->where('category', $video->category)->whereKeyNot($video->id)
                ->withExists(['watches as watched' => fn ($q) => $q->where('customer_id', $me->id)])
                ->orderByDesc('published_at')->limit(4)->get(),
        ]);
    }

    public function stream(Request $request, Video $video, GeoFence $fence): BinaryFileResponse
    {
        $this->ensurePublished($video);
        abort_unless($this->mayWatchHere($request, $fence), 403, 'Training videos play at the gym.');

        return $this->videos->stream($video);
    }

    public function markWatched(Request $request, Video $video): RedirectResponse
    {
        $this->ensurePublished($video);

        VideoWatch::firstOrCreate(
            ['video_id' => $video->id, 'customer_id' => $request->user()->id],
            ['watched_at' => now()],
        );

        return back()->with('success', 'Marked as watched.');
    }

    public function unmarkWatched(Request $request, Video $video): RedirectResponse
    {
        $this->ensurePublished($video);

        VideoWatch::where('video_id', $video->id)->where('customer_id', $request->user()->id)->delete();

        return back()->with('success', 'Removed from your watched videos.');
    }

    /** True unless the gym limits videos to the gym and this member has not shown, in the last few minutes, that they are there. */
    private function mayWatchHere(Request $request, GeoFence $fence): bool
    {
        return ! $fence->videosNeedLocation() || (int) $request->session()->get('geo.inside_until', 0) > now()->timestamp;
    }

    private function ensurePublished(Video $video): void
    {
        abort_unless($video->is_published, 404);
    }
}
