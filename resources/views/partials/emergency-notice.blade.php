{{-- The gym's emergency notice (Global controls), shown on top of every page while it is up. --}}
@php($emergencyNotice = app(\App\Services\GlobalControls::class)->notice())
@if ($emergencyNotice)
    <div class="bg-red-600 px-4 py-3 text-center text-sm font-medium text-white" role="alert">{{ $emergencyNotice }}</div>
@endif
