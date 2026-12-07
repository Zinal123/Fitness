<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\KycDetail;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\Storage;
use App\Services\KycService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Staff review of new sign-ups: a queue (waiting / rejected / approved by staff) and approve / reject with a reason. */
class KycController extends Controller
{
    public const TABS = ['pending' => 'Waiting', 'rejected' => 'Rejected', 'approved' => 'Approved'];

    public function __construct(private KycService $kyc)
    {
    }

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('status'), self::TABS) ? $request->query('status') : 'pending';

        $members = User::query()
            ->role(RoleName::Customer->value)
            ->with('kycReviewer', 'kycDetail')
            ->search($request->query('search'))
            ->where('kyc_status', $tab)
            // "Approved" lists the ones staff actually approved, not every member who was there before this existed.
            ->when($tab === 'approved', fn ($q) => $q->whereNotNull('kyc_reviewed_at'))
            ->when($tab === 'pending', fn ($q) => $q->oldest('kyc_submitted_at')->oldest('id'), fn ($q) => $q->latest('kyc_reviewed_at'))
            ->paginate(15)
            ->withQueryString();

        $counts = User::query()->role(RoleName::Customer->value)->whereIn('kyc_status', ['pending', 'rejected'])
            ->selectRaw('kyc_status, count(*) as total')->groupBy('kyc_status')->pluck('total', 'kyc_status');

        return view('admin.kyc.index', ['members' => $members, 'tab' => $tab, 'tabs' => self::TABS, 'counts' => $counts]);
    }

    /** Streams one of the member's private files ("id", "photo" or "signature") to staff who may review sign-ups. Never a public link. */
    public function file(User $user, string $kind)
    {
        $column = KycDetail::FILES[$kind] ?? null;
        $path = $column ? $user->kycDetail?->{$column} : null;

        abort_unless($path && Storage::disk(KycDetail::DISK)->exists($path), 404);

        Audit::recordOnce('kyc.file_viewed', $user, "Opened the $kind file of {$user->auditLabel()}");

        return response()->file(Storage::disk(KycDetail::DISK)->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        $this->kyc->approve($user, $request->user());

        return back()->with('success', "{$user->name} is approved.");
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        $this->kyc->reject($user, $request->user(), $data['reason']);

        return back()->with('success', "{$user->name} was rejected. They can see the reason and send it again.");
    }
}
