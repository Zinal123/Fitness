<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit promo code: {{ $promoCode->code }}</h1>
    </x-slot>

    @if ($promoCode->redemptions_count > 0)
        <p class="mb-6 max-w-2xl rounded-md bg-amber-50 p-3 text-sm text-amber-800">
            Used {{ $promoCode->redemptions_count }} {{ \Illuminate\Support\Str::plural('time', $promoCode->redemptions_count) }}, taking off {{ \App\Support\Money::format($promoCode->redemptions_sum_discount_amount ?? 0) }} in total.
            Changes only affect future uses.
        </p>
    @endif

    @include('admin.promo-codes._form', ['action' => route('admin.promo-codes.update', $promoCode)])
</x-app-layout>
