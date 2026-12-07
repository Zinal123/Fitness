<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit permission</h1>
    </x-slot>

    @include('admin.permissions._form', ['action' => route('admin.permissions.update', $permission)])
</x-app-layout>
