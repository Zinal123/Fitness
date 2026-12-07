<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BodyPart;
use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\Video;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The body chart: the body parts and the muscle groups mapped to them. Exercises and videos pick a muscle group from here.
 * Routes are guarded by "can:body_chart.*". Everything is on one page; each row edits in place.
 */
class BodyChartController extends Controller
{
    public function index(): View
    {
        return view('admin.body-chart.index', [
            'parts' => BodyPart::query()->with('muscleGroups')->orderBy('sort_order')->orderBy('name')->get(),
            'unassigned' => MuscleGroup::query()->whereNull('body_part_id')->orderBy('sort_order')->orderBy('label')->get(),
            'allParts' => BodyPart::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'exerciseCounts' => Exercise::query()->selectRaw('muscle_group, count(*) as total')->groupBy('muscle_group')->pluck('total', 'muscle_group'),
            'videoCounts' => Video::query()->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category'),
        ]);
    }

    // ---- body parts -----------------------------------------------------------------------------------------

    public function storePart(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('body_parts', 'name')],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
        ]);

        $part = BodyPart::create(['name' => trim($data['name']), 'sort_order' => $data['sort_order'] ?? 0, 'is_active' => true]);

        return back()->with('success', "Body part \"{$part->name}\" added.");
    }

    public function updatePart(Request $request, BodyPart $part): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('body_parts', 'name')->ignore($part->id)],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
        ]);

        $part->update(['name' => trim($data['name']), 'sort_order' => $data['sort_order'] ?? 0, 'is_active' => $request->boolean('is_active')]);

        return back()->with('success', "Body part \"{$part->name}\" saved.");
    }

    public function destroyPart(BodyPart $part): RedirectResponse
    {
        if ($part->muscleGroups()->exists()) {
            throw ValidationException::withMessages(['body_part' => "\"{$part->name}\" still has muscle groups. Move or remove them first, or hide the body part instead."]);
        }

        $part->delete();

        return back()->with('success', "Body part \"{$part->name}\" deleted.");
    }

    // ---- muscle groups --------------------------------------------------------------------------------------

    public function storeMuscle(Request $request): RedirectResponse
    {
        $data = $this->validatedMuscle($request);

        $group = MuscleGroup::create([
            'key' => $this->newKey($data['label']),
            'label' => trim($data['label']),
            'body_part_id' => $data['body_part_id'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => true,
            'is_system' => false,
        ]);

        return back()->with('success', "Muscle group \"{$group->label}\" added.");
    }

    public function updateMuscle(Request $request, MuscleGroup $muscle): RedirectResponse
    {
        $data = $this->validatedMuscle($request);

        // The key is what exercises and videos store, so only the label, the body part, the position and the switch change.
        $muscle->update([
            'label' => trim($data['label']),
            'body_part_id' => $data['body_part_id'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Muscle group \"{$muscle->label}\" saved.");
    }

    public function destroyMuscle(MuscleGroup $muscle): RedirectResponse
    {
        if ($muscle->is_system) {
            throw ValidationException::withMessages(['muscle' => "\"{$muscle->label}\" is one of the built-in groups and cannot be deleted. Hide it instead."]);
        }

        $exercises = Exercise::where('muscle_group', $muscle->key)->count();
        $videos = Video::where('category', $muscle->key)->count();

        if ($exercises + $videos > 0) {
            throw ValidationException::withMessages(['muscle' => "\"{$muscle->label}\" is used by {$exercises} exercise(s) and {$videos} video(s). Hide it instead, or move them to another group first."]);
        }

        $muscle->delete();

        return back()->with('success', "Muscle group \"{$muscle->label}\" deleted.");
    }

    /** @return array<string, mixed> */
    private function validatedMuscle(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'body_part_id' => ['nullable', 'integer', Rule::exists('body_parts', 'id')],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
        ]);
    }

    /** A short, unique, stable key made from the label (a label with no latin letters gets a generated one). */
    private function newKey(string $label): string
    {
        $base = Str::limit(Str::slug($label, '_'), MuscleGroup::KEY_LENGTH - 3, '');
        $base = $base !== '' ? $base : 'group_'.bin2hex(random_bytes(2));

        $key = $base;

        for ($i = 2; MuscleGroup::where('key', $key)->exists(); $i++) {
            $key = $base.'_'.$i;
        }

        return $key;
    }
}
