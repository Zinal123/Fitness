<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MembershipRequest;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Exceptions\PaymentException;
use App\Exceptions\TrialException;
use App\Services\TrialService;
use App\Services\PaymentService;
use App\Services\PromoCodeService;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MembershipController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
        $this->authorizeResource(Membership::class, 'membership');
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        $memberships = Membership::query()
            ->with(['customer', 'plan', 'freezes'])
            ->withStatus($request->query('status'))
            ->when($request->query('plan'), fn ($q, $plan) => $q->where('plan_id', $plan))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $q->whereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->orderByDesc('ends_on')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return view('admin.memberships.index', [
            'memberships' => $memberships,
            'plans' => MembershipPlan::orderBy('name')->get(['id', 'name']),
            'counts' => [
                'active' => Membership::active()->count(),
                'expiring' => Membership::expiringWithin(7)->count(),
                'upcoming' => Membership::upcoming()->count(),
                'frozen' => Membership::frozen()->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $customer = $request->filled('customer')
            ? User::role(RoleName::Customer->value)->find($request->query('customer'))
            : null;

        return view('admin.memberships.create', [
            'customers' => User::role(RoleName::Customer->value)->orderBy('name')->get(['id', 'name', 'email']),
            'plans' => MembershipPlan::active()->orderBy('price')->get(),
            'selectedCustomer' => $customer,
            'suggestedStart' => $this->suggestedStart($customer),
        ]);
    }

    public function store(MembershipRequest $request): RedirectResponse
    {
        $data = $request->validated();
        unset($data['promo_code']);
        $start = Carbon::parse($data['starts_on']);
        $quote = $request->promoQuote();

        // With a promo code the amount is the discounted price, whatever was typed in the box.
        if ($quote) {
            $data['amount_paid'] = $quote['total'];
            $data['notes'] = trim(($data['notes'] ?? '').' Promo code '.$quote['promo']->code.' (−'.Money::format($quote['discount']).')');
        }

        $membership = DB::transaction(function () use ($data, $request, $start, $quote) {
            $membership = Membership::create($data + [
                'ends_on' => $request->endsOnForNewMembership($start)->toDateString(),
                'created_by' => $request->user()->id,
            ]);

            // Every rupee received gets a payment row and a receipt number.
            $payment = $this->payments->recordDeskSale($membership->load('plan'), $request->user());

            if ($quote) {
                $payment?->update(['promo_code_id' => $quote['promo']->id, 'discount_amount' => $quote['discount']]);
                app(PromoCodeService::class)->redeem($quote['promo'], $membership->customer, $quote['discount'], $membership, $payment);
            }

            return $membership;
        });

        $membership->load(['customer', 'plan']);

        return redirect()
            ->route('admin.memberships.index', ['search' => $membership->customer->email])
            ->with('success', "{$membership->plan->name} sold to {$membership->customer->name} ({$membership->starts_on->format('d M')} – {$membership->ends_on->format('d M Y')}, ".Money::format($membership->amount_paid).' received).');
    }

    /** Starts the free trial a plan offers, from the same form used to sell (the customer must be new). */
    public function startTrial(Request $request, TrialService $trials): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'plan_id' => ['required', 'integer'],
            'starts_on' => ['nullable', 'date'],
        ]);

        $customer = User::role(RoleName::Customer->value)->find($data['customer_id']);
        $plan = MembershipPlan::active()->find($data['plan_id']);

        if (! $customer || ! $plan) {
            return back()->withInput()->withErrors(['plan_id' => 'Please choose a customer and an active plan.']);
        }

        try {
            $membership = $trials->start($customer, $plan, $request->user(), $data['starts_on'] ?? null);
        } catch (TrialException $e) {
            return back()->withInput()->withErrors(['plan_id' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.memberships.index', ['search' => $customer->email])
            ->with('success', "{$customer->name} started a {$plan->trial_days}-day free trial of {$plan->name} ({$membership->starts_on->format('d M')} – {$membership->ends_on->format('d M Y')}).");
    }

    /** Lets the sell form show what a promo code takes off before the sale is saved. */
    public function promoPreview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'plan_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
        ]);

        $customer = User::role(RoleName::Customer->value)->find($data['customer_id']);
        $plan = MembershipPlan::active()->find($data['plan_id']);

        if (! $customer || ! $plan) {
            return response()->json(['ok' => false, 'message' => 'Choose a customer and a plan first.']);
        }

        try {
            $quote = app(PromoCodeService::class)->quote($data['code'], $customer, $plan);
        } catch (PaymentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }

        return response()->json([
            'ok' => true,
            'message' => "{$quote['promo']->code}: ".$quote['promo']->offer_label.', saves '.Money::format($quote['discount']).'.',
            'total' => $quote['total'],
        ]);
    }

    public function show(Membership $membership): RedirectResponse
    {
        return redirect()->route('admin.memberships.index', ['search' => $membership->customer->email]);
    }

    public function edit(Membership $membership): View
    {
        return view('admin.memberships.edit', ['membership' => $membership->load(['customer', 'plan', 'freezes'])]);
    }

    public function update(MembershipRequest $request, Membership $membership): RedirectResponse
    {
        DB::transaction(function () use ($membership, $request) {
            $membership->update($request->validated());

            // Paid online: the amount is what the gateway took and is never edited. Desk sales keep their receipt in step.
            if (! $membership->isPaidOnline()) {
                $this->payments->syncDeskSale($membership);
            }
        });

        return redirect()
            ->route('admin.memberships.index', ['search' => $membership->customer->email])
            ->with('success', 'Membership updated.');
    }

    /** Ends the membership now; the record (and what was paid) is kept. */
    public function cancel(Membership $membership): RedirectResponse
    {
        $this->authorize('update', $membership);

        if ($membership->cancelled_at === null) {
            $membership->update(['cancelled_at' => now()]);

            Audit::record('membership.cancelled', $membership, "Membership #{$membership->id} of {$membership->customer->name} cancelled (paid ".Money::format($membership->amount_paid).')');
        }

        return back()->with('success', "Membership of {$membership->customer->name} cancelled.");
    }

    public function destroy(Membership $membership): RedirectResponse
    {
        $membership->delete();

        return redirect()->route('admin.memberships.index')->with('success', 'Membership record deleted.');
    }

    /** Renewals start the day after the customer's latest running/upcoming membership; otherwise today. */
    private function suggestedStart(?User $customer): Carbon
    {
        return $customer ? $this->payments->nextStartFor($customer) : now()->startOfDay();
    }
}
