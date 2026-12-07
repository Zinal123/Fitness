<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Exceptions\ScheduleCopyException;
use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Services\ScheduleCopier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Reusing a weekly schedule: copy it from another client, save it as a template, apply a template.
 * Routes are guarded by "can:schedules.create" / "can:schedule_templates.*"; trainers only reach their own clients,
 * both as the one receiving the schedule and as the one it is copied from. "Replace" also needs "schedules.delete".
 */
class ScheduleCopyController extends Controller
{
    use EnsuresManagedCustomer;

    public function __construct(private ScheduleCopier $copier)
    {
    }

    /** Copy another client's schedule onto this one. */
    public function fromClient(Request $request, User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validate([
            'source_id' => ['required', 'integer'],
            'mode' => ['required', 'in:add,replace'],
        ], ['source_id.required' => 'Choose the client to copy from.']);

        $replace = $this->replaceRequested($request, $data['mode']);

        $source = User::role(RoleName::Customer->value)->find($data['source_id']);

        // A client the trainer does not work with is reported like one that does not exist.
        if (! $source || ! $request->user()->canManageClient($source) || $source->is($customer)) {
            throw ValidationException::withMessages(['source_id' => 'Choose one of your other clients.']);
        }

        return $this->apply($request, $customer, $this->copier->rowsFromClient($source), $replace, $source->name);
    }

    /** Save this client's schedule as a template other trainers (and this one) can reuse. */
    public function saveTemplate(Request $request, User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
        ], ['name.required' => 'Give the template a name.']);

        try {
            $template = $this->copier->saveTemplate($data['name'], $data['description'] ?? null, $customer, $request->user());
        } catch (ScheduleCopyException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Saved as the template {$template->name} ({$template->items()->count()} exercises).");
    }

    /** Put a template on this client's schedule. */
    public function applyTemplate(Request $request, User $customer, ScheduleTemplate $template): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validate(['mode' => ['required', 'in:add,replace']]);

        $replace = $this->replaceRequested($request, $data['mode']);

        return $this->apply($request, $customer, $this->copier->rowsFromTemplate($template), $replace, "the template {$template->name}");
    }

    /** The person who saved it, or staff who work with every client, may delete a template. Clients' schedules are not touched. */
    public function destroyTemplate(Request $request, ScheduleTemplate $template): RedirectResponse
    {
        abort_unless($template->created_by === $request->user()->id || $request->user()->can('schedules.all'), 403);

        $template->delete();

        return back()->with('success', "Template {$template->name} deleted.");
    }

    private function replaceRequested(Request $request, string $mode): bool
    {
        if ($mode === 'replace' && ! $request->user()->can('schedules.delete')) {
            throw ValidationException::withMessages(['mode' => 'You are not allowed to replace a schedule. Add to it instead.']);
        }

        return $mode === 'replace';
    }

    /** @param  iterable<array<string, mixed>>  $rows */
    private function apply(Request $request, User $customer, iterable $rows, bool $replace, string $source): RedirectResponse
    {
        try {
            $result = $this->copier->apply($customer, $rows, $request->user(), $replace, $source);
        } catch (ScheduleCopyException $e) {
            return back()->with('error', $e->getMessage());
        }

        $notes = array_filter([
            $result['skipped'] ? "{$result['skipped']} already on the schedule" : null,
            $result['inactive'] ? "{$result['inactive']} left out: switched off in the exercise library" : null,
        ]);

        $message = ($replace ? 'Schedule replaced: ' : 'Added ').$result['added'].' '.str('exercise')->plural($result['added'])." from {$source}"
            .($notes ? ' ('.implode(', ', $notes).').' : '.');

        return redirect()->route('admin.schedules.show', $customer)->with($result['added'] || $replace ? 'success' : 'error', $message);
    }
}
