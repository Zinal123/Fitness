<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MembershipPlanRequest;
use App\Models\MembershipPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class MembershipPlanController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(MembershipPlan::class, 'plan');
    }

    public function index(): View
    {
        $plans = MembershipPlan::query()
            ->withCount('memberships')
            ->orderBy('price')
            ->get();

        return view('admin.plans.index', compact('plans'));
    }

    public function create(): View
    {
        return view('admin.plans.create');
    }

    public function store(MembershipPlanRequest $request): RedirectResponse
    {
        $plan = MembershipPlan::create($request->validated());

        return redirect()->route('admin.plans.index')->with('success', "Plan {$plan->name} created.");
    }

    public function show(MembershipPlan $plan): RedirectResponse
    {
        return redirect()->route('admin.plans.index');
    }

    public function edit(MembershipPlan $plan): View
    {
        return view('admin.plans.edit', compact('plan'));
    }

    public function update(MembershipPlanRequest $request, MembershipPlan $plan): RedirectResponse
    {
        // Existing memberships keep the price they were sold at (amount_paid); only future sales change.
        $plan->update($request->validated());

        return redirect()->route('admin.plans.index')->with('success', "Plan {$plan->name} updated.");
    }

    public function destroy(MembershipPlan $plan): RedirectResponse
    {
        if ($plan->memberships()->exists()) {
            return back()->with('error', "{$plan->name} has been sold to customers. Mark it inactive instead of deleting it.");
        }

        $plan->delete();

        return redirect()->route('admin.plans.index')->with('success', "Plan {$plan->name} deleted.");
    }
}
