<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Jobs\SendBroadcast;
use App\Models\Broadcast;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\BroadcastService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Announcements to many members. Routes are guarded by "can:broadcasts.view" / "can:broadcasts.create".
 */
class BroadcastController extends Controller
{
    public function __construct(private BroadcastService $broadcasts)
    {
    }

    public function index(): View
    {
        return view('admin.broadcasts.index', [
            'broadcasts' => Broadcast::query()->with('creator:id,name')->withDeliveryCounts()->latest('scheduled_at')->latest('id')->paginate(15),
            'audiences' => BroadcastService::AUDIENCES,
        ]);
    }

    public function create(): View
    {
        $counts = collect(BroadcastService::AUDIENCES)->map(fn ($label, $key) => $key === 'trainer' ? null : $this->broadcasts->count($key));

        return view('admin.broadcasts.create', [
            'audiences' => BroadcastService::AUDIENCES,
            'counts' => $counts,
            'trainers' => User::role(RoleName::Trainer->value)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'templates' => NotificationTemplate::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:'.Broadcast::TITLE_MAX],
            'body' => ['required', 'string', 'min:3', 'max:'.Broadcast::BODY_MAX],
            'audience' => ['required', Rule::in(array_keys(BroadcastService::AUDIENCES))],
            'trainer_id' => [
                Rule::requiredIf(fn () => $request->input('audience') === 'trainer'), 'nullable',
                Rule::exists('users', 'id')->where(fn ($q) => $q->whereNull('deleted_at')),
            ],
            'send_email' => ['nullable', 'boolean'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'template_name' => ['nullable', 'string', 'max:80'],
        ], [
            'scheduled_at.after' => 'Pick a time in the future, or leave it empty to send now.',
            'trainer_id.required' => 'Choose the trainer.',
        ]);

        $trainerId = $data['audience'] === 'trainer' ? (int) $data['trainer_id'] : null;

        if ($trainerId !== null && ! User::find($trainerId)?->hasRole(RoleName::Trainer->value)) {
            return back()->withInput()->withErrors(['trainer_id' => 'That person is not a trainer.']);
        }

        if ($this->broadcasts->count($data['audience'], $trainerId) === 0) {
            return back()->withInput()->withErrors(['audience' => 'Nobody is in that audience right now, so there is nobody to send to.']);
        }

        $sendNow = empty($data['scheduled_at']);

        $broadcast = Broadcast::create([
            'created_by' => $request->user()->id,
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'audience' => $data['audience'],
            'trainer_id' => $trainerId,
            'send_email' => $request->boolean('send_email'),
            'status' => 'scheduled',
            'scheduled_at' => $sendNow ? now() : Carbon::parse($data['scheduled_at'], config('app.timezone')),
        ]);

        Audit::record('broadcast.created', null, "Announcement \"{$broadcast->title}\" to ".BroadcastService::AUDIENCES[$broadcast->audience].($sendNow ? ' (sent now)' : ' (scheduled for '.$broadcast->scheduled_at->format('d M Y H:i').')'));

        if (! empty($data['template_name'])) {
            NotificationTemplate::create(['name' => trim($data['template_name']), 'title' => $broadcast->title, 'body' => $broadcast->body, 'created_by' => $request->user()->id]);
        }

        if ($sendNow) {
            SendBroadcast::dispatch($broadcast);
        }

        return redirect()->route('admin.broadcasts.show', $broadcast)->with('success', $sendNow ? 'The announcement is being sent.' : 'The announcement is scheduled.');
    }

    public function show(Broadcast $broadcast): View
    {
        $broadcast->loadMissing('creator:id,name', 'trainer:id,name');

        return view('admin.broadcasts.show', [
            'broadcast' => Broadcast::query()->with('creator:id,name', 'trainer:id,name')->withDeliveryCounts()->findOrFail($broadcast->id),
            'audiences' => BroadcastService::AUDIENCES,
            'recipients' => $broadcast->messages()->with('customer:id,name,email')->orderBy('id')->paginate(25),
        ]);
    }

    public function cancel(Broadcast $broadcast): RedirectResponse
    {
        if (! $this->broadcasts->cancel($broadcast)) {
            return back()->with('error', 'This announcement can no longer be cancelled: it was already sent or is being sent.');
        }

        return redirect()->route('admin.broadcasts.index')->with('success', 'The announcement was cancelled.');
    }
}
