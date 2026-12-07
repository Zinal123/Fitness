<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name') }} — Train. Transform. Thrive.</title>
        <meta name="description" content="Modern gym with expert trainers, flexible memberships and classes for every level.">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.pwa-head')
    </head>
    <body class="font-sans antialiased bg-gray-950 text-gray-200">
        {{-- Header --}}
        <header x-data="{ open: false }" class="sticky top-0 z-50 border-b border-white/10 bg-gray-950/80 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="flex items-center gap-2 text-lg font-extrabold text-white">
                    <svg class="h-7 w-7 text-indigo-400" viewBox="0 0 24 24" fill="currentColor"><path d="M20.57 14.86 22 13.43 20.57 12 17 15.57 8.43 7 12 3.43 10.57 2 9.14 3.43 7.71 2 5.57 4.14 4.14 2.71 2.71 4.14l1.43 1.43L2 7.71l1.43 1.43L2 10.57 3.43 12 7 8.43 15.57 17 12 20.57 13.43 22l1.43-1.43L16.29 22l2.14-2.14 1.43 1.43 1.43-1.43-1.43-1.43L22 16.29z"/></svg>
                    {{ config('app.name') }}
                </a>

                <nav class="hidden items-center gap-8 text-sm font-medium text-gray-300 md:flex">
                    <a href="#programs" class="hover:text-white">Programs</a>
                    <a href="#why-us" class="hover:text-white">Why us</a>
                    <a href="#pricing" class="hover:text-white">Pricing</a>
                    <a href="#contact" class="hover:text-white">Contact</a>
                </nav>

                <div class="hidden items-center gap-3 md:flex">
                    @auth
                        <a href="{{ route('dashboard') }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="text-sm font-medium text-gray-300 hover:text-white">Log in</a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Join now</a>
                        @endif
                    @endauth
                </div>

                <button @click="open = ! open" class="md:hidden p-2 text-gray-300" aria-label="Toggle menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>

            <div x-show="open" x-transition style="display: none" class="border-t border-white/10 px-4 py-3 text-sm md:hidden">
                <div class="flex flex-col gap-3">
                    <a @click="open = false" href="#programs">Programs</a>
                    <a @click="open = false" href="#why-us">Why us</a>
                    <a @click="open = false" href="#pricing">Pricing</a>
                    <a @click="open = false" href="#contact">Contact</a>
                    @auth
                        <a href="{{ route('dashboard') }}" class="font-semibold text-indigo-400">Dashboard</a>
                    @else
                        <a href="{{ route('login') }}">Log in</a>
                        <a href="{{ route('register') }}" class="font-semibold text-indigo-400">Join now</a>
                    @endauth
                </div>
            </div>
        </header>

        {{-- Hero --}}
        <section class="relative overflow-hidden">
            <div class="absolute inset-0 bg-gradient-to-br from-indigo-900/60 via-gray-950 to-purple-900/40"></div>
            <div class="relative mx-auto max-w-7xl px-4 py-24 sm:px-6 sm:py-32 lg:px-8">
                <p class="text-sm font-semibold uppercase tracking-widest text-indigo-400">Your gym. Your goals.</p>
                <h1 class="mt-4 max-w-3xl text-4xl font-extrabold tracking-tight text-white sm:text-6xl">
                    Train harder. Recover smarter. <span class="text-indigo-400">Become unstoppable.</span>
                </h1>
                <p class="mt-6 max-w-2xl text-lg text-gray-300">
                    Certified trainers, premium equipment and a community that keeps you showing up.
                    Start with a free day pass and see the difference.
                </p>
                <div class="mt-10 flex flex-wrap gap-4">
                    <a href="{{ route('register') }}" class="rounded-md bg-indigo-600 px-6 py-3 font-semibold text-white shadow hover:bg-indigo-500">Start free trial</a>
                    <a href="#programs" class="rounded-md border border-white/20 px-6 py-3 font-semibold text-white hover:bg-white/10">Explore programs</a>
                </div>

                <dl class="mt-16 grid max-w-3xl grid-cols-2 gap-8 sm:grid-cols-4">
                    @foreach ([['2,500+', 'Members'], ['40+', 'Weekly classes'], ['25', 'Expert trainers'], ['24/7', 'Access']] as [$value, $label])
                        <div>
                            <dt class="text-3xl font-extrabold text-white">{{ $value }}</dt>
                            <dd class="text-sm text-gray-400">{{ $label }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        {{-- Programs --}}
        <section id="programs" class="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
            <h2 class="text-3xl font-bold text-white">Programs for every goal</h2>
            <p class="mt-2 max-w-2xl text-gray-400">Whether you are lifting your first barbell or training for a competition, there is a class for you.</p>

            <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['Strength Training', 'Build muscle and power with coached barbell and machine programs.'],
                    ['HIIT & Cardio', 'High-intensity circuits that torch calories in 30 minutes.'],
                    ['Yoga & Mobility', 'Improve flexibility, posture and recovery with guided sessions.'],
                    ['Personal Training', 'One-to-one coaching built around your body and schedule.'],
                ] as [$title, $text])
                    <div class="rounded-xl border border-white/10 bg-white/5 p-6 transition hover:border-indigo-500/50 hover:bg-white/10">
                        <div class="mb-4 flex h-11 w-11 items-center justify-center rounded-lg bg-indigo-600/20 text-indigo-400">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        </div>
                        <h3 class="font-semibold text-white">{{ $title }}</h3>
                        <p class="mt-2 text-sm text-gray-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Why us --}}
        <section id="why-us" class="border-y border-white/10 bg-white/[0.03]">
            <div class="mx-auto grid max-w-7xl gap-10 px-4 py-20 sm:px-6 lg:grid-cols-3 lg:px-8">
                @foreach ([
                    ['Expert coaching', 'Every trainer is certified and committed to your progress, not just your reps.'],
                    ['Premium equipment', 'Commercial-grade machines, free weights and recovery zones, always maintained.'],
                    ['Flexible memberships', 'Pause, upgrade or cancel online. No lock-ins, no surprises.'],
                ] as [$title, $text])
                    <div>
                        <h3 class="text-lg font-semibold text-white">{{ $title }}</h3>
                        <p class="mt-2 text-gray-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Pricing --}}
        <section id="pricing" class="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
            <h2 class="text-3xl font-bold text-white">Simple pricing</h2>
            <p class="mt-2 text-gray-400">Pick a plan that fits your routine. Upgrade anytime.</p>

            <div class="mt-10 grid gap-6 sm:grid-cols-2 {{ $plans->count() >= 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3' }}">
                @forelse ($plans as $plan)
                    <div class="flex flex-col rounded-xl border p-8 {{ $plan->is_featured ? 'border-indigo-500 bg-indigo-600/10' : 'border-white/10 bg-white/5' }}">
                        <h3 class="font-semibold text-white">
                            {{ $plan->name }}
                            @if ($plan->is_featured)
                                <span class="ms-1 rounded-full bg-indigo-500 px-2 py-0.5 text-xs font-medium text-white">Popular</span>
                            @endif
                        </h3>
                        <p class="mt-4"><span class="text-4xl font-extrabold text-white">{{ $plan->formatted_price }}</span><span class="text-gray-400"> / {{ $plan->duration_label }}</span></p>
                        @if ($plan->description)
                            <p class="mt-2 text-sm text-gray-400">{{ $plan->description }}</p>
                        @endif
                        <ul class="mt-6 flex-1 space-y-3 text-sm text-gray-300">
                            @foreach ($plan->feature_list as $feature)
                                <li class="flex gap-2"><span class="text-indigo-400">&#10003;</span> {{ $feature }}</li>
                            @endforeach
                        </ul>
                        <a href="{{ route('register') }}" class="mt-8 block rounded-md px-4 py-2.5 text-center text-sm font-semibold {{ $plan->is_featured ? 'bg-indigo-600 text-white hover:bg-indigo-500' : 'border border-white/20 text-white hover:bg-white/10' }}">Join with {{ $plan->name }}</a>
                    </div>
                @empty
                    <p class="text-gray-400 sm:col-span-2 lg:col-span-3">Membership plans are coming soon. Sign up and we will reach out with the latest offers.</p>
                @endforelse
            </div>
        </section>

        {{-- Contact / footer --}}
        <footer id="contact" class="border-t border-white/10">
            <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-12 sm:px-6 md:flex-row md:items-center md:justify-between lg:px-8">
                <div>
                    <p class="font-bold text-white">{{ config('app.name') }}</p>
                    <p class="mt-1 text-sm text-gray-400">Open daily · Questions? Visit the front desk or sign up and we will reach out.</p>
                </div>
                <p class="text-sm text-gray-500">&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
            </div>
        </footer>
    </body>
</html>
