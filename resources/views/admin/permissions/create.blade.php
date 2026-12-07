<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">New permission</h1>
    </x-slot>

    @include('admin.permissions._form', ['action' => route('admin.permissions.store')])
</x-app-layout>
