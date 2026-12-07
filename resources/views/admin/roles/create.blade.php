<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">New role</h1>
    </x-slot>

    @include('admin.roles._form', ['action' => route('admin.roles.store')])
</x-app-layout>
