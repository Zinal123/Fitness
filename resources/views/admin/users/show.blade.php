<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">{{ $user->name }}</h1>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-lg bg-white p-6 shadow-sm text-center">
            <img src="{{ $user->avatar_url }}" alt="" class="mx-auto h-28 w-28 rounded-full object-cover">
            <h2 class="mt-4 text-lg font-semibold text-gray-900">{{ $user->name }}</h2>
            <p class="text-sm text-gray-500">{{ $user->email }}</p>
            <div class="mt-3 flex flex-wrap justify-center gap-1">
                @foreach ($user->roles as $role)
                    <x-role-badge :name="$role->name" />
                @endforeach
            </div>
            <p class="mt-3">
                @if ($user->is_active)
                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Active</span>
                @else
                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Inactive</span>
                @endif
            </p>

            <p class="mt-3 text-xs text-gray-500">
                Two-step login:
                @if ($user->hasTwoFactorEnabled())
                    <span class="font-medium text-green-700">on</span>
                @else
                    <span class="font-medium text-gray-700">off</span>
                @endif
            </p>
            @can('update', $user)
                @if ($user->hasTwoFactorEnabled())
                    <form method="POST" action="{{ route('admin.users.two-factor.reset', $user) }}" class="mt-2"
                          onsubmit="return confirm('Remove two-step login for {{ addslashes($user->name) }}? Use this only if they lost their phone and recovery codes.')">
                        @csrf @method('DELETE')
                        <button class="text-xs text-red-600 hover:underline">Reset their two-step login</button>
                    </form>
                @endif
            @endcan

            @can('block', $user)
                <div class="mt-4 flex flex-col items-center gap-2 border-t border-gray-100 pt-4">
                    <p class="text-xs text-gray-500">
                        Last sign-out of all devices:
                        <span class="font-medium text-gray-700">{{ $user->sessions_revoked_at?->diffForHumans() ?? 'never' }}</span>
                    </p>
                    <div class="flex gap-4 text-xs">
                        <form method="POST" action="{{ route('admin.users.force-logout', $user) }}"
                              onsubmit="return confirm('Sign {{ addslashes($user->name) }} out of every device? They can sign in again.')">
                            @csrf
                            <button class="text-amber-700 hover:underline">Sign out of all devices</button>
                        </form>
                        @if ($user->is_active)
                            <form method="POST" action="{{ route('admin.users.block', $user) }}"
                                  onsubmit="return confirm('Block {{ addslashes($user->name) }}? They are signed out everywhere and cannot sign in until you unblock them.')">
                                @csrf @method('PATCH')
                                <button class="text-red-600 hover:underline">Block account</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.users.unblock', $user) }}">
                                @csrf @method('PATCH')
                                <button class="text-green-700 hover:underline">Unblock account</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endcan

            <div class="mt-6 flex justify-center gap-3">
                @can('update', $user)
                    <a href="{{ route('admin.users.edit', $user) }}" class="rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">Edit</a>
                @endcan
                <a href="{{ route('admin.users.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Back</a>
            </div>
        </div>

        <div class="space-y-6 lg:col-span-2">
            @if (count($tabs) > 1)
                <nav class="flex flex-wrap gap-2" aria-label="Sections of this profile">
                    @foreach ($tabs as $key => $label)
                        <a href="{{ route('admin.users.show', [$user, 'tab' => $key]) }}"
                           @if ($key === $tab) aria-current="page" @endif
                           class="rounded-full px-3 py-1 text-sm {{ $key === $tab ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">{{ $label }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($tab === 'workout')
                @include('admin.users.tabs.workout')
            @elseif ($tab === 'diet')
                @include('admin.users.tabs.diet')
            @elseif ($tab === 'penalties')
                @include('admin.users.tabs.penalties')
            @elseif ($tab === 'biometrics')
                @include('admin.users.tabs.biometrics')
            @else
            @if ($user->hasRole('customer') && ($user->kyc_status !== 'approved' || $user->kyc_reviewed_at || $user->kycDetail))
                @include('admin.users.kyc-panel')
            @endif

            <div class="rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">Details</h2>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Phone</dt><dd class="font-medium text-gray-900">{{ $user->phone ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Gender</dt><dd class="font-medium text-gray-900">{{ $user->gender ? ucfirst($user->gender) : '—' }}</dd></div>
                    <div><dt class="text-gray-500">Date of birth</dt><dd class="font-medium text-gray-900">{{ $user->date_of_birth?->format('d M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Member since</dt><dd class="font-medium text-gray-900">{{ $user->created_at->format('d M Y') }}</dd></div>
                    @if ($user->hasRole('customer'))
                        <div><dt class="text-gray-500">Trainer</dt><dd class="font-medium text-gray-900">{{ $user->trainer?->name ?? 'Not assigned' }}</dd></div>
                    @endif
                    <div><dt class="text-gray-500">Last login</dt><dd class="font-medium text-gray-900">{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Address</dt><dd class="font-medium text-gray-900 whitespace-pre-line">{{ $user->address ?: '—' }}</dd></div>
                </dl>
            </div>

            <div class="rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">Effective permissions</h2>
                @php($permissions = $user->getAllPermissions()->pluck('name')->sort()->values())
                @if ($user->isSuperAdmin())
                    <p class="mt-3 text-sm text-gray-600">Super admins have unrestricted access to every module.</p>
                @elseif ($permissions->isEmpty())
                    <p class="mt-3 text-sm text-gray-500">No permissions. This user can only use their own dashboard and profile.</p>
                @else
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($permissions as $permission)
                            <span class="rounded-md bg-gray-100 px-2 py-1 font-mono text-xs text-gray-700">{{ $permission }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
            @endif
        </div>
    </div>
</x-app-layout>
