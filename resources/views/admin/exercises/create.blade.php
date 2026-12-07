<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">New exercise</h1>
    </x-slot>

    @include('admin.exercises._form', ['action' => route('admin.exercises.store')])
</x-app-layout>
