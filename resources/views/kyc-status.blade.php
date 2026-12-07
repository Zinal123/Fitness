@php
    $required = \App\Services\KycDetailsService::required();
    $missing = ($detail ?? new \App\Models\KycDetail)->missing();
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Sign-up approval</h1>
    </x-slot>

    <div class="mx-auto max-w-2xl space-y-6">
        @if ($errors->has('kyc'))
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first('kyc') }}</div>
        @endif

        @if ($user->kyc_status === 'rejected')
            <section class="rounded-lg border border-red-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-red-700">Your sign-up needs a change</h2>
                <p class="mt-2 text-sm text-gray-600">The gym could not approve it yet{{ $user->kyc_reviewed_at ? ' (reviewed '.$user->kyc_reviewed_at->format('d M Y').')' : '' }}. This is why:</p>
                <p class="mt-3 whitespace-pre-line rounded-md bg-red-50 p-3 text-sm text-red-900">{{ $user->kyc_rejection_reason }}</p>
                <p class="mt-4 text-sm text-gray-600">Fix your details below (and in <a href="{{ route('profile.edit') }}" class="text-indigo-600 underline">your profile</a> if it is your name, phone or address), then send it for review again.</p>

                <form method="POST" action="{{ route('kyc.resubmit') }}" class="mt-4">
                    @csrf
                    <x-primary-button>Send for review again</x-primary-button>
                </form>
            </section>
        @else
            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-gray-900">Waiting for approval</h2>
                <p class="mt-2 text-sm text-gray-600">
                    Thank you for signing up{{ $user->kyc_submitted_at ? ' on '.$user->kyc_submitted_at->format('d M Y') : '' }}.
                    The gym checks every new member before the member area opens. We will email you at <span class="font-medium">{{ $user->email }}</span> as soon as it is done.
                </p>
                @if ($required && $missing !== [])
                    <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900">To be approved we also need your sign-up details below. Still missing: {{ implode(', ', $missing) }}.</p>
                @endif
            </section>
        @endif

        @include('kyc-details-form')
    </div>
</x-app-layout>
