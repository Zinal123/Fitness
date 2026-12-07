<x-guest-layout>
    <div class="space-y-4 text-center">
        <h1 class="text-lg font-semibold text-gray-900">{{ config('app.name') }} is closed for members</h1>
        <p class="whitespace-pre-line text-sm text-gray-700">{{ $message }}</p>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="text-sm text-gray-600 underline hover:text-gray-900">Sign out</button>
        </form>
    </div>
</x-guest-layout>
