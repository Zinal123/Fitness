{{--
    One side of the body drawing. Needs $side ('front' or 'back'), $options (shown muscle groups: key => name) and $selected.
    Only the gym's built-in groups that have a place on a body are drawn; every group is also in the list next to it.
    A group the gym has hidden stays grey and cannot be tapped.
--}}
@php
    $areas = $side === 'front' ? [
        'shoulders' => ['<ellipse cx="62" cy="88" rx="18" ry="13"/>', '<ellipse cx="138" cy="88" rx="18" ry="13"/>'],
        'chest' => ['<path d="M80 78H99V114Q86 121 76 108V90Z"/>', '<path d="M120 78H101V114Q114 121 124 108V90Z"/>'],
        'core' => ['<rect x="79" y="119" width="42" height="62" rx="9"/>'],
        'arms' => ['<rect x="38" y="103" width="18" height="94" rx="9" transform="rotate(6 47 150)"/>', '<rect x="144" y="103" width="18" height="94" rx="9" transform="rotate(-6 153 150)"/>'],
        'legs' => ['<rect x="75" y="205" width="23" height="146" rx="11"/>', '<rect x="102" y="205" width="23" height="146" rx="11"/>'],
    ] : [
        'shoulders' => ['<ellipse cx="62" cy="88" rx="18" ry="13"/>', '<ellipse cx="138" cy="88" rx="18" ry="13"/>'],
        'back' => ['<path d="M80 76H120L126 100L117 172H83L74 100Z"/>'],
        'arms' => ['<rect x="38" y="103" width="18" height="94" rx="9" transform="rotate(6 47 150)"/>', '<rect x="144" y="103" width="18" height="94" rx="9" transform="rotate(-6 153 150)"/>'],
        'glutes' => ['<ellipse cx="87" cy="192" rx="13" ry="17"/>', '<ellipse cx="113" cy="192" rx="13" ry="17"/>'],
        'legs' => ['<rect x="75" y="212" width="23" height="139" rx="11"/>', '<rect x="102" y="212" width="23" height="139" rx="11"/>'],
    ];
@endphp

<figure class="flex flex-col items-center">
    <svg viewBox="0 0 200 372" class="h-80 w-auto" role="group" aria-label="{{ ucfirst($side) }} of the body">
        {{-- The parts of the figure that are not muscles to tap. --}}
        <g class="fill-gray-200" aria-hidden="true">
            <circle cx="100" cy="36" r="22"/>
            <rect x="90" y="56" width="20" height="20"/>
            <path d="M90 72H110Q140 76 148 90L146 108L130 104L124 148L128 206H72L76 148L70 104L54 108L52 90Q60 76 90 72Z"/>
            <circle cx="40" cy="207" r="8"/>
            <circle cx="160" cy="207" r="8"/>
            <ellipse cx="86" cy="360" rx="13" ry="8"/>
            <ellipse cx="114" cy="360" rx="13" ry="8"/>
        </g>

        @foreach ($areas as $key => $shapes)
            @if (isset($options[$key]))
                <a href="{{ route('my-body-chart', ['muscle' => $key]) }}#muscle" aria-label="{{ $options[$key] }}, {{ $side }}" @if ($selected === $key) aria-current="true" @endif
                   class="cursor-pointer stroke-white stroke-2 focus:outline-none focus-visible:stroke-gray-900 {{ $selected === $key ? 'fill-indigo-600' : 'fill-indigo-200 hover:fill-indigo-400 focus-visible:fill-indigo-400' }}">
                    <title>{{ $options[$key] }}</title>
                    {!! implode('', $shapes) !!}
                </a>
            @else
                <g class="fill-gray-300 stroke-white stroke-2" aria-hidden="true">{!! implode('', $shapes) !!}</g>
            @endif
        @endforeach
    </svg>
    <figcaption class="mt-2 text-xs font-medium uppercase tracking-wider text-gray-500">{{ ucfirst($side) }}</figcaption>
</figure>
