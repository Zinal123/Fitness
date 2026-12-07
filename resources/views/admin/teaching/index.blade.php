<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My classes</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-4">
        @forelse ($classes as $class)
            @php($next = $class->sessions->first())
            <a href="{{ route('admin.teaching.show', $class) }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white p-5 shadow-sm hover:bg-gray-50">
                <div>
                    <p class="font-semibold text-gray-900">
                        {{ $class->name }}
                        @unless ($class->is_active)
                            <span class="ms-2 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactive</span>
                        @endunless
                    </p>
                    <p class="mt-1 text-xs text-gray-500">{{ $class->duration_minutes }} min · {{ $class->capacity }} places</p>
                </div>
                <div class="text-sm text-gray-600">
                    @if ($next)
                        Next: <span class="font-medium text-gray-900">{{ $next->starts_at->format('D, d M · H:i') }}</span>
                        <span class="text-gray-500">({{ $class->upcoming_count }} coming up)</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">No sessions coming up</span>
                    @endif
                </div>
            </a>
        @empty
            <p class="rounded-lg bg-white p-10 text-center text-gray-500 shadow-sm">No class is assigned to you yet. Ask an admin to make you the trainer of a class.</p>
        @endforelse
    </div>
</x-app-layout>
