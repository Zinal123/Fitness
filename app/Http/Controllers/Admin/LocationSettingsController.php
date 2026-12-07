<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\GymSettings;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Location and access": where the gym is, the radius of the geo-fence, what it is used for, and the limit on one visit.
 * Routes are guarded by "can:location.*".
 */
class LocationSettingsController extends Controller
{
    public function __construct(private GymSettings $settings)
    {
    }

    public function show(): View
    {
        return view('admin.location.edit', ['settings' => $this->settings->all()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('geo_enabled');

        $data = $request->validate([
            'latitude' => [$enabled ? 'required' : 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => [$enabled ? 'required' : 'nullable', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'between:20,5000'],
            'limit_minutes' => ['required', 'integer', 'between:0,720'],
            'alert_minutes' => ['required', 'integer', 'between:0,120'],
        ], [
            'latitude.required' => 'Set the gym\'s position (latitude) before switching the geo-fence on.',
            'longitude.required' => 'Set the gym\'s position (longitude) before switching the geo-fence on.',
        ]);

        if ((int) $data['limit_minutes'] > 0 && (int) $data['alert_minutes'] >= (int) $data['limit_minutes']) {
            return back()->withInput()->withErrors(['alert_minutes' => 'The warning has to come before the limit: use fewer minutes than the limit.']);
        }

        $before = $this->settings->all();

        $this->settings->setMany([
            'geo.enabled' => $enabled,
            'geo.latitude' => $data['latitude'] ?? null,
            'geo.longitude' => $data['longitude'] ?? null,
            'geo.radius_m' => (int) $data['radius_m'],
            'geo.videos_inside_only' => $request->boolean('videos_inside_only'),
            'geo.end_visit_outside' => $request->boolean('end_visit_outside'),
            'session.limit_minutes' => (int) $data['limit_minutes'],
            'session.alert_minutes' => (int) $data['alert_minutes'],
            'session.auto_checkout' => $request->boolean('auto_checkout'),
        ]);

        $changes = [];

        foreach ($this->settings->all() as $key => $value) {
            if (($before[$key] ?? null) !== $value) {
                $changes[$key] = [$before[$key] ?? null, $value];
            }
        }

        if ($changes) {
            Audit::record('location.updated', null, 'Location and access settings changed: '.implode(', ', array_keys($changes)), $changes);
        }

        return redirect()->route('admin.location.edit')->with('success', 'Saved.');
    }
}
