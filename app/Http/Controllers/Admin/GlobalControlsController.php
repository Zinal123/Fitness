<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BroadcastService;
use App\Services\GlobalControls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Global controls: block all members, sign everybody out, maintenance mode, and an emergency notice on every page.
 * Routes are guarded by "can:controls.view" / "can:controls.edit".
 */
class GlobalControlsController extends Controller
{
    public function __construct(private GlobalControls $controls)
    {
    }

    public function show(BroadcastService $broadcasts): View
    {
        return view('admin.controls.index', [
            'controls' => $this->controls,
            'memberCount' => $broadcasts->count('all'),
        ]);
    }

    public function blockMembers(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'message' => ['nullable', 'string', 'max:300']]);

        $this->controls->blockMembers((bool) $data['enabled'], $data['message'] ?? null, $request->user());

        return back()->with('success', $data['enabled'] ? 'Members are blocked. They see the closed page until you unblock them.' : 'Members can use the app again.');
    }

    public function forceLogout(Request $request): RedirectResponse
    {
        $data = $request->validate(['scope' => ['required', Rule::in(['members', 'everyone'])]]);

        $count = $this->controls->forceLogout($data['scope'], $request->user(), $request->session());

        return back()->with('success', "{$count} account(s) were signed out. They can sign in again.");
    }

    public function maintenance(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'message' => ['nullable', 'string', 'max:300']]);

        $this->controls->setMaintenance((bool) $data['enabled'], $data['message'] ?? null, $request->user());

        return back()->with('success', $data['enabled'] ? 'Maintenance mode is on. Only people who manage the controls can use the app.' : 'Maintenance mode is off.');
    }

    public function postNotice(Request $request): RedirectResponse
    {
        $data = $request->validate(['notice' => ['required', 'string', 'min:3', 'max:'.GlobalControls::NOTICE_MAX]], ['notice.required' => 'Write the notice.']);

        $announced = $this->controls->postNotice($data['notice'], $request->boolean('announce'), $request->user());

        return back()->with('success', 'The notice is on every page.'.($announced ? ' It is also being sent to every member.' : ''));
    }

    public function clearNotice(Request $request): RedirectResponse
    {
        $this->controls->clearNotice($request->user());

        return back()->with('success', 'The notice was taken down.');
    }
}
