<x-guest-layout>
    <h1 class="sr-only">{{ __('Two-step sign-in') }}</h1>

    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <p class="mb-4 text-sm text-gray-600" x-show="! recovery">
            Enter the 6-digit code from your authenticator app to finish signing in.
        </p>
        <p class="mb-4 text-sm text-gray-600" x-show="recovery" x-cloak>
            Enter one of your recovery codes. Each one works only once.
        </p>

        <form method="POST" action="{{ url('two-factor-challenge') }}">
            @csrf

            <div x-show="! recovery">
                <x-input-label for="code" value="Code" />
                <x-text-input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="10" class="mt-1 block w-full text-center text-lg tracking-widest"
                              autocomplete="one-time-code" autofocus x-bind:disabled="recovery" />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
            </div>

            <div x-show="recovery" x-cloak>
                <x-input-label for="recovery_code" value="Recovery code" />
                <x-text-input id="recovery_code" name="recovery_code" type="text" maxlength="20" class="mt-1 block w-full text-center font-mono tracking-wider"
                              autocomplete="off" placeholder="abcde-fghij" x-bind:disabled="! recovery" />
                <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
            </div>

            <div class="mt-5 flex items-center justify-between">
                <button type="button" class="text-sm text-gray-600 underline hover:text-gray-900" @click="recovery = ! recovery"
                        x-text="recovery ? 'Use my authenticator app' : 'Use a recovery code'"></button>

                <x-primary-button>Sign in</x-primary-button>
            </div>
        </form>

        <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="text-gray-500 underline hover:text-gray-800">Back to sign in</a></p>
    </div>
</x-guest-layout>
