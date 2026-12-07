{{-- Expects: $cycle = ['status', 'today' => ['day','phase']|null, 'outlook'] --}}
@if ($cycle['today'])
    <div class="rounded-lg p-4 {{ $cycle['today']['phase']->color() }}">
        <p class="font-semibold">{{ $cycle['today']['phase']->label() }} · day {{ $cycle['today']['day'] }}</p>
        <p class="mt-1 text-sm">{{ $cycle['today']['phase']->tip() }}</p>
        <p class="mt-2 text-xs font-medium">Training focus: {{ $cycle['today']['phase']->focus() }}</p>
    </div>
    <x-cycle-outlook :outlook="$cycle['outlook']" />
@else
    <p class="rounded-md bg-gray-50 p-4 text-sm text-gray-700">
        @switch($cycle['status'])
            @case('incomplete') The customer turned on cycle tracking but hasn't entered a period date yet. @break
            @case('irregular') The customer's cycle is irregular, so phases aren't estimated. Check in with them how they feel each session. @break
            @case('stale') The last period date is old. Ask the customer to update it for accurate estimates. @break
            @default No usable cycle information yet.
        @endswitch
    </p>
@endif
