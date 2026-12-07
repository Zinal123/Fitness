<?php

namespace App\Services;

use App\Models\User;
use App\Models\Video;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Saves and removes training videos together with their files, so no file is left behind without a record
 * (or a record without its file) when something goes wrong halfway.
 */
class VideoService
{
    /** @param  array<string, mixed>  $data  title, description, category, difficulty, duration_seconds, exercise_id */
    public function create(array $data, UploadedFile $file, ?UploadedFile $thumbnail, ?User $by): Video
    {
        $stored = $this->storeFiles($file, $thumbnail);

        try {
            return Video::create($data + $stored + ['created_by' => $by?->id, 'is_published' => false]);
        } catch (\Throwable $e) {
            $this->deleteFiles($stored['video_path'] ?? null, $stored['thumbnail_path'] ?? null);

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $data */
    public function update(Video $video, array $data, ?UploadedFile $file, ?UploadedFile $thumbnail, bool $removeThumbnail): Video
    {
        $stored = $this->storeFiles($file, $thumbnail);
        $oldVideo = $file ? $video->video_path : null;
        $oldThumbnail = ($thumbnail || $removeThumbnail) ? $video->thumbnail_path : null;

        if ($removeThumbnail && ! $thumbnail) {
            $stored['thumbnail_path'] = null;
        }

        try {
            $video->update($data + $stored);
        } catch (\Throwable $e) {
            $this->deleteFiles($stored['video_path'] ?? null, $stored['thumbnail_path'] ?? null);

            throw $e;
        }

        // Only now that the new record is saved is it safe to drop what it replaced.
        $this->deleteFiles($oldVideo, $oldThumbnail);

        return $video;
    }

    public function delete(Video $video): void
    {
        DB::transaction(fn () => $video->delete());

        $this->deleteFiles($video->video_path, $video->thumbnail_path);
    }

    /** The file as a response that supports seeking. The caller decides who may watch; 404 if the file is gone. */
    public function stream(Video $video): BinaryFileResponse
    {
        $disk = Storage::disk(Video::VIDEO_DISK);

        abort_unless($disk->exists($video->video_path), 404);

        return response()->file($disk->path($video->video_path), [
            'Content-Type' => $video->video_mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function setPublished(Video $video, bool $published): void
    {
        if ($video->is_published === $published) {
            return;
        }

        $video->update(['is_published' => $published, 'published_at' => $published ? now() : null]);

        Audit::record($published ? 'video.published' : 'video.unpublished', $video, $video->auditLabel().($published ? ' was published' : ' was hidden from members'));
    }

    /** @return array<string, mixed> */
    private function storeFiles(?UploadedFile $file, ?UploadedFile $thumbnail): array
    {
        $stored = [];

        if ($file) {
            // The extension comes from the checked content type, never from the uploaded name.
            $extension = array_search($file->getMimeType(), Video::TYPES, true) ?: 'mp4';

            $stored['video_path'] = $file->storeAs('videos', bin2hex(random_bytes(16)).'.'.$extension, Video::VIDEO_DISK);
            $stored['video_mime'] = Video::TYPES[$extension];
            $stored['video_size'] = $file->getSize();
        }

        if ($thumbnail) {
            $stored['thumbnail_path'] = $thumbnail->store('video-thumbnails', Video::THUMBNAIL_DISK);
        }

        return $stored;
    }

    private function deleteFiles(?string $video, ?string $thumbnail): void
    {
        if ($video) {
            Storage::disk(Video::VIDEO_DISK)->delete($video);
        }

        if ($thumbnail) {
            Storage::disk(Video::THUMBNAIL_DISK)->delete($thumbnail);
        }
    }
}
