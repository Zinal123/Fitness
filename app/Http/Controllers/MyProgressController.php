<?php

namespace App\Http\Controllers;

use App\Models\BodyMeasurement;
use App\Services\ProgressReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Customer portal: log weight and body measurements and watch them change. A customer only ever sees and edits their own rows.
 */
class MyProgressController extends Controller
{
    public function index(Request $request): View
    {
        return view('my-progress', ProgressReport::for($request->user(), $request->query('metric')));
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = [
            'measured_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.now()->subYears(5)->toDateString()],
            'notes' => ['nullable', 'string', 'max:255'],
        ];

        foreach (BodyMeasurement::FIELDS as $field => $meta) {
            $rules[$field] = ['nullable', 'numeric', 'between:'.$meta['min'].','.$meta['max'], 'decimal:0,1'];
        }

        $data = $request->validate($rules);

        $values = collect(BodyMeasurement::FIELDS)->keys()->mapWithKeys(fn ($f) => [$f => $data[$f] ?? null])->all();

        if (collect($values)->filter(fn ($v) => $v !== null)->isEmpty()) {
            return back()->withInput()->withErrors(['weight_kg' => 'Enter at least one figure (for example your weight).']);
        }

        $measurement = BodyMeasurement::updateOrCreate(
            ['customer_id' => $request->user()->id, 'measured_on' => $data['measured_on']],
            $values + ['notes' => $data['notes'] ?? null],
        );

        return redirect()->route('my-progress')->with('success', $measurement->wasRecentlyCreated
            ? 'Saved. Keep it up!'
            : 'Updated the entry for that day.');
    }

    public function destroy(Request $request, BodyMeasurement $measurement): RedirectResponse
    {
        abort_unless($measurement->customer_id === $request->user()->id, 404);

        $measurement->delete();

        return back()->with('success', 'Entry deleted.');
    }
}
