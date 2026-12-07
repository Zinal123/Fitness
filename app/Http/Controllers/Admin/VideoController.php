<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VideoRequest;
use App\Models\Exercise;
use App\Models\Video;
use App\Services\VideoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The training video library: upload, describe, publish and hide, delete.
 * Index/create/store/show/edit/update/destroy are authorised through VideoPolicy; publish, unpublish and stream by their routes.
 */
class VideoController extends Controller
{
    public function __construct(private VideoService $videos)
    {
        $this->authorizeResource(Video::class, 'video');
    }

    public function index(Request $request): View
    {
        $videos = Video::query()
            ->with('exercise:id,name')
            ->search($request->query('search'))
            ->when(array_key_exists((string) $request->query('category'), \App\Models\MuscleGroup::labels()), fn ($q) => $q->where('category', $request->query('category')))
            ->when(array_key_exists((string) $request->query('difficulty'), Exercise::DIFFICULTIES), fn ($q) => $q->where('difficulty', $request->query('difficulty')))
            ->when($request->query('status') === 'published', fn ($q) => $q->where('is_published', true))
            ->when($request->query('status') === 'draft', fn ($q) => $q->where('is_published', false))
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return view('admin.videos.index', compact('videos'));
    }

    public function create(): View
    {
        return view('admin.videos.create', ['exercises' => $this->exercises()]);
    }

    public function store(VideoRequest $request): RedirectResponse
    {
        $video = $this->videos->create($request->videoData(), $request->file('video'), $request->file('thumbnail'), $request->user());

        return redirect()->route('admin.videos.show', $video)
            ->with('success', "Video {$video->title} uploaded. It is hidden from members until you publish it.");
    }

    public function show(Video $video): View
    {
        return view('admin.videos.show', ['video' => $video->load('exercise:id,name', 'creator')->loadCount('watches')]);
    }

    public function edit(Video $video): View
    {
        return view('admin.videos.edit', ['video' => $video, 'exercises' => $this->exercises()]);
    }

    public function update(VideoRequest $request, Video $video): RedirectResponse
    {
        $this->videos->update($video, $request->videoData(), $request->file('video'), $request->file('thumbnail'), $request->boolean('remove_thumbnail'));

        return redirect()->route('admin.videos.show', $video)->with('success', "Video {$video->title} updated.");
    }

    public function destroy(Video $video): RedirectResponse
    {
        $this->videos->delete($video);

        return redirect()->route('admin.videos.index')->with('success', "Video {$video->title} deleted.");
    }

    public function publish(Video $video): RedirectResponse
    {
        $this->videos->setPublished($video, true);

        return back()->with('success', "{$video->title} is published. Members can see it.");
    }

    public function unpublish(Video $video): RedirectResponse
    {
        $this->videos->setPublished($video, false);

        return back()->with('success', "{$video->title} is hidden from members.");
    }

    /** Streams the file to staff for preview (supports seeking). The files are not on a public link. */
    public function stream(Video $video): BinaryFileResponse
    {
        return $this->videos->stream($video);
    }

    private function exercises()
    {
        return Exercise::orderBy('name')->get(['id', 'name']);
    }
}
