<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use App\Services\DataRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff: members' requests to have their account erased. Guarded by "can:data_requests.view" / "data_requests.erase".
 * Erasing cannot be undone, so the word ERASE has to be typed.
 */
class DataRequestController extends Controller
{
    public function __construct(private DataRequestService $requests)
    {
    }

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'done' ? 'done' : 'waiting';

        $items = DataRequest::query()->with(['customer', 'decider:id,name'])
            ->when($tab === 'waiting', fn ($q) => $q->waiting()->oldest()->oldest('id'))
            ->when($tab === 'done', fn ($q) => $q->whereNotIn('status', [DataRequest::PENDING, DataRequest::PROCESSING])->latest('decided_at')->latest('id'))
            ->paginate(10)->withQueryString();

        $checks = [];

        foreach ($items as $item) {
            if ($item->isPending()) {
                $checks[$item->id] = [
                    'blockers' => $this->requests->blockers($item->customer),
                    'warnings' => $this->requests->warnings($item->customer),
                    'membership' => $this->requests->hasRunningMembership($item->customer),
                ];
            }
        }

        return view('admin.data-requests.index', [
            'items' => $items,
            'checks' => $checks,
            'tab' => $tab,
            'waiting' => DataRequest::waiting()->count(),
        ]);
    }

    public function approve(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $request->validate([
            'confirm' => ['required', 'in:ERASE'],
            'end_membership' => ['nullable', 'boolean'],
        ], ['confirm.required' => 'Type ERASE to confirm.', 'confirm.in' => 'Type ERASE to confirm.']);

        $id = $dataRequest->customer_id;
        $this->requests->approve($dataRequest, $request->user(), $request->boolean('end_membership'));

        return redirect()->route('admin.data-requests.index')->with('success', "The data of account #{$id} has been erased.");
    }

    public function decline(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']], ['note.required' => 'Say why: the member sees it.']);

        $this->requests->decline($dataRequest, $request->user(), $data['note']);

        return redirect()->route('admin.data-requests.index')->with('success', 'Declined. The member has been told why.');
    }
}
