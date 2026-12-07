@php($fmt = fn ($f, $v) => \App\Services\ProgressReport::format($f, $v))

@if ($measurements !== null)
    <section class="rounded-lg bg-white shadow-sm">
        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
            <h2 class="font-semibold text-gray-800">Weight and measurements <span class="text-sm font-normal text-gray-500">(logged by {{ $user->name }})</span></h2>
            @can('client_progress.view')
                @if ($user->hasRole('customer') && auth()->user()->canManageClient($user))
                    <a href="{{ route('admin.schedules.progress', $user) }}" class="text-sm text-indigo-600 hover:underline">Charts and full history</a>
                @endif
            @endcan
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Date</th>
                        @foreach (\App\Models\BodyMeasurement::FIELDS as $meta)
                            <th class="px-4 py-2 whitespace-nowrap">{{ $meta['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($measurements as $entry)
                        <tr>
                            <td class="px-4 py-2 whitespace-nowrap font-medium text-gray-900">{{ $entry->measured_on->format('d M Y') }}</td>
                            @foreach (\App\Models\BodyMeasurement::FIELDS as $field => $meta)
                                <td class="px-4 py-2 whitespace-nowrap tabular-nums text-gray-700">{{ $fmt($field, $entry->{$field}) }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count(\App\Models\BodyMeasurement::FIELDS) + 1 }}" class="px-4 py-8 text-center text-gray-500">Nothing logged yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endif

@if ($visits !== null)
    <section class="rounded-lg bg-white shadow-sm">
        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
            <h2 class="font-semibold text-gray-800">Gym visits <span class="text-sm font-normal text-gray-500">(last 10, checked in at the front desk)</span></h2>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse ($visits as $visit)
                <li class="flex items-baseline justify-between gap-4 px-5 py-2">
                    <span class="font-medium text-gray-900">{{ $visit->checked_in_at->format('D, d M Y, h:i A') }}</span>
                    <span class="text-gray-600">
                        @if ($visit->is_inside) Inside now
                        @elseif ($visit->forgot_checkout) No check-out
                        @else {{ $visit->duration_label }}
                        @endif
                        @if ($visit->was_override) <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800">override</span> @endif
                    </span>
                </li>
            @empty
                <li class="px-5 py-8 text-center text-gray-500">No visits yet.</li>
            @endforelse
        </ul>
    </section>
@endif
