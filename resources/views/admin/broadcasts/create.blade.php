@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.broadcasts.index') }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Announcements</a>
            <h1 class="text-xl font-semibold text-gray-800">New announcement</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <form method="POST" action="{{ route('admin.broadcasts.store') }}" class="space-y-5 rounded-lg bg-white p-6 shadow-sm"
              x-data="{ audience: @js(old('audience', 'all')) }">
            @csrf

            @if ($templates->isNotEmpty())
                <div>
                    <x-input-label for="template" value="Start from a saved text" />
                    <select id="template" class="{{ $input }}"
                            x-on:change="const t = JSON.parse($event.target.value || 'null'); if (t) { $refs.title.value = t.title; $refs.body.value = t.body; }">
                        <option value="">Choose…</option>
                        @foreach ($templates as $template)
                            <option value="{{ json_encode(['title' => $template->title, 'body' => $template->body]) }}">{{ $template->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <x-input-label for="title" value="Title (also the email subject)" />
                <input id="title" name="title" x-ref="title" type="text" maxlength="{{ \App\Models\Broadcast::TITLE_MAX }}" required value="{{ old('title') }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('title')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="body" value="Message" />
                <textarea id="body" name="body" x-ref="body" rows="6" maxlength="{{ \App\Models\Broadcast::BODY_MAX }}" required class="{{ $input }}">{{ old('body') }}</textarea>
                <p class="mt-1 text-xs text-gray-500">Write <code>{name}</code> to put each member's first name in the text.</p>
                <x-input-error :messages="$errors->get('body')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="audience" value="Who gets it" />
                <select id="audience" name="audience" x-model="audience" class="{{ $input }}">
                    @foreach ($audiences as $key => $label)
                        <option value="{{ $key }}" @selected(old('audience', 'all') === $key)>{{ $label }}@if ($counts[$key] !== null) ({{ $counts[$key] }})@endif</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-gray-500">Only members with a live account and an approved sign-up are counted. The list is worked out at the moment of sending.</p>
                <x-input-error :messages="$errors->get('audience')" class="mt-1" />
            </div>

            <div x-show="audience === 'trainer'" x-cloak>
                <x-input-label for="trainer_id" value="Trainer" />
                <select id="trainer_id" name="trainer_id" class="{{ $input }}">
                    <option value="">Choose…</option>
                    @foreach ($trainers as $trainer)
                        <option value="{{ $trainer->id }}" @selected((int) old('trainer_id') === $trainer->id)>{{ $trainer->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('trainer_id')" class="mt-1" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="scheduled_at" value="Send later (leave empty to send now)" />
                    <input id="scheduled_at" name="scheduled_at" type="datetime-local" min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('scheduled_at') }}" class="{{ $input }}">
                    <x-input-error :messages="$errors->get('scheduled_at')" class="mt-1" />
                </div>
                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="send_email" value="0">
                        <input type="checkbox" name="send_email" value="1" @checked(old('send_email', '1') == '1') class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Also send it by email
                    </label>
                </div>
            </div>

            <div>
                <x-input-label for="template_name" value="Save this text as a template (optional)" />
                <input id="template_name" name="template_name" type="text" maxlength="80" placeholder="Template name" value="{{ old('template_name') }}" class="{{ $input }} sm:max-w-sm">
                <x-input-error :messages="$errors->get('template_name')" class="mt-1" />
            </div>

            <x-primary-button>Send announcement</x-primary-button>
        </form>

        @if ($templates->isNotEmpty())
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Saved texts</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($templates as $template)
                        <li class="flex items-center justify-between gap-3 px-5 py-3">
                            <span><span class="font-medium text-gray-800">{{ $template->name }}</span> <span class="text-gray-500">&middot; {{ $template->title }}</span></span>
                            <form method="POST" action="{{ route('admin.notification-templates.destroy', $template) }}" onsubmit="return confirm('Delete this template?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 hover:underline">Delete</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
