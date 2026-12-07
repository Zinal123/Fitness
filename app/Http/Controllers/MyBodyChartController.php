<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\Video;
use App\Services\ExerciseSuggester;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: the body chart. A member taps a muscle (on the drawing or in the list) and sees its exercises
 * from the library and, if they may watch videos, the published videos for it. Read-only.
 *
 * Only what the gym offers today is shown: shown muscle groups, active exercises, published videos. An exercise
 * that clashes with an injury or condition on the member's fitness profile is kept but marked, and listed last.
 * Guarded by "can:my_body_chart.view".
 */
class MyBodyChartController extends Controller
{
    /** How many videos the page shows before pointing to the video library. */
    private const VIDEO_LIMIT = 6;

    public function __invoke(Request $request, ExerciseSuggester $suggester): View
    {
        $me = $request->user();
        $options = MuscleGroup::options();
        $asked = $request->query('muscle');
        // A hidden or made-up group is ignored: the page then just asks to pick one.
        $selected = is_string($asked) && array_key_exists($asked, $options) ? $asked : null;

        $mayWatch = $me->can('my_videos.view');
        $exerciseCounts = Exercise::active()->selectRaw('muscle_group, count(*) as total')->groupBy('muscle_group')->pluck('total', 'muscle_group');

        $limitations = $me->fitnessProfile?->limitations ?? [];
        $exercises = collect();
        $videos = collect();
        $videoTotal = 0;

        if ($selected !== null) {
            $level = array_flip(array_keys(Exercise::DIFFICULTIES));

            $exercises = Exercise::active()->where('muscle_group', $selected)->get()
                ->map(fn (Exercise $e) => [
                    'exercise' => $e,
                    'cautions' => $suggester->cautionLabels($e, $limitations),
                ])
                // The ones to take care with go last; otherwise easiest first, then by name.
                ->sortBy(fn (array $row) => sprintf('%d-%02d-%s', $row['cautions'] === [] ? 0 : 1, $level[$row['exercise']->difficulty] ?? 99, mb_strtolower($row['exercise']->name)))
                ->values();

            if ($mayWatch) {
                $query = Video::published()->where('category', $selected);
                $videoTotal = (clone $query)->count();
                $videos = $query->withExists(['watches as watched' => fn ($q) => $q->where('customer_id', $me->id)])
                    ->orderByDesc('published_at')->orderByDesc('id')
                    ->limit(self::VIDEO_LIMIT)->get();
            }
        }

        return view('my-body-chart', [
            'groups' => MuscleGroup::grouped(),
            'options' => $options,
            'exerciseCounts' => $exerciseCounts,
            'selected' => $selected,
            'exercises' => $exercises,
            'videos' => $videos,
            'videoTotal' => $videoTotal,
            'hasLimitations' => $limitations !== [],
        ]);
    }
}
