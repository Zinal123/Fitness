<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PromoCodeRequest;
use App\Models\MembershipPlan;
use App\Models\PromoCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PromoCodeController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(PromoCode::class, 'promo_code');
    }

    public function index(): View
    {
        $codes = PromoCode::query()
            ->with('plan')
            ->withCount('redemptions')
            ->withSum('redemptions', 'discount_amount')
            ->latest()
            ->paginate(15);

        return view('admin.promo-codes.index', compact('codes'));
    }

    public function create(): View
    {
        return view('admin.promo-codes.create', ['plans' => $this->plans()]);
    }

    public function store(PromoCodeRequest $request): RedirectResponse
    {
        $code = PromoCode::create($this->attributes($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.promo-codes.index')->with('success', "Promo code {$code->code} created.");
    }

    public function edit(PromoCode $promoCode): View
    {
        return view('admin.promo-codes.edit', [
            'promoCode' => $promoCode->loadCount('redemptions')->loadSum('redemptions', 'discount_amount'),
            'plans' => $this->plans(),
        ]);
    }

    public function update(PromoCodeRequest $request, PromoCode $promoCode): RedirectResponse
    {
        $promoCode->update($this->attributes($request));

        return redirect()->route('admin.promo-codes.index')->with('success', "Promo code {$promoCode->code} updated.");
    }

    public function destroy(PromoCode $promoCode): RedirectResponse
    {
        // Used codes stay on record (the money they took off is in the reports): switch them off instead.
        if ($promoCode->redemptions()->exists()) {
            return back()->with('error', "{$promoCode->code} has been used by customers. Mark it inactive instead of deleting it.");
        }

        $promoCode->delete();

        return redirect()->route('admin.promo-codes.index')->with('success', "Promo code {$promoCode->code} deleted.");
    }

    /** @return array<string, mixed> */
    private function attributes(PromoCodeRequest $request): array
    {
        $data = $request->validated();

        // A cap makes no sense on a fixed amount; clear it if the type was switched.
        if ($data['type'] === PromoCode::TYPE_FIXED) {
            $data['max_discount'] = null;
        }

        return $data;
    }

    private function plans()
    {
        return MembershipPlan::orderBy('name')->get(['id', 'name']);
    }
}
