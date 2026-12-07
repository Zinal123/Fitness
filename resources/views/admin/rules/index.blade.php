<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Gym rules</h1>
    </x-slot>

    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3">
            <p class="text-sm text-gray-600">What members agree to. Members read the active rules under <em>Gym rules</em> in their menu.</p>
            @can('create', \App\Models\GymRule::class)
                <a href="{{ route('admin.rules.create') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ Add rule</a>
            @endcan
        </div>

        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Rule</th>
                        <th class="px-4 py-3">Shown to members</th>
                        <th class="px-4 py-3 text-right">Penalties issued</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rules as $rule)
                        <tr class="align-top hover:bg-gray-50">
                            <td class="px-4 py-3 text-gray-500">{{ $rule->sort_order }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-900">{{ $rule->title }}</p>
                                <p class="mt-0.5 whitespace-pre-line text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($rule->body, 160) }}</p>
                            </td>
                            <td class="px-4 py-3">
                                @if ($rule->is_active)
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Yes</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Hidden</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ $rule->penalties_count }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                @can('update', $rule)
                                    <a href="{{ route('admin.rules.edit', $rule) }}" class="text-indigo-600 hover:underline">Edit</a>
                                @endcan
                                @can('delete', $rule)
                                    <form method="POST" action="{{ route('admin.rules.destroy', $rule) }}" class="ms-3 inline" onsubmit="return confirm('Delete this rule? Penalties already issued under it keep its title.')">
                                        @csrf @method('DELETE')
                                        <button class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">No rules yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
