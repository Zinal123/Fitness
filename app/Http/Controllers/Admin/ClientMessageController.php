<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Models\ClientMessage;
use App\Models\User;
use App\Notifications\ClientMessageNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Messages from staff to one client. Routes are guarded by "can:client_messages.*"; trainers only reach their own clients
 * (any other client answers 404). Everyone who works with the client sees what was sent to them.
 */
class ClientMessageController extends Controller
{
    use EnsuresManagedCustomer;

    public function index(User $customer): View
    {
        $this->ensureCustomer($customer);

        return view('admin.schedules.messages', [
            'customer' => $customer,
            'starters' => ClientMessage::starters($customer->name),
            'messages' => ClientMessage::query()
                ->with('sender:id,name')
                ->where('customer_id', $customer->id)
                ->whereNull('broadcast_id')
                ->latest()->latest('id')
                ->paginate(15),
        ]);
    }

    public function store(Request $request, User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:3', 'max:'.ClientMessage::MAX_LENGTH],
        ], ['body.required' => 'Write the message.']);

        // A blocked member cannot sign in, so the message would never be read.
        if (! $customer->is_active) {
            return back()->withInput()->withErrors(['body' => "{$customer->name}'s account is blocked, so they cannot read messages."]);
        }

        $message = ClientMessage::create([
            'customer_id' => $customer->id,
            'sender_id' => $request->user()->id,
            'body' => trim($data['body']),
        ]);

        // The message is already saved and waits in the client's inbox: a mail problem must not undo it.
        try {
            $customer->notify(new ClientMessageNotification($message->load('sender')));
            $message->forceFill(['emailed_at' => now()])->saveQuietly();
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.schedules.messages.index', $customer)->with('success', "Message sent to {$customer->name}.");
    }
}
