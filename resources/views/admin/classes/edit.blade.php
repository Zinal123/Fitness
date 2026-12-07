<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit class: {{ $gymClass->name }}</h1>
    </x-slot>

    @include('admin.classes._form', ['action' => route('admin.classes.update', $gymClass)])
</x-app-layout>
