<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Two-step login</h1>
    </x-slot>

    <div class="mx-auto max-w-2xl space-y-6">
        <p class="text-sm text-gray-600">
            With two-step login, a password alone is not enough to get into your account: you also enter a 6-digit code from an
            authenticator app on your phone (Google Authenticator, Microsoft Authenticator, Authy…). A stolen or guessed password becomes useless.
        </p>

        {{-- Recovery codes: only ever visible right after they are created --}}
        @if ($recoveryCodes)
            <section class="rounded-lg border-2 border-amber-300 bg-amber-50 p-6">
                <h2 class="font-semibold text-amber-900">Save your recovery codes now</h2>
                <p class="mt-1 text-sm text-amber-900">
                    If you lose your phone, each of these codes lets you sign in once. They are shown <strong>only this one time</strong>:
                    copy them somewhere safe (a password manager or a printout).
                </p>
                <ul class="mt-4 grid grid-cols-2 gap-2 font-mono text-sm">
                    @foreach ($recoveryCodes as $code)
                        <li class="rounded bg-white px-3 py-2 text-center tracking-wider text-gray-900">{{ $code }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($required && ! $enabled)
            <p class="rounded-lg bg-red-50 p-4 text-sm font-medium text-red-800">Your role requires two-step login. The rest of the site stays closed until you finish setting it up.</p>
        @endif

        @if ($enabled)
            <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800">On</span>
                    <p class="text-sm text-gray-600">You have {{ $remaining }} recovery {{ str('code')->plural($remaining) }} left.</p>
                </div>

                <details class="rounded-md border border-gray-200 p-4">
                    <summary class="cursor-pointer text-sm font-medium text-gray-800">Make new recovery codes</summary>
                    <form method="POST" action="{{ route('two-factor.recovery-codes') }}" class="mt-3 space-y-3">
                        @csrf
                        <p class="text-xs text-gray-500">The old codes stop working. Confirm with your password.</p>
                        <div>
                            <x-input-label for="regen_password" value="Password" />
                            <x-text-input id="regen_password" name="password" type="password" class="mt-1 block w-full max-w-xs" autocomplete="current-password" required />
                            <x-input-error :messages="$errors->recovery->get('password')" class="mt-2" />
                        </div>
                        <x-primary-button>Create new codes</x-primary-button>
                    </form>
                </details>

                @unless ($required)
                    <details class="rounded-md border border-gray-200 p-4" @if ($errors->disable->any()) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-red-700">Turn off two-step login</summary>
                        <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-3 space-y-3">
                            @csrf @method('DELETE')
                            <div>
                                <x-input-label for="off_password" value="Password" />
                                <x-text-input id="off_password" name="password" type="password" class="mt-1 block w-full max-w-xs" autocomplete="current-password" required />
                                <x-input-error :messages="$errors->disable->get('password')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="off_code" value="Code from your app (or a recovery code)" />
                                <x-text-input id="off_code" name="code" type="text" inputmode="numeric" class="mt-1 block w-full max-w-xs" autocomplete="one-time-code" required />
                                <x-input-error :messages="$errors->disable->get('code')" class="mt-2" />
                            </div>
                            <x-danger-button>Turn off</x-danger-button>
                        </form>
                    </details>
                @endunless
            </section>
        @elseif ($settingUp)
            <section class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">Set it up</h2>
                <ol class="list-decimal space-y-4 ps-5 text-sm text-gray-700">
                    <li>
                        Open your authenticator app and scan this picture:
                        <div class="mt-3 inline-block rounded-md border border-gray-200 bg-white p-2">{!! $qr !!}</div>
                        <p class="mt-2 text-xs text-gray-500">Can't scan? Type this key into the app instead: <span class="select-all font-mono text-gray-800">{{ trim(chunk_split($secret, 4, ' ')) }}</span></p>
                    </li>
                    <li>
                        Enter the 6-digit code the app shows to finish:
                        <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-2 flex flex-wrap items-start gap-2">
                            @csrf
                            <div>
                                <x-text-input name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="10" class="block w-40 text-center tracking-widest" autocomplete="one-time-code" placeholder="123 456" required autofocus />
                                <x-input-error :messages="$errors->get('code')" class="mt-2" />
                            </div>
                            <x-primary-button>Turn on</x-primary-button>
                        </form>
                    </li>
                </ol>
            </section>
        @else
            <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-medium text-gray-700">Off</span>
                    <p class="text-sm text-gray-600">Your account is protected by your password only.</p>
                </div>
                <form method="POST" action="{{ route('two-factor.enable') }}">
                    @csrf
                    <x-primary-button>Set up two-step login</x-primary-button>
                </form>
            </section>
        @endif
    </div>
</x-app-layout>
