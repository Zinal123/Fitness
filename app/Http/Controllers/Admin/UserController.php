<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\BodyMeasurement;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Services\UserService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(private UserService $users)
    {
        // Maps index/show/create/store/edit/update/destroy to UserPolicy.
        $this->authorizeResource(User::class, 'user');
    }

    public function index(Request $request): View
    {
        $actor = $request->user();

        $users = User::query()
            ->with(['roles', 'memberships' => fn ($q) => $q->notCancelled()->with('freezes')])
            ->search($request->query('search'))
            ->withStatus($request->query('status'))
            ->withSubscription($request->query('subscription'))
            ->withKyc($request->query('kyc'))
            ->when($request->query('role'), fn ($q, $role) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->withoutSuperAdmins())
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->pluck('name'),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create', ['roles' => $this->assignableRoles(), 'trainers' => $this->trainers()]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = $this->users->create($request->userData(), $request->file('avatar'));

        return redirect()->route('admin.users.show', $user)->with('success', "User {$user->name} created.");
    }

    public function show(Request $request, User $user): View
    {
        $user->load('roles.permissions', 'trainer', 'kycDetail');

        $tabs = $this->tabsFor($request->user(), $user);
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? $request->query('tab') : 'overview';

        return view('admin.users.show', ['user' => $user, 'tabs' => $tabs, 'tab' => $tab] + $this->tabData($request->user(), $user, $tab));
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', [
            'user' => $user->load('roles'),
            'roles' => $this->assignableRoles(),
            'trainers' => $this->trainers($user),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->users->update(
            $user,
            $request->userData(),
            $request->file('avatar'),
            $request->boolean('remove_avatar'),
        );

        return redirect()->route('admin.users.show', $user)->with('success', "User {$user->name} updated.");
    }

    public function destroy(User $user): RedirectResponse
    {
        $user->delete();

        return redirect()->route('admin.users.index')->with('success', "User {$user->name} deleted.");
    }

    /** For someone who lost their phone and recovery codes: removes their two-step login (they can set it up again). */
    public function resetTwoFactor(User $user): RedirectResponse
    {
        app(TwoFactorService::class)->disable($user);

        Audit::record('user.2fa_reset', $user, "Two-step login of {$user->email} was reset by staff");

        return back()->with('success', "Two-step login of {$user->name} was removed. They can set it up again after signing in.");
    }

    /** Blocked: cannot sign in and is signed out of every device right away. */
    public function block(User $user): RedirectResponse
    {
        $this->users->block($user);

        Audit::record('user.blocked', $user, "{$user->auditLabel()} was blocked and signed out of all devices");

        return back()->with('success', "{$user->name} is blocked and signed out of all devices.");
    }

    public function unblock(User $user): RedirectResponse
    {
        $this->users->unblock($user);

        Audit::record('user.unblocked', $user, "{$user->auditLabel()} was unblocked");

        return back()->with('success', "{$user->name} is unblocked and can sign in again.");
    }

    /** Keeps the account but ends every sign-in (lost phone, shared computer). */
    public function forceLogout(User $user): RedirectResponse
    {
        $this->users->forceLogout($user);

        Audit::record('user.force_logout', $user, "{$user->auditLabel()} was signed out of all devices");

        return back()->with('success', "{$user->name} was signed out of all devices.");
    }

    public function restore(User $user): RedirectResponse
    {
        $this->authorize('restore', $user);

        $user->restore();

        return redirect()->route('admin.users.index')->with('success', "User {$user->name} restored.");
    }

    /**
     * Tabs on a customer's page. A tab is only offered when the staff member may see what is on it;
     * asking for any other tab falls back to the overview. Other roles only have the overview.
     *
     * @return array<string, string> key => label
     */
    private function tabsFor(User $actor, User $user): array
    {
        $tabs = ['overview' => 'Overview'];

        if (! $user->hasRole(RoleName::Customer->value)) {
            return $tabs;
        }

        if ($actor->can('schedules.view') && $actor->canManageClient($user)) {
            $tabs['workout'] = 'Workout plan';
        }

        if ($actor->can('diet_plans.view') && $actor->canManageClient($user)) {
            $tabs['diet'] = 'Diet plan';
        }

        if ($actor->can('penalties.view')) {
            $tabs['penalties'] = 'Penalties';
        }

        if ($actor->can('client_progress.view') || $actor->can('attendance.view')) {
            $tabs['biometrics'] = 'Biometric logs';
        }

        return $tabs;
    }

    /** Only the data of the open tab is loaded. @return array<string, mixed> */
    private function tabData(User $actor, User $user, string $tab): array
    {
        return match ($tab) {
            'workout' => [
                'plan' => $user->scheduledExercises()->with('exercise:id,name')->orderBy('by_member')->orderBy('sort_order')->orderBy('id')->get()->groupBy('day_of_week'),
            ],
            'diet' => (function () use ($user) {
                $plans = $user->dietPlans()->get()->keyBy('source');

                return [
                    'trainerPlan' => $plans->get(\App\Models\DietPlan::TRAINER),
                    'ownPlan' => $plans->get(\App\Models\DietPlan::MEMBER),
                ];
            })(),
            'penalties' => [
                'penalties' => \App\Models\Penalty::with('issuer:id,name', 'waiver:id,name')->where('customer_id', $user->id)->latest()->latest('id')->get(),
                'rules' => \App\Models\GymRule::ordered()->get(['id', 'title']),
            ],
            'biometrics' => [
                'measurements' => $actor->can('client_progress.view')
                    ? BodyMeasurement::where('customer_id', $user->id)->orderByDesc('measured_on')->limit(10)->get()
                    : null,
                'visits' => $actor->can('attendance.view')
                    ? $user->attendances()->orderByDesc('checked_in_at')->limit(10)->get()
                    : null,
            ],
            default => [],
        };
    }

    /** Active trainers a customer can be assigned to (plus the current one, even if since deactivated). */
    private function trainers(?User $for = null)
    {
        return User::role(RoleName::Trainer->value)
            ->where(fn ($q) => $q->where('is_active', true)->when($for?->trainer_id, fn ($q2, $id) => $q2->orWhere('users.id', $id)))
            ->orderBy('name')
            ->get(['users.id', 'users.name']);
    }

    /** Roles the current user is allowed to hand out. */
    private function assignableRoles()
    {
        return Role::query()
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('name', '!=', 'super-admin'))
            ->orderBy('name')
            ->get();
    }
}
