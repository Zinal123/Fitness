<?php

namespace App\Http\Controllers;

use App\Models\ClientMessage;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Customer portal: the messages my trainer or the gym sent me. Opening the page marks the ones shown as read. */
class MyMessagesController extends Controller
{
    public function __invoke(Request $request): View
    {
        $messages = ClientMessage::query()
            ->with('sender:id,name')
            ->where('customer_id', $request->user()->id)
            ->latest()->latest('id')
            ->paginate(15);

        // What was new when the page opened is still shown as new; only the next visit sees it as read.
        $newIds = $messages->getCollection()->whereNull('read_at')->pluck('id');

        ClientMessage::whereIn('id', $newIds)->update(['read_at' => now()]);

        return view('my-messages', ['messages' => $messages, 'newIds' => $newIds->all()]);
    }
}
