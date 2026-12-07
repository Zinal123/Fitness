@props(['outlook'])

{{-- A strip of days coloured by estimated cycle phase. $outlook comes from FitnessProfile::outlook(). --}}
@if (! empty($outlook))
    <div {{ $attributes }}>
        <div class="flex flex-wrap gap-1" role="img" aria-label="Estimated cycle phases for the next {{ count($outlook) }} days">
            @foreach ($outlook as $day)
                <span class="flex h-8 w-8 flex-col items-center justify-center rounded text-[10px] leading-none {{ $day['phase']->color() }} {{ $loop->first ? 'ring-2 ring-gray-700' : '' }}"
                      title="{{ $day['date']->format('D d M') }} · {{ $day['phase']->label() }} (cycle day {{ $day['day'] }})">
                    <span class="font-semibold">{{ $day['date']->format('j') }}</span>
                    <span class="opacity-70">{{ $day['date']->format('D') }}</span>
                </span>
            @endforeach
        </div>
        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">
            @foreach (\App\Enums\CyclePhase::cases() as $phase)
                <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full {{ $phase->dot() }}"></span>{{ $phase->label() }}</span>
            @endforeach
            <span class="text-gray-500">Outlined = today</span>
        </div>
    </div>
@endif
