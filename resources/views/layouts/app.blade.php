<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.pwa-head')
    </head>
    <body class="font-sans antialiased bg-gray-100">
        {{-- Keyboard users can jump past the menu: the link appears when it gets focus. --}}
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[60] focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-indigo-700 focus:shadow-lg">Skip to content</a>
        @include('partials.emergency-notice')
        <div x-data="{ sidebar: false }" @keydown.escape.window="sidebar = false" class="min-h-screen lg:flex">
            {{-- Mobile backdrop --}}
            <div x-show="sidebar" x-transition.opacity @click="sidebar = false" class="fixed inset-0 z-30 bg-gray-900/50 lg:hidden" style="display: none"></div>

            @include('layouts.sidebar')

            <div class="flex-1 min-w-0 flex flex-col">
                {{-- Top bar --}}
                <header class="sticky top-0 z-20 bg-white border-b border-gray-200">
                    <div class="flex items-center justify-between h-16 px-4 sm:px-6 lg:px-8">
                        <div class="flex items-center gap-3 min-w-0">
                            <button @click="sidebar = true; $nextTick(() => document.getElementById('sidebar-close')?.focus())" :aria-expanded="sidebar.toString()" aria-controls="sidebar" class="lg:hidden p-2 -ms-2 rounded-md text-gray-500 hover:bg-gray-100" aria-label="Open menu">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                            </button>
                            <div class="truncate">
                                @isset($header)
                                    {{ $header }}
                                @endisset
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                        {{-- A bell in the top bar, so a new notice is seen on a phone too, where the menu is closed. --}}
                        @if (Auth::user()->hasRole('customer') && Auth::user()->can('my_notices.view'))
                            @php($bell = \App\Models\MemberNotice::where('user_id', Auth::id())->unread()->count())
                            <a href="{{ route('my-notices') }}" class="relative rounded-md p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-900" aria-label="Notifications{{ $bell ? ', '.$bell.' new' : '' }}">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                                @if ($bell > 0)
                                    <span class="absolute right-0 top-0 min-w-[1.1rem] rounded-full bg-red-600 px-1 text-center text-[10px] font-bold leading-[1.1rem] text-white" aria-hidden="true">{{ $bell > 99 ? '99+' : $bell }}</span>
                                @endif
                            </a>
                        @endif

                        <x-dropdown align="right" width="48">
                            <x-slot name="trigger">
                                <button type="button" aria-label="Account menu" aria-haspopup="true" :aria-expanded="open.toString()" class="flex items-center gap-2 rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                    <img src="{{ Auth::user()->avatar_url }}" alt="" class="h-8 w-8 rounded-full object-cover">
                                    <span class="hidden sm:block">{{ Auth::user()->name }}</span>
                                    <svg class="fill-current h-4 w-4" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                <x-dropdown-link :href="route('profile.edit')">{{ __('Profile') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('home')">{{ __('Visit website') }}</x-dropdown-link>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                        {{ __('Log Out') }}
                                    </x-dropdown-link>
                                </form>
                            </x-slot>
                        </x-dropdown>
                        </div>
                    </div>
                </header>

                {{-- Page content --}}
                <main id="main" tabindex="-1" class="flex-1 p-4 focus:outline-none sm:p-6 lg:p-8">
                    @if (session('success'))
                        <div x-data="{ show: true }" x-show="show" class="mb-6 flex items-start justify-between gap-4 rounded-md bg-green-50 border border-green-200 p-4 text-sm text-green-800" role="status">
                            <span>{{ session('success') }}</span>
                            <button @click="show = false" class="text-green-700 hover:text-green-900" aria-label="Dismiss">&times;</button>
                        </div>
                    @endif
                    @if (session('warning'))
                        <div x-data="{ show: true }" x-show="show" class="mb-6 flex items-start justify-between gap-4 rounded-md bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900" role="alert">
                            <span>{{ session('warning') }}</span>
                            <button @click="show = false" class="text-amber-700 hover:text-amber-900" aria-label="Dismiss">&times;</button>
                        </div>
                    @endif
                    @if (session('error'))
                        <div x-data="{ show: true }" x-show="show" class="mb-6 flex items-start justify-between gap-4 rounded-md bg-red-50 border border-red-200 p-4 text-sm text-red-800" role="alert">
                            <span>{{ session('error') }}</span>
                            <button @click="show = false" class="text-red-700 hover:text-red-900" aria-label="Dismiss">&times;</button>
                        </div>
                    @endif

                    {{ $slot }}
                </main>
            </div>
        </div>

        {{-- At a gym that ends a visit outside its boundary, a checked-in member's page keeps reporting where they are. --}}
        @auth
            @if (Auth::user()->can('my_location.report') && app(\App\Services\GeoFence::class)->watching(Auth::user()))
                @include('partials.geo-heartbeat')
            @endif
        @endauth
    </body>
</html>
