<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Models\ClientNote;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff notes about a client. Routes are guarded by "can:client_notes.*"; trainers only reach their own clients
 * (any other client answers 404). Changing or deleting a note is also checked by ClientNotePolicy.
 */
class ClientNoteController extends Controller
{
    use EnsuresManagedCustomer;

    public function index(Request $request, User $customer): View
    {
        $this->ensureCustomer($customer);

        $type = array_key_exists((string) $request->query('type'), ClientNote::TYPES) ? $request->query('type') : null;

        return view('admin.schedules.notes', [
            'customer' => $customer,
            'type' => $type,
            'notes' => ClientNote::query()
                ->with('author:id,name')
                ->where('customer_id', $customer->id)
                ->when($type, fn ($q) => $q->where('type', $type))
                ->orderByDesc('noted_on')->orderByDesc('id')
                ->paginate(15)->withQueryString(),
        ]);
    }

    public function store(Request $request, User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        ClientNote::create($this->validated($request) + ['customer_id' => $customer->id, 'author_id' => $request->user()->id]);

        return redirect()->route('admin.schedules.notes.index', $customer)->with('success', 'Note added.');
    }

    public function edit(User $customer, ClientNote $note): View
    {
        $this->ensureCustomer($customer);
        $this->ensureBelongs($customer, $note);
        $this->authorize('update', $note);

        return view('admin.schedules.notes-edit', compact('customer', 'note'));
    }

    public function update(Request $request, User $customer, ClientNote $note): RedirectResponse
    {
        $this->ensureCustomer($customer);
        $this->ensureBelongs($customer, $note);
        $this->authorize('update', $note);

        $note->update($this->validated($request));

        return redirect()->route('admin.schedules.notes.index', $customer)->with('success', 'Note updated.');
    }

    public function destroy(User $customer, ClientNote $note): RedirectResponse
    {
        $this->ensureCustomer($customer);
        $this->ensureBelongs($customer, $note);
        $this->authorize('delete', $note);

        $note->delete();

        return redirect()->route('admin.schedules.notes.index', $customer)->with('success', 'Note deleted.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(ClientNote::TYPES))],
            'noted_on' => ['required', 'date', 'before_or_equal:today'],
            'body' => ['required', 'string', 'min:3', 'max:2000'],
        ], [
            'body.required' => 'Write the note.',
            'noted_on.before_or_equal' => 'The date cannot be in the future.',
        ]);
    }

    /** A note of another client is a 404 here, so the address cannot be used to read it. */
    private function ensureBelongs(User $customer, ClientNote $note): void
    {
        abort_unless($note->customer_id === $customer->id, 404);
    }
}
