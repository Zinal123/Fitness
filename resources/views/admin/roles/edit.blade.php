<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit role: {{ $role->name }}</h1>
    </x-slot>

    @include('admin.roles._form', ['action' => route('admin.roles.update', $role)])
</x-app-layout>
