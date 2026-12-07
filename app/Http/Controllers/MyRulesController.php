<?php

namespace App\Http\Controllers;

use App\Models\GymRule;
use App\Models\Penalty;
use App\Services\PenaltyService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Customer portal: the gym rules, and the penalties on my account (read the proof, acknowledge). Only ever my own. */
class MyRulesController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('my-rules', [
            'rules' => GymRule::query()->active()->ordered()->get(),
            'penalties' => Penalty::query()->with('issuer:id,name')->where('customer_id', $request->user()->id)->latest()->latest('id')->get(),
            'canAcknowledge' => $request->user()->can('my_rules.acknowledge'),
        ]);
    }

    public function acknowledge(Request $request, Penalty $penalty, PenaltyService $penalties): RedirectResponse
    {
        // Someone else's penalty: pretend it does not exist.
        abort_unless($penalty->customer_id === $request->user()->id, 404);

        $data = $request->validate(['response' => ['nullable', 'string', 'max:1000']]);

        $penalties->acknowledge($penalty, $request->user(), $data['response'] ?? null);

        return redirect()->route('my-rules')->with('success', 'Thank you. The gym can see that you read it.');
    }

    public function proof(Request $request, Penalty $penalty): BinaryFileResponse
    {
        abort_unless($penalty->customer_id === $request->user()->id, 404);
        abort_unless($penalty->proof_path && Storage::disk(Penalty::PROOF_DISK)->exists($penalty->proof_path), 404);

        Audit::recordOnce('penalty.proof_viewed', $penalty, "Member opened the proof of {$penalty->auditLabel()}");

        return response()->file(Storage::disk(Penalty::PROOF_DISK)->path($penalty->proof_path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
