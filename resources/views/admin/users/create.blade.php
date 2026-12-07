<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">New user</h1>
    </x-slot>

    @include('admin.users._form', ['user' => null, 'action' => route('admin.users.store')])
</x-app-layout>
