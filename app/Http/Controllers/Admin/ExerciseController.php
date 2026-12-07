<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ExerciseRequest;
use App\Models\Exercise;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExerciseController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Exercise::class, 'exercise');
    }

    public function index(Request $request): View
    {
        $exercises = Exercise::query()
            ->withCount('scheduledExercises')
            ->search($request->query('search'))
            ->when($request->query('muscle_group'), fn ($q, $group) => $q->where('muscle_group', $group))
            ->when($request->query('status') === 'active', fn ($q) => $q->active())
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('admin.exercises.index', compact('exercises'));
    }

    public function create(): View
    {
        return view('admin.exercises.create');
    }

    public function store(ExerciseRequest $request): RedirectResponse
    {
        $exercise = Exercise::create($this->tagged($request));

        return redirect()->route('admin.exercises.index')->with('success', "Exercise {$exercise->name} added.");
    }

    public function show(Exercise $exercise): RedirectResponse
    {
        return redirect()->route('admin.exercises.index', ['search' => $exercise->name]);
    }

    public function edit(Exercise $exercise): View
    {
        return view('admin.exercises.edit', compact('exercise'));
    }

    public function update(ExerciseRequest $request, Exercise $exercise): RedirectResponse
    {
        $exercise->update($this->tagged($request));

        return redirect()->route('admin.exercises.index')->with('success', "Exercise {$exercise->name} updated.");
    }

    public function destroy(Exercise $exercise): RedirectResponse
    {
        // Customers' schedules depend on it: deactivate instead of deleting.
        if ($exercise->scheduledExercises()->exists()) {
            return back()->with('error', "{$exercise->name} is part of customer schedules. Mark it inactive instead of deleting it.");
        }

        $exercise->delete();

        return redirect()->route('admin.exercises.index')->with('success', "Exercise {$exercise->name} deleted.");
    }

    /**
     * Validated data, with the tag lists set explicitly when the form was submitted
     * (unticked checkboxes are simply absent from the request).
     *
     * @return array<string, mixed>
     */
    private function tagged(ExerciseRequest $request): array
    {
        $data = $request->validated();

        if ($request->has('intensity')) {
            $data['goals'] = array_values($request->input('goals', []));
            $data['avoid_for'] = array_values($request->input('avoid_for', []));
        }

        return $data;
    }
}
