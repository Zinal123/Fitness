<?php

namespace App\Http\Controllers;

use App\Models\FeedbackTicket;
use App\Services\FeedbackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Customer portal: send feedback or a complaint, follow the answers. Only ever my own items. */
class MyFeedbackController extends Controller
{
    public function __construct(private FeedbackService $feedback)
    {
    }

    public function index(Request $request): View
    {
        return view('my-feedback', [
            'tickets' => FeedbackTicket::query()->where('customer_id', $request->user()->id)->orderByDesc('last_reply_at')->orderByDesc('id')->paginate(10),
            'kinds' => FeedbackTicket::KINDS,
            'canCreate' => $request->user()->can('my_feedback.create'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(FeedbackTicket::KINDS))],
            'subject' => ['required', 'string', 'min:3', 'max:120'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['body.min' => 'Please tell us a little more (at least 10 characters).']);

        $ticket = $this->feedback->open($request->user(), $data['kind'], $data['subject'], $data['body']);

        return redirect()->route('my-feedback.show', $ticket)->with('success', 'Thank you. The gym will answer you here.');
    }

    public function show(Request $request, FeedbackTicket $ticket): View
    {
        // Someone else's item: pretend it does not exist.
        abort_unless($ticket->customer_id === $request->user()->id, 404);

        return view('my-feedback-show', [
            'ticket' => $ticket->load('replies.author:id,name'),
            'canReply' => $request->user()->can('my_feedback.reply') && ! $ticket->isClosed(),
        ]);
    }

    public function reply(Request $request, FeedbackTicket $ticket): RedirectResponse
    {
        abort_unless($ticket->customer_id === $request->user()->id, 404);

        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:2000']], ['body.required' => 'Write your message.']);

        $this->feedback->memberReply($ticket, $request->user(), $data['body']);

        return redirect()->route('my-feedback.show', $ticket)->with('success', 'Your message was sent.');
    }
}
