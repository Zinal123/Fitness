{{-- Shared by create and edit. Expects: $user (User|null), $roles, $action, $method --}}
@php
    $editing = isset($user) && $user->exists;
    $isSelf = $editing && $user->is(auth()->user());
    $selectedRoles = old('roles', $editing ? $user->roles->pluck('id')->all() : []);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="space-y-6">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Left: profile --}}
        <div class="space-y-6 rounded-lg bg-white p-6 shadow-sm lg:col-span-2">
            <h2 class="font-semibold text-gray-800">Profile</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="name" value="Full name" />
                    <input id="name" name="name" type="text" value="{{ old('name', $user->name ?? '') }}" required class="{{ $input }}">
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="email" value="Email" />
                    <input id="email" name="email" type="email" value="{{ old('email', $user->email ?? '') }}" required class="{{ $input }}">
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="phone" value="Phone" />
                    <input id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone ?? '') }}" class="{{ $input }}">
                    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="gender" value="Gender" />
                    <select id="gender" name="gender" class="{{ $input }}">
                        <option value="">—</option>
                        @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('gender', $user->gender ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('gender')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="date_of_birth" value="Date of birth" />
                    <input id="date_of_birth" name="date_of_birth" type="date" max="{{ now()->subDay()->toDateString() }}"
                           value="{{ old('date_of_birth', optional($user->date_of_birth ?? null)->toDateString()) }}" class="{{ $input }}">
                    <x-input-error :messages="$errors->get('date_of_birth')" class="mt-2" />
                </div>
            </div>

            <div>
                <x-input-label for="address" value="Address" />
                <textarea id="address" name="address" rows="3" class="{{ $input }}">{{ old('address', $user->address ?? '') }}</textarea>
                <x-input-error :messages="$errors->get('address')" class="mt-2" />
            </div>

            <hr class="border-gray-100">
            <h2 class="font-semibold text-gray-800">Password</h2>
            @if ($editing)
                <p class="-mt-4 text-sm text-gray-500">Leave blank to keep the current password.</p>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="password" value="Password" />
                    <input id="password" name="password" type="password" autocomplete="new-password" @required(! $editing) class="{{ $input }}">
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="password_confirmation" value="Confirm password" />
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" @required(! $editing) class="{{ $input }}">
                </div>
            </div>
        </div>

        {{-- Right: access + avatar --}}
        <div class="space-y-6">
            <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">Access</h2>

                <div>
                    <p class="text-sm font-medium text-gray-700">Roles</p>
                    <div class="mt-2 space-y-2">
                        @foreach ($roles as $role)
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="roles[]" value="{{ $role->id }}"
                                       @checked(in_array($role->id, $selectedRoles)) @disabled($isSelf)
                                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <x-role-badge :name="$role->name" />
                            </label>
                        @endforeach
                    </div>
                    @if ($isSelf)
                        <p class="mt-2 text-xs text-gray-500">You cannot change your own roles.</p>
                    @endif
                    <x-input-error :messages="$errors->get('roles')" class="mt-2" />
                    <x-input-error :messages="$errors->get('roles.*')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="trainer_id" value="Assigned trainer" />
                    <select id="trainer_id" name="trainer_id" class="{{ $input }}">
                        <option value="">Not assigned</option>
                        @foreach ($trainers as $trainer)
                            <option value="{{ $trainer->id }}" @selected((int) old('trainer_id', $user->trainer_id ?? 0) === $trainer->id)>{{ $trainer->name }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-500">For customers: this trainer sees and plans for them. Ignored for staff.</p>
                    <x-input-error :messages="$errors->get('trainer_id')" class="mt-2" />
                </div>

                <div>
                    <p class="text-sm font-medium text-gray-700">Status</p>
                    <input type="hidden" name="is_active" value="0" @disabled($isSelf)>
                    <label class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active ?? true)) @disabled($isSelf)
                               class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Active (can sign in)
                    </label>
                    @if ($isSelf)
                        <p class="mt-2 text-xs text-gray-500">You cannot deactivate yourself.</p>
                    @endif
                    <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
                </div>
            </div>

            <div class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">Photo</h2>
                @if ($editing)
                    <img src="{{ $user->avatar_url }}" alt="" class="h-20 w-20 rounded-full object-cover">
                @endif
                <input aria-label="Profile picture" type="file" name="avatar" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-indigo-700 hover:file:bg-indigo-100">
                <p class="text-xs text-gray-500">JPG, PNG or WebP, max 2 MB.</p>
                <x-input-error :messages="$errors->get('avatar')" />
                @if ($editing && $user->avatar)
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="remove_avatar" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Remove current photo
                    </label>
                @endif
            </div>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Create user' }}</x-primary-button>
        <a href="{{ route('admin.users.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
