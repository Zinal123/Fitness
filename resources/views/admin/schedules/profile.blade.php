<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; {{ $customer->name }}</a>
            <h1 class="text-xl font-semibold text-gray-800">Fitness profile</h1>
        </div>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @can('fitness_profiles.edit')
            <form method="POST" action="{{ route('admin.schedules.profile.update', $customer) }}" class="space-y-6">
                @csrf @method('PUT')

                <section class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
                    <p class="text-sm text-gray-500">Fill this in from the customer's intake chat. Customers can also update it themselves from their portal.</p>
                    @include('partials.fitness-fields')
                </section>

                <div class="flex items-center gap-3">
                    <x-primary-button>Save and see suggestions</x-primary-button>
                    <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
                </div>
            </form>
        @else
            <section class="rounded-lg bg-white p-6 text-sm text-gray-700 shadow-sm">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div><dt class="text-gray-500">Goal</dt><dd class="font-medium">{{ $profile->goal_label ?? 'Not set' }}</dd></div>
                    <div><dt class="text-gray-500">Experience</dt><dd class="font-medium">{{ $profile->experience_label ?? 'Not set' }}</dd></div>
                </dl>
            </section>
        @endcan

        @if ($cycle)
            <section class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">Cycle (shared by the customer)</h2>
                @include('admin.schedules._cycle-summary')
                <p class="text-xs text-gray-500">The customer enters and controls this. You can see it but not change it.</p>
            </section>
        @endif
    </div>
</x-app-layout>
