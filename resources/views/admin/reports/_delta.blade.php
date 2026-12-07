{{-- Change versus the previous period of the same length. Direction is shown with an arrow and a word, never colour alone. --}}
@if ($delta === null)
    <p class="mt-1 text-xs text-gray-500">Nothing to compare with before this period.</p>
@elseif ($delta == 0)
    <p class="mt-1 text-xs text-gray-500">■ Same as the previous {{ $days }} days</p>
@else
    <p class="mt-1 text-xs {{ $delta > 0 ? 'text-[#006300]' : 'text-[#d03b3b]' }}">
        {{ $delta > 0 ? '▲ Up' : '▼ Down' }} {{ rtrim(rtrim(number_format(abs($delta), 1), '0'), '.') }}% <span class="text-gray-500">vs the previous {{ $days }} days</span>
    </p>
@endif
