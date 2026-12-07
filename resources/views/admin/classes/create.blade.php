<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">New class</h1>
    </x-slot>

    @include('admin.classes._form', ['action' => route('admin.classes.store')])
</x-app-layout>
