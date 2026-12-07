<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\Penalty;
use App\Models\User;
use App\Services\PenaltyService;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff side of penalties: the list (with a CSV export), issuing one to a member, waiving, and opening the proof file.
 * Routes are guarded by "can:penalties.*".
 */
class PenaltyController extends Controller
{
    public function __construct(private PenaltyService $penalties)
    {
    }

    public function index(Request $request): View
    {
        return view('admin.penalties.index', [
            'penalties' => $this->filtered($request)->with('customer:id,name,email', 'issuer:id,name')->latest()->latest('id')->paginate(15)->withQueryString(),
            'statuses' => Penalty::STATUSES,
        ]);
    }

    /** Every penalty that matches the filters, one row each, for the manager's records. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with('customer:id,name,email', 'issuer:id,name', 'waiver:id,name')->oldest()->oldest('id');

        Audit::record('penalty.export', null, 'Exported penalties as CSV');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names in any script correctly
            fputcsv($out, ['Issued on', 'Member', 'Email', 'Rule', 'Reason', 'Amount', 'Status', 'Issued by', 'Acknowledged on', 'Member response', 'Waived on', 'Waived by', 'Waive reason']);

            foreach ($query->cursor() as $p) {
                fputcsv($out, array_map(self::safe(...), [
                    $p->created_at->format('Y-m-d H:i'),
                    $p->customer?->name,
                    $p->customer?->email,
                    $p->rule_title,
                    $p->reason,
                    $p->amount !== null ? number_format((float) $p->amount, 2, '.', '') : '',
                    $p->status_label,
                    $p->issuer?->name,
                    $p->acknowledged_at?->format('Y-m-d H:i'),
                    $p->member_response,
                    $p->waived_at?->format('Y-m-d H:i'),
                    $p->waiver?->name,
                    $p->waive_reason,
                ]));
            }

            fclose($out);
        }, 'penalties-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->hasRole(RoleName::Customer->value), 404);

        $data = $request->validate([
            'rule_id' => ['nullable', 'integer', Rule::exists('gym_rules', 'id')],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'amount' => ['nullable', 'numeric', 'between:0,100000'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], ['reason.required' => 'Say what happened.', 'proof.mimes' => 'The proof must be a photo (jpg, png, webp) or a PDF.']);

        $this->penalties->issue($user, $request->user(), $data, $request->file('proof'));

        return redirect()->route('admin.users.show', ['user' => $user, 'tab' => 'penalties'])->with('success', "Penalty issued to {$user->name}. They were emailed.");
    }

    public function waive(Request $request, Penalty $penalty): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.required' => 'Say why the penalty is waived.']);

        $this->penalties->waive($penalty, $request->user(), $data['reason']);

        return back()->with('success', 'The penalty was waived.');
    }

    /** Streams the proof file to staff who may see penalties. Never a public link. */
    public function proof(Penalty $penalty): BinaryFileResponse
    {
        abort_unless($penalty->proof_path && Storage::disk(Penalty::PROOF_DISK)->exists($penalty->proof_path), 404);

        Audit::recordOnce('penalty.proof_viewed', $penalty, "Opened the proof of {$penalty->auditLabel()}");

        return response()->file(Storage::disk(Penalty::PROOF_DISK)->path($penalty->proof_path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    private function filtered(Request $request): Builder
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Penalty::STATUSES))],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return Penalty::query()
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, fn (Builder $q, $term) => $q->whereHas('customer', fn ($c) => $c->search($term)))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($to)->endOfDay()));
    }

    /** A spreadsheet treats a cell starting with = + - @ as a formula, so defuse those. */
    private static function safe(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && str_contains('=+-@', $text[0]) && ! is_numeric($text) ? "'".$text : $text;
    }
}
