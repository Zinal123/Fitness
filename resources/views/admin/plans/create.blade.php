<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">New membership plan</h1>
    </x-slot>

    @include('admin.plans._form', ['action' => route('admin.plans.store')])
</x-app-layout>
