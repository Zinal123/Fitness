<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GymRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The gym rules members read. Authorised through GymRulePolicy ("rules.*"). Deleting a rule keeps the penalties issued under it. */
class GymRuleController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(GymRule::class, 'rule');
    }

    public function index(): View
    {
        return view('admin.rules.index', ['rules' => GymRule::query()->ordered()->withCount('penalties')->get()]);
    }

    public function create(): View
    {
        return view('admin.rules.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = GymRule::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.rules.index')->with('success', "Rule \"{$rule->title}\" added.");
    }

    public function edit(GymRule $rule): View
    {
        return view('admin.rules.edit', compact('rule'));
    }

    public function update(Request $request, GymRule $rule): RedirectResponse
    {
        $rule->update($this->validated($request));

        return redirect()->route('admin.rules.index')->with('success', "Rule \"{$rule->title}\" updated.");
    }

    public function destroy(GymRule $rule): RedirectResponse
    {
        $rule->delete();

        return redirect()->route('admin.rules.index')->with('success', "Rule \"{$rule->title}\" deleted. Penalties already issued under it keep its title.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'body' => ['required', 'string', 'min:3', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
