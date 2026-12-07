<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name') }} - back soon</title>
        @vite(['resources/css/app.css'])
        @include('partials.pwa-head')
    </head>
    <body class="flex min-h-screen items-center justify-center bg-gray-100 p-6 font-sans antialiased">
        <div class="max-w-md space-y-3 rounded-lg bg-white p-8 text-center shadow-md">
            <h1 class="text-lg font-semibold text-gray-900">{{ config('app.name') }} will be back soon</h1>
            <p class="whitespace-pre-line text-sm text-gray-700">{{ $message }}</p>
            <p class="text-xs text-gray-500">Staff can <a href="{{ route('login') }}" class="underline">sign in</a>.</p>
        </div>
    </body>
</html>
