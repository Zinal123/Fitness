<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit {{ $exercise->name }}</h1>
    </x-slot>

    @include('admin.exercises._form', ['action' => route('admin.exercises.update', $exercise)])
</x-app-layout>
