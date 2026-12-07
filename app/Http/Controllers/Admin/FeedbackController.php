<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FeedbackTicket;
use App\Services\FeedbackService;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff inbox for the feedback and complaints members send: list with filters, read the thread, reply, set the status.
 * Routes are guarded by "can:feedback.*".
 */
class FeedbackController extends Controller
{
    public function __construct(private FeedbackService $feedback)
    {
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            // "waiting" = open or in progress and the member wrote last
            'status' => ['nullable', Rule::in([...array_keys(FeedbackTicket::STATUSES), 'waiting'])],
            'kind' => ['nullable', Rule::in(array_keys(FeedbackTicket::KINDS))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $tickets = FeedbackTicket::query()
            ->with('customer:id,name,email')
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $status === 'waiting' ? $q->awaitingStaff() : $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn (Builder $q, $kind) => $q->where('kind', $kind))
            ->when($filters['search'] ?? null, fn (Builder $q, $term) => $q->whereHas('customer', fn ($c) => $c->search($term)))
            ->orderByDesc('last_reply_at')->orderByDesc('id')
            ->paginate(15)->withQueryString();

        return view('admin.feedback.index', [
            'tickets' => $tickets,
            'statuses' => FeedbackTicket::STATUSES,
            'kinds' => FeedbackTicket::KINDS,
            'waiting' => FeedbackTicket::awaitingStaff()->count(),
        ]);
    }

    public function show(FeedbackTicket $ticket): View
    {
        Audit::recordOnce('feedback.viewed', $ticket, "Opened {$ticket->auditLabel()}");

        return view('admin.feedback.show', [
            'ticket' => $ticket->load('customer:id,name,email,phone', 'handler:id,name', 'replies.author:id,name'),
            'statuses' => FeedbackTicket::STATUSES,
        ]);
    }

    public function reply(Request $request, FeedbackTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:2000']], ['body.required' => 'Write your reply.']);

        $this->feedback->staffReply($ticket, $request->user(), $data['body']);

        return redirect()->route('admin.feedback.show', $ticket)->with('success', 'Reply sent. The member was emailed.');
    }

    public function status(Request $request, FeedbackTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(FeedbackTicket::STATUSES))]]);

        $this->feedback->setStatus($ticket, $request->user(), $data['status']);

        return redirect()->route('admin.feedback.show', $ticket)->with('success', 'Status set to '.strtolower(FeedbackTicket::STATUSES[$data['status']]).'.');
    }
}
