<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit {{ $video->title }}</h1>
    </x-slot>

    @include('admin.videos._form', ['action' => route('admin.videos.update', $video)])
</x-app-layout>
