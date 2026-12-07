@php($input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500')

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Privacy and my data</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        @error('request')
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $message }}</div>
        @enderror

        @can('my_data.export')
            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">Download my data</h2>
                <p class="mt-1 text-sm text-gray-600">
                    A ZIP file with what the gym holds about you: your details, memberships and payments, visits, training, diet,
                    health and body figures, messages, feedback, and your own documents and photos.
                    It does not include your password, or notes the staff write for each other.
                </p>
                <p class="mt-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900">The file can contain health details and identity documents. Do not save it on a shared computer.</p>

                <form method="POST" action="{{ route('my-data.export') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <label class="block text-sm font-medium text-gray-700">Your password
                        <input type="password" name="password" required autocomplete="current-password" class="{{ $input }}">
                    </label>
                    <x-primary-button>Download</x-primary-button>
                    <x-input-error :messages="$errors->export->get('password')" class="w-full" />
                </form>
            </section>
        @endcan

        @can('my_data.delete_request')
            @if ($canBeErased)
                <section class="rounded-lg bg-white p-6 shadow-sm" id="delete">
                    <h2 class="font-semibold text-gray-900">Delete my account</h2>
                    <p class="mt-1 text-sm text-gray-600">You ask, and the gym carries it out. Once it has, <strong>it cannot be undone</strong> and you can no longer sign in.</p>
                    <dl class="mt-3 space-y-2 text-sm text-gray-700">
                        <div><dt class="inline font-medium text-gray-900">Deleted:</dt> <dd class="inline">your name and contact details, ID documents and photos, health, cycle, body and diet records, workout plan, messages, feedback and penalties.</dd></div>
                        <div><dt class="inline font-medium text-gray-900">Kept:</dt> <dd class="inline">payments, receipts and refunds, because the gym needs them for its accounts (it keeps the name that belongs to your receipts with them), and your membership dates, visits and class bookings for its figures, without your name or contact details. Backups are removed as they expire.</dd></div>
                    </dl>

                    @if ($waiting)
                        <p class="mt-4 rounded-md bg-amber-50 p-3 text-sm text-amber-900">Your request is waiting for the gym. You can withdraw it below.</p>
                    @else
                        @if ($hasMembership)
                            <p class="mt-4 rounded-md bg-red-50 p-3 text-sm text-red-800">
                                You still have a membership. Deleting your account ends it and does not refund anything.
                                @can('my_membership.request')
                                    If you want money back, <a href="{{ route('my-membership.requests') }}" class="font-semibold underline">ask for a refund first</a>.
                                @endcan
                            </p>
                        @endif

                        <form method="POST" action="{{ route('my-data.deletion') }}" class="mt-4 space-y-3">
                            @csrf
                            <p class="text-sm text-gray-600">Want a copy of your data? Download it first.</p>
                            <label class="block text-sm font-medium text-gray-700">Why (optional)
                                <textarea name="reason" rows="2" maxlength="500" class="{{ $input }}">{{ old('reason') }}</textarea>
                            </label>
                            <label class="flex items-start gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="understood" value="1" class="mt-0.5 rounded border-gray-300" required>
                                <span>I understand that deleting my account cannot be undone.</span>
                            </label>
                            <label class="block max-w-xs text-sm font-medium text-gray-700">Your password
                                <input type="password" name="password" required autocomplete="current-password" class="{{ $input }}">
                            </label>
                            @foreach ($errors->deletion->all() as $message)
                                <p class="text-sm text-red-600">{{ $message }}</p>
                            @endforeach
                            <x-danger-button>Ask the gym to delete my account</x-danger-button>
                        </form>
                    @endif
                </section>
            @endif
        @endcan

        @if ($mine->isNotEmpty())
            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">My requests</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($mine as $item)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div>
                                <p class="font-medium text-gray-900">Delete my account &middot; {{ $item->status_label }}</p>
                                <p class="text-xs text-gray-500">Sent {{ $item->created_at->format('d M Y H:i') }}</p>
                                @if ($item->staff_note)
                                    <p class="mt-1 text-gray-700">Note from the gym: {{ $item->staff_note }}</p>
                                @endif
                            </div>
                            @if ($item->isPending())
                                @can('my_data.delete_request')
                                    <form method="POST" action="{{ route('my-data.withdraw', $item) }}">
                                        @csrf
                                        <x-secondary-button type="submit">Withdraw</x-secondary-button>
                                    </form>
                                @endcan
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
