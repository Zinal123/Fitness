@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $canEdit = auth()->user()->can('controls.edit');
    $on = fn (bool $v) => $v ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Global controls</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p class="text-sm text-gray-600">Emergency switches for the whole gym. Every use is written to the audit log. Staff are never blocked by the member switch.</p>

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        {{-- Block all members --}}
        <section class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800">Block all members</h2>
                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $on($controls->membersBlocked()) }}">{{ $controls->membersBlocked() ? 'Members are blocked' : 'Members can use the app' }}</span>
            </div>
            <p class="text-sm text-gray-600">Every member ({{ $memberCount }} right now) sees a closed page instead of the app. They stay signed in, and can use it again the moment you switch this off.</p>

            @if ($canEdit)
                <form method="POST" action="{{ route('admin.controls.members') }}" class="space-y-3" @if (! $controls->membersBlocked()) onsubmit="return confirm('Block every member from the app?')" @endif>
                    @csrf
                    <input type="hidden" name="enabled" value="{{ $controls->membersBlocked() ? 0 : 1 }}">
                    @unless ($controls->membersBlocked())
                        <div>
                            <x-input-label for="members_message" value="What members see (optional)" />
                            <textarea id="members_message" name="message" rows="2" maxlength="300" placeholder="{{ \App\Services\GlobalControls::DEFAULT_MEMBERS_MESSAGE }}" class="{{ $input }}"></textarea>
                        </div>
                    @else
                        <p class="text-sm text-gray-700">Showing members: <em>{{ $controls->membersMessage() }}</em></p>
                    @endunless
                    <button class="rounded-md px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white {{ $controls->membersBlocked() ? 'bg-green-600 hover:bg-green-500' : 'bg-red-600 hover:bg-red-500' }}">
                        {{ $controls->membersBlocked() ? 'Let members back in' : 'Block all members' }}
                    </button>
                </form>
            @endif
        </section>

        {{-- Sign everybody out --}}
        <section class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-800">Sign everybody out</h2>
            <p class="text-sm text-gray-600">Ends every sign-in on every browser and app, and revokes app tokens. People can sign in again straight away (switch on <em>Block all members</em> first to keep members out). You stay signed in.</p>

            @if ($canEdit)
                <form method="POST" action="{{ route('admin.controls.logout') }}" class="flex flex-wrap items-end gap-3" onsubmit="return confirm('Sign these people out everywhere?')">
                    @csrf
                    <div>
                        <x-input-label for="scope" value="Who" />
                        <select id="scope" name="scope" class="{{ $input }}">
                            <option value="members">All members</option>
                            <option value="everyone">Everyone, staff included</option>
                        </select>
                    </div>
                    <button class="rounded-md bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500">Sign them out</button>
                </form>
            @endif
        </section>

        {{-- Maintenance --}}
        <section class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800">Maintenance mode</h2>
                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $on($controls->maintenance()) }}">{{ $controls->maintenance() ? 'On' : 'Off' }}</span>
            </div>
            <p class="text-sm text-gray-600">Everyone except people who manage these controls sees a "back soon" page. The sign-in page, the payment webhook and the health check stay open.</p>

            @if ($canEdit)
                <form method="POST" action="{{ route('admin.controls.maintenance') }}" class="space-y-3" @if (! $controls->maintenance()) onsubmit="return confirm('Switch maintenance mode on?')" @endif>
                    @csrf
                    <input type="hidden" name="enabled" value="{{ $controls->maintenance() ? 0 : 1 }}">
                    @unless ($controls->maintenance())
                        <div>
                            <x-input-label for="maintenance_message" value="What people see (optional)" />
                            <textarea id="maintenance_message" name="message" rows="2" maxlength="300" placeholder="{{ \App\Services\GlobalControls::DEFAULT_MAINTENANCE_MESSAGE }}" class="{{ $input }}"></textarea>
                        </div>
                    @else
                        <p class="text-sm text-gray-700">Showing: <em>{{ $controls->maintenanceMessage() }}</em></p>
                    @endunless
                    <button class="rounded-md px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white {{ $controls->maintenance() ? 'bg-green-600 hover:bg-green-500' : 'bg-red-600 hover:bg-red-500' }}">
                        {{ $controls->maintenance() ? 'Switch maintenance mode off' : 'Switch maintenance mode on' }}
                    </button>
                </form>
            @endif
        </section>

        {{-- Emergency notice --}}
        <section class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800">Emergency notice</h2>
                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $on($controls->notice() !== null) }}">{{ $controls->notice() !== null ? 'Showing' : 'None' }}</span>
            </div>
            <p class="text-sm text-gray-600">A red bar on top of every page, for everyone who is signed in and on the sign-in page, until you take it down. Tick the box to also send it to every member now, in their inbox and by email.</p>

            @if ($controls->notice() !== null)
                <p class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $controls->notice() }}</p>
                @if ($canEdit)
                    <form method="POST" action="{{ route('admin.controls.notice.clear') }}">
                        @csrf @method('DELETE')
                        <button class="rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Take the notice down</button>
                    </form>
                @endif
            @endif

            @if ($canEdit)
                <form method="POST" action="{{ route('admin.controls.notice') }}" class="space-y-3" onsubmit="return confirm('Put this notice on every page?')">
                    @csrf
                    <div>
                        <x-input-label for="notice" value="{{ $controls->notice() !== null ? 'Replace it with' : 'Notice' }}" />
                        <textarea id="notice" name="notice" rows="2" maxlength="{{ \App\Services\GlobalControls::NOTICE_MAX }}" required class="{{ $input }}">{{ old('notice') }}</textarea>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="announce" value="1" class="rounded border-gray-300"> Also send it to all {{ $memberCount }} members now (inbox and email)
                    </label>
                    <x-primary-button>Post the notice</x-primary-button>
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
