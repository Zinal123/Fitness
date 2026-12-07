<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit {{ $user->name }}</h1>
    </x-slot>

    @include('admin.users._form', ['action' => route('admin.users.update', $user)])
</x-app-layout>
