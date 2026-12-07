<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Announcements</h1>
    </x-slot>

    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3">
            <p class="text-sm text-gray-600">Messages to many members at once. Each member gets it in <em>My messages</em> and, if you choose, by email.</p>
            @can('broadcasts.create')
                <a href="{{ route('admin.broadcasts.create') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ New announcement</a>
            @endcan
        </div>

        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Announcement</th>
                        <th class="px-4 py-3">Audience</th>
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Reached</th>
                        <th class="px-4 py-3 text-right">Emailed</th>
                        <th class="px-4 py-3 text-right">Read</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($broadcasts as $broadcast)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.broadcasts.show', $broadcast) }}" class="font-medium text-indigo-700 hover:underline">{{ $broadcast->title }}</a>
                                <p class="text-xs text-gray-500">by {{ $broadcast->creator?->name ?? 'a former staff member' }}</p>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $audiences[$broadcast->audience] ?? $broadcast->audience }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ ($broadcast->sent_at ?? $broadcast->scheduled_at)->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3">@include('admin.broadcasts._status', ['broadcast' => $broadcast])</td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ $broadcast->recipients_count }}</td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ $broadcast->emailed_count }}</td>
                            <td class="px-4 py-3 text-right text-gray-700">
                                {{ $broadcast->read_count }}
                                @if ($broadcast->recipients_count > 0)
                                    <span class="text-xs text-gray-500">({{ round($broadcast->read_count * 100 / $broadcast->recipients_count) }}%)</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">No announcements yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($broadcasts->hasPages())
            <div>{{ $broadcasts->links() }}</div>
        @endif
    </div>
</x-app-layout>
