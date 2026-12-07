<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">New promo code</h1>
    </x-slot>

    @include('admin.promo-codes._form', ['action' => route('admin.promo-codes.store')])
</x-app-layout>
