<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Receipt</h1>
    </x-slot>

    <div class="no-print mx-auto mb-4 max-w-2xl">
        <a href="{{ route('my-payments') }}" class="text-sm text-gray-600 hover:underline">&larr; My payments</a>
    </div>

    @include('partials.receipt', ['payment' => $payment])
</x-app-layout>
