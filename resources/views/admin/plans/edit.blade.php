<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit plan: {{ $plan->name }}</h1>
    </x-slot>

    @if ($plan->memberships()->exists())
        <p class="mb-6 max-w-2xl rounded-md bg-amber-50 p-3 text-sm text-amber-800">
            This plan has already been sold. Changing price or duration only affects future sales; existing memberships keep their dates and what was paid.
        </p>
    @endif

    @include('admin.plans._form', ['action' => route('admin.plans.update', $plan)])
</x-app-layout>
