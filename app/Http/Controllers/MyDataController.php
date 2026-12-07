<?php

namespace App\Http\Controllers;

use App\Models\DataRequest;
use App\Services\DataExport;
use App\Services\DataRequestService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Customer portal: "Privacy and my data". Download my data, or ask the gym to delete my account.
 * Both ask for the password again. Open whatever state the membership or sign-up approval is in.
 */
class MyDataController extends Controller
{
    public function __construct(private DataRequestService $requests)
    {
    }

    public function index(Request $request): View
    {
        $me = $request->user();

        return view('my-data', [
            'mine' => DataRequest::where('customer_id', $me->id)->latest()->latest('id')->limit(20)->get(),
            'waiting' => DataRequest::waiting()->where('customer_id', $me->id)->exists(),
            'canBeErased' => $this->requests->canBeErased($me),
            'hasMembership' => $this->requests->hasRunningMembership($me),
        ]);
    }

    public function export(Request $request, DataExport $export): BinaryFileResponse
    {
        $request->validateWithBag('export', ['password' => ['required', 'current_password']]);

        $me = $request->user();
        $path = $export->build($me);

        Audit::record('privacy.exported', $me, "Account #{$me->id} downloaded their data");

        return response()->download($path, 'my-data-'.now()->format('Y-m-d').'.zip', [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend(true);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('deletion', [
            'password' => ['required', 'current_password'],
            'reason' => ['nullable', 'string', 'max:500'],
            'understood' => ['accepted'],
        ], ['understood.accepted' => 'Tick the box to show you understand it cannot be undone.']);

        $this->requests->submit($request->user(), $data['reason'] ?? null);

        return redirect()->route('my-data')->with('success', 'Your request was sent. Nothing is deleted until the gym approves it, and you can withdraw it until then.');
    }

    public function withdraw(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        abort_unless($dataRequest->customer_id === $request->user()->id, 404);

        $this->requests->withdraw($dataRequest);

        return redirect()->route('my-data')->with('success', 'Your request was withdrawn. Your account stays as it is.');
    }
}
