<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Users</h1>
    </x-slot>

    <div class="rounded-lg bg-white shadow-sm">
        {{-- Toolbar --}}
        <div class="flex flex-col gap-4 border-b border-gray-100 p-4 lg:flex-row lg:items-center lg:justify-between">
            <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-1 flex-col gap-3 sm:flex-row">
                <input aria-label="Search name, email or phone" type="search" name="search" value="{{ request('search') }}" placeholder="Search name, email or phone"
                       class="w-full sm:max-w-xs rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">

                <select aria-label="Role" name="role" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected(request('role') === $role)>{{ ucwords(str_replace('-', ' ', $role)) }}</option>
                    @endforeach
                </select>

                <select aria-label="Account status" name="status" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Any status</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                    <option value="deleted" @selected(request('status') === 'deleted')>Deleted</option>
                </select>

                <select aria-label="Membership" name="subscription" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Any membership</option>
                    @foreach (['active' => 'Active', 'frozen' => 'Frozen', 'upcoming' => 'Upcoming', 'expired' => 'Expired', 'none' => 'No membership'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('subscription') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select aria-label="Sign-up approval" name="kyc" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Any approval</option>
                    @foreach (['pending' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('kyc') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <div class="flex gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    @if (request()->hasAny(['search', 'role', 'status', 'subscription', 'kyc']))
                        <a href="{{ route('admin.users.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                    @endif
                </div>
            </form>

            @can('create', \App\Models\User::class)
                <a href="{{ route('admin.users.create') }}" class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">
                    + New user
                </a>
            @endcan
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">User</th>
                        <th class="px-4 py-3">Phone</th>
                        <th class="px-4 py-3">Roles</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Membership</th>
                        <th class="px-4 py-3">Approval</th>
                        <th class="px-4 py-3">Last login</th>
                        <th class="px-4 py-3">Joined</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($users as $user)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $user->avatar_url }}" alt="" class="h-9 w-9 rounded-full object-cover">
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $user->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $user->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $user->phone ?: '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @forelse ($user->roles as $role)
                                        <x-role-badge :name="$role->name" />
                                    @empty
                                        <span class="text-gray-500">—</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @if ($user->trashed())
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Deleted</span>
                                @elseif ($user->is_active)
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Active</span>
                                @else
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Inactive</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($user->hasRole('customer'))
                                    @php($subscription = $user->subscriptionStatus())
                                    @if ($subscription === 'none')
                                        <span class="text-xs text-gray-500">None</span>
                                    @else
                                        <x-membership-status :status="$subscription" />
                                    @endif
                                @else
                                    <span class="text-gray-500">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($user->hasRole('customer'))
                                    <x-kyc-status :status="$user->kyc_status" />
                                @else
                                    <span class="text-gray-500">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-500 whitespace-nowrap" @if ($user->last_login_at) title="{{ $user->last_login_at->format('d M Y H:i') }}" @endif>{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                            <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ $user->created_at->format('d M Y') }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                    @if ($user->trashed())
                                        @can('restore', $user)
                                            <form method="POST" action="{{ route('admin.users.restore', $user) }}">
                                                @csrf @method('PATCH')
                                                <button class="text-green-600 hover:underline">Restore</button>
                                            </form>
                                        @endcan
                                    @else
                                        @can('view', $user)
                                            <a href="{{ route('admin.users.show', $user) }}" class="text-gray-600 hover:underline">View</a>
                                        @endcan
                                        @can('update', $user)
                                            <a href="{{ route('admin.users.edit', $user) }}" class="text-indigo-600 hover:underline">Edit</a>
                                        @endcan
                                        @can('delete', $user)
                                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                                  onsubmit="return confirm('Delete {{ addslashes($user->name) }}? You can restore them later.')">
                                                @csrf @method('DELETE')
                                                <button class="text-red-600 hover:underline">Delete</button>
                                            </form>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-10 text-center text-gray-500">No users found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="border-t border-gray-100 p-4">{{ $users->links() }}</div>
        @endif
    </div>
</x-app-layout>
