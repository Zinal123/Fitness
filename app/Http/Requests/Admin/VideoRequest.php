<?php

namespace App\Http\Requests\Admin;

use App\Models\Exercise;
use App\Models\Video;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creating = $this->route('video') === null;
        $maxMb = (int) config('gym.videos.max_mb');

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(array_keys(\App\Models\MuscleGroup::options([$this->route('video')?->category])))],
            'difficulty' => ['required', Rule::in(array_keys(Exercise::DIFFICULTIES))],
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'duration_seconds' => ['required', 'integer', 'min:0', 'max:59'],
            'exercise_id' => ['nullable', 'integer', Rule::exists('exercises', 'id')],
            // Both the extension and the real content type must be a video type we can play in a browser.
            'video' => [$creating ? 'required' : 'nullable', 'file', 'mimes:'.implode(',', array_keys(Video::TYPES)), 'mimetypes:'.implode(',', Video::TYPES), 'max:'.($maxMb * 1024)],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.((int) config('gym.videos.thumbnail_max_mb') * 1024)],
            'remove_thumbnail' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        $maxMb = (int) config('gym.videos.max_mb');

        return [
            'video.required' => 'Choose the video file to upload.',
            'video.uploaded' => "The video could not be uploaded. It may be bigger than the server allows (the limit is {$maxMb} MB).",
            'video.max' => "The video is too big. The limit is {$maxMb} MB.",
            'video.mimes' => 'The video must be an MP4, WebM or MOV file.',
            'video.mimetypes' => 'The video must be an MP4, WebM or MOV file.',
            'thumbnail.uploaded' => 'The thumbnail could not be uploaded.',
        ];
    }

    /** @return array<string, mixed> the fields to save (without the files), with the length as seconds */
    public function videoData(): array
    {
        $data = $this->safe()->only(['title', 'description', 'category', 'difficulty', 'exercise_id']);
        $data['duration_seconds'] = ((int) $this->input('duration_minutes')) * 60 + (int) $this->input('duration_seconds');

        return $data;
    }

    protected function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('duration_minutes') && ! $validator->errors()->has('duration_seconds')
                && ((int) $this->input('duration_minutes')) * 60 + (int) $this->input('duration_seconds') < 1) {
                $validator->errors()->add('duration_minutes', 'Enter how long the video is.');
            }
        });
    }
}
