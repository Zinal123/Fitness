<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Upload a training video</h1>
    </x-slot>

    @include('admin.videos._form', ['action' => route('admin.videos.store')])
</x-app-layout>
