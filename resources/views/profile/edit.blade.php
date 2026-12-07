<x-app-layout>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Profile') }}
        </h1>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @if (app(\App\Services\DataRequestService::class)->canBeErased($user))
                        <h2 class="text-lg font-medium text-gray-900">Privacy and my data</h2>
                        <p class="mt-1 text-sm text-gray-600">Download a copy of your data, or ask the gym to delete your account.</p>
                        @can('my_data.view')
                            <a href="{{ route('my-data') }}" class="mt-3 inline-block text-sm font-semibold text-indigo-600 hover:underline">Open Privacy and my data</a>
                        @else
                            <p class="mt-3 text-sm text-gray-600">Ask the gym's front desk.</p>
                        @endcan
                    @else
                        @include('profile.partials.delete-user-form')
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
