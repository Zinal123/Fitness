{{-- One day's meals on "My diet", with tick-off for today. Expects: $meals, $removable, and the page's $doneToday, $isToday, $canComplete. --}}
@if ($meals->isNotEmpty())
    <ul class="mt-3 divide-y divide-gray-100 rounded-md border border-gray-100 text-sm">
        @foreach ($meals as $meal)
            @php($done = in_array($meal->id, $doneToday, true))
            <li class="flex flex-wrap items-start justify-between gap-2 px-3 py-2">
                <div class="{{ $isToday && $done ? 'opacity-60' : '' }}">
                    <p class="font-medium text-gray-800">{{ $meal->type_label }} @if ($isToday && $done)<span class="text-xs font-normal text-green-700">&#10003; eaten</span>@endif</p>
                    <p class="text-gray-700">{{ $meal->description }}</p>
                    @if ($meal->nutrition)
                        <p class="text-xs text-gray-500">{{ $meal->nutrition }}</p>
                    @endif
                </div>
                <div class="flex items-center gap-3 whitespace-nowrap text-xs">
                    @if ($isToday && $canComplete)
                        @if ($done)
                            <form method="POST" action="{{ route('my-diet.undo', $meal) }}">@csrf @method('DELETE')<button class="text-gray-500 hover:underline">Undo</button></form>
                        @else
                            <form method="POST" action="{{ route('my-diet.complete', $meal) }}">@csrf<button class="rounded-md bg-green-600 px-3 py-1 font-semibold text-white hover:bg-green-500">I ate this</button></form>
                        @endif
                    @endif
                    @if ($removable)
                        <form method="POST" action="{{ route('my-diet.meals.destroy', $meal) }}" onsubmit="return confirm('Remove this meal?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Remove</button></form>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    @php($kcal = $meals->sum('calories'))
    @if ($kcal > 0)
        <p class="mt-2 text-right text-xs text-gray-500">{{ $kcal }} kcal planned</p>
    @endif
@else
    @if ($removable === false)
        <p class="mt-2 text-sm text-gray-500">Nothing planned for {{ $days[$selected] }}.</p>
    @endif
@endif
