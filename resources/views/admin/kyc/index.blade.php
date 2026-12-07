<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Sign-up approvals</h1>
    </x-slot>

    <div class="space-y-4">
        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <nav class="flex flex-wrap gap-2" aria-label="Approval status">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('admin.kyc.index', ['status' => $key]) }}"
                       class="rounded-full px-4 py-1.5 text-sm font-medium {{ $tab === $key ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">
                        {{ $label }}
                        @if (in_array($key, ['pending', 'rejected'], true) && ($counts[$key] ?? 0) > 0)
                            <span class="ms-1 rounded-full bg-white/25 px-2 text-xs">{{ $counts[$key] }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.kyc.index') }}" class="flex gap-2">
                <input type="hidden" name="status" value="{{ $tab }}">
                <input aria-label="Search name, email or phone" type="search" name="search" value="{{ request('search') }}" placeholder="Search name, email or phone"
                       class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:w-64">
                <x-primary-button>Search</x-primary-button>
            </form>
        </div>

        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Member</th>
                        <th class="px-4 py-3">Phone</th>
                        <th class="px-4 py-3">Signed up</th>
                        <th class="px-4 py-3">Details</th>
                        @if ($tab !== 'pending')
                            <th class="px-4 py-3">Reviewed</th>
                        @endif
                        @if ($tab === 'rejected')
                            <th class="px-4 py-3">Reason</th>
                        @endif
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($members as $member)
                        <tr class="align-top hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $member->avatar_url }}" alt="" class="h-9 w-9 rounded-full object-cover">
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $member->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $member->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $member->phone ?: '—' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-500">{{ ($member->kyc_submitted_at ?? $member->created_at)->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($member->kycDetail?->isComplete())
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Complete</span>
                                @elseif ($member->kycDetail)
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">Incomplete</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Not started</span>
                                @endif
                            </td>
                            @if ($tab !== 'pending')
                                <td class="px-4 py-3 whitespace-nowrap text-gray-500">
                                    {{ $member->kyc_reviewed_at?->format('d M Y') }}
                                    @if ($member->kycReviewer)
                                        <span class="block text-xs">by {{ $member->kycReviewer->name }}</span>
                                    @endif
                                </td>
                            @endif
                            @if ($tab === 'rejected')
                                <td class="max-w-xs px-4 py-3 text-gray-600">{{ $member->kyc_rejection_reason }}</td>
                            @endif
                            <td class="px-4 py-3">
                                <div class="flex flex-col items-end gap-2">
                                    <div class="flex items-center gap-3 whitespace-nowrap">
                                        @can('view', $member)
                                            <a href="{{ route('admin.users.show', $member) }}" class="text-gray-600 hover:underline">View</a>
                                        @endcan
                                        @can('review', $member)
                                            @if ($tab !== 'approved')
                                                <form method="POST" action="{{ route('admin.users.kyc.approve', $member) }}">
                                                    @csrf
                                                    <button class="text-green-700 hover:underline">Approve</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </div>
                                    @can('review', $member)
                                        @if ($tab === 'pending')
                                            <details class="w-64">
                                                <summary class="cursor-pointer text-right text-red-600 hover:underline">Reject…</summary>
                                                <form method="POST" action="{{ route('admin.users.kyc.reject', $member) }}" class="mt-2 space-y-2">
                                                    @csrf
                                                    <label class="sr-only" for="reason-{{ $member->id }}">Reason shown to the member</label>
                                                    <textarea id="reason-{{ $member->id }}" name="reason" rows="3" required minlength="5" maxlength="500" placeholder="Reason (the member sees this)"
                                                              class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-red-500 focus:ring-red-500"></textarea>
                                                    <button class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500">Reject</button>
                                                </form>
                                            </details>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">
                            @if ($tab === 'pending') Nobody is waiting for approval. @elseif ($tab === 'rejected') No rejected sign-ups. @else No sign-ups approved by staff yet. @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($members->hasPages())
            <div>{{ $members->links() }}</div>
        @endif
    </div>
</x-app-layout>
