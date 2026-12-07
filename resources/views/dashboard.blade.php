<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Dashboard</h1>
    </x-slot>

    <div class="space-y-6">
        <div class="rounded-lg bg-gradient-to-r from-indigo-600 to-purple-600 p-6 text-white shadow">
            <h2 class="text-2xl font-bold">Welcome back, {{ auth()->user()->name }}!</h2>
            <p class="mt-1 text-indigo-100">
                @if ($stats)
                    Here is how {{ config('app.name') }} is doing today.
                @elseif ($trainerPanel)
                    Here is how your clients are doing today.
                @else
                    Ready for your next workout? Keep your profile up to date so the team can reach you.
                @endif
            </p>
        </div>

        @if ($trainerPanel)
            @include('partials.trainer-dashboard')
        @endif

        @if ($todaysWorkout !== null)
            <div class="rounded-lg bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-800">
                        Today's workout · {{ now()->format('l') }}
                        @if ($todaysWorkout->isNotEmpty())
                            <span class="ms-2 text-sm font-normal {{ $todayDone === $todaysWorkout->count() ? 'text-green-600' : 'text-gray-500' }}">{{ $todayDone }}/{{ $todaysWorkout->count() }} done</span>
                        @endif
                    </h3>
                    <a href="{{ route('my-schedule') }}" class="text-sm text-indigo-600 hover:underline">{{ $todaysWorkout->isNotEmpty() ? 'Open & tick off' : 'Full week' }}</a>
                </div>
                <ul class="divide-y divide-gray-100">
                    @forelse ($todaysWorkout as $item)
                        <li class="flex items-center justify-between gap-4 px-5 py-3">
                            <span class="font-medium text-gray-900"><span class="me-2 text-gray-500">{{ $loop->iteration }}.</span>{{ $item->exercise->name }}</span>
                            <span class="text-sm text-gray-600">{{ $item->prescription }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-sm text-gray-500">Nothing scheduled today. Enjoy your rest day!</li>
                    @endforelse
                </ul>
            </div>
        @endif

        @if ($showMembershipCard)
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-semibold text-gray-800">My membership</h3>
                    <a href="{{ route('my-membership') }}" class="text-sm text-indigo-600 hover:underline">Details</a>
                </div>
                @if ($membership)
                    @php($status = $membership->status)
                    <p class="mt-3 flex flex-wrap items-center gap-2 text-sm text-gray-700">
                        <span class="font-medium text-gray-900">{{ $membership->plan->name }}</span>
                        <x-membership-status :status="$status" />
                        @if ($status === 'active')
                            <span class="{{ $membership->days_left <= 7 ? 'font-medium text-amber-600' : 'text-gray-500' }}">
                                {{ $membership->days_left }} {{ str('day')->plural($membership->days_left) }} left (until {{ $membership->ends_on->format('d M Y') }})
                            </span>
                        @elseif ($status === 'upcoming')
                            <span class="text-gray-500">starts {{ $membership->starts_on->format('d M Y') }}</span>
                        @elseif ($status === 'expired')
                            <span class="text-gray-500">ended {{ $membership->ends_on->format('d M Y') }}. Visit the front desk to renew.</span>
                        @endif
                    </p>
                @else
                    <p class="mt-3 text-sm text-gray-500">You don't have a membership yet. Ask at the front desk to get started.</p>
                @endif
            </div>
        @endif

        @if ($showAttendanceCard)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white p-5 shadow-sm">
                <div>
                    <h3 class="font-semibold text-gray-800">Today at the gym</h3>
                    <p class="mt-1 text-sm {{ $attendanceToday ? 'text-green-700' : 'text-gray-500' }}">
                        @if ($attendanceToday)
                            Checked in at {{ $attendanceToday->checked_in_at->format('H:i') }}.
                        @else
                            You haven't checked in yet.
                        @endif
                    </p>
                </div>
                <a href="{{ route('my-attendance') }}" class="text-sm text-indigo-600 hover:underline">My attendance</a>
            </div>
        @endif

        @if ($progressCard)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-lg bg-white p-5 shadow-sm">
                <div>
                    <h3 class="font-semibold text-gray-800">My progress</h3>
                    @if ($progressCard['latest'])
                        <p class="mt-1 text-sm text-gray-700">
                            <span class="text-2xl font-bold text-gray-900">{{ rtrim(rtrim(number_format($progressCard['latest']->weight_kg, 1), '0'), '.') }} kg</span>
                            <span class="text-gray-500">on {{ $progressCard['latest']->measured_on->format('d M') }}</span>
                            @if ($progressCard['change'] !== null)
                                <span class="ms-2 text-gray-600">{{ $progressCard['change'] > 0 ? '▲ +' : ($progressCard['change'] < 0 ? '▼ ' : '■ ') }}{{ rtrim(rtrim(number_format($progressCard['change'], 1), '0'), '.') }} kg since you started</span>
                            @endif
                        </p>
                    @else
                        <p class="mt-1 text-sm text-gray-500">Log your weight to start tracking your progress.</p>
                    @endif
                </div>
                <div class="flex items-center gap-4">
                    @if (count($progressCard['spark']) > 0)
                        <x-sparkline :values="$progressCard['spark']" label="Weight trend" />
                    @endif
                    <a href="{{ route('my-progress') }}" class="text-sm text-indigo-600 hover:underline">{{ $progressCard['latest'] ? 'Open' : 'Log now' }}</a>
                </div>
            </div>
        @endif

        @if ($attendanceStaff)
            <div class="grid gap-4 sm:grid-cols-2">
                <a href="{{ route('admin.attendance.index') }}" class="rounded-lg bg-white p-5 shadow-sm hover:bg-gray-50">
                    <p class="text-sm text-gray-500">Inside the gym now</p>
                    <p class="mt-1 text-3xl font-bold text-green-600">{{ $attendanceStaff['inside'] }}</p>
                </a>
                <a href="{{ route('admin.attendance.index') }}" class="rounded-lg bg-white p-5 shadow-sm hover:bg-gray-50">
                    <p class="text-sm text-gray-500">Visits today</p>
                    <p class="mt-1 text-3xl font-bold text-gray-900">{{ $attendanceStaff['today'] }}</p>
                </a>
            </div>
        @endif

        @if ($membershipStats)
            <div class="grid gap-4 sm:grid-cols-3">
                <a href="{{ route('admin.memberships.index', ['status' => 'active']) }}" class="rounded-lg bg-white p-5 shadow-sm hover:bg-gray-50">
                    <p class="text-sm text-gray-500">Active memberships</p>
                    <p class="mt-1 text-3xl font-bold text-green-600">{{ $membershipStats['active'] }}</p>
                </a>
                <a href="{{ route('admin.memberships.index', ['status' => 'expiring']) }}" class="rounded-lg bg-white p-5 shadow-sm hover:bg-gray-50">
                    <p class="text-sm text-gray-500">Expiring in 7 days</p>
                    <p class="mt-1 text-3xl font-bold text-amber-600">{{ $membershipStats['expiring'] }}</p>
                </a>
                @if ($membershipStats['collected'] !== null)
                    <div class="rounded-lg bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-500">Collected this month</p>
                        <p class="mt-1 text-3xl font-bold text-indigo-600">{{ \App\Support\Money::format($membershipStats['collected']) }}</p>
                    </div>
                @endif
            </div>
        @endif

        @if ($stats)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                    ['Total users', $stats['total'], 'text-gray-900'],
                    ['Active', $stats['active'], 'text-green-600'],
                    ['Inactive', $stats['inactive'], 'text-red-600'],
                    ['Joined this month', $stats['new_this_month'], 'text-indigo-600'],
                ] as [$label, $value, $color])
                    <div class="rounded-lg bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-500">{{ $label }}</p>
                        <p class="mt-1 text-3xl font-bold {{ $color }}">{{ $value }}</p>
                    </div>
                @endforeach
            </div>

            <div class="rounded-lg bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-800">Newest members</h3>
                    <a href="{{ route('admin.users.index') }}" class="text-sm text-indigo-600 hover:underline">View all</a>
                </div>
                <ul class="divide-y divide-gray-100">
                    @forelse ($recentUsers as $u)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <img src="{{ $u->avatar_url }}" alt="" class="h-9 w-9 rounded-full object-cover">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-gray-900">{{ $u->name }}</p>
                                <p class="truncate text-xs text-gray-500">{{ $u->email }}</p>
                            </div>
                            <span class="text-xs text-gray-500">{{ $u->created_at->diffForHumans() }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-sm text-gray-500">No users yet.</li>
                    @endforelse
                </ul>
            </div>
        @else
            <div class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-800">Your account</h3>
                <dl class="mt-4 grid gap-4 sm:grid-cols-3 text-sm">
                    <div><dt class="text-gray-500">Email</dt><dd class="font-medium text-gray-900">{{ auth()->user()->email }}</dd></div>
                    <div><dt class="text-gray-500">Phone</dt><dd class="font-medium text-gray-900">{{ auth()->user()->phone ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Member since</dt><dd class="font-medium text-gray-900">{{ auth()->user()->created_at->format('d M Y') }}</dd></div>
                </dl>
                <a href="{{ route('profile.edit') }}" class="mt-5 inline-block text-sm font-medium text-indigo-600 hover:underline">Edit my profile &rarr;</a>
            </div>
        @endif
    </div>
</x-app-layout>
