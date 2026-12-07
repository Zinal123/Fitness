<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit rule</h1>
    </x-slot>

    @include('admin.rules._form', ['action' => route('admin.rules.update', $rule), 'rule' => $rule])
</x-app-layout>
