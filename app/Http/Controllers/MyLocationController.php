<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Services\GeoFence;
use App\Services\SessionLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Customer portal: the page (or the app) reports where the member is, and the server says if that is inside the gym's boundary.
 *
 *  - inside: the member may watch training videos for a few minutes (when the gym limits videos to the gym);
 *  - outside during a visit: the visit is closed and the member is logged out (when the gym turned that on).
 *
 * The position is judged and forgotten. It is never stored.
 */
class MyLocationController extends Controller
{
    public function __invoke(Request $request, GeoFence $fence, SessionLimits $limits): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'between:0,1000000'],
        ]);

        if (! $fence->configured()) {
            return response()->json(['state' => 'off']);
        }

        $result = $fence->check((float) $data['lat'], (float) $data['lng'], isset($data['accuracy']) ? (float) $data['accuracy'] : null);
        $member = $request->user();

        if ($result['state'] === GeoFence::INSIDE) {
            $request->session()->put('geo.inside_until', now()->addMinutes(GeoFence::PASS_MINUTES)->timestamp);

            return response()->json(['state' => GeoFence::INSIDE, 'distance' => $result['distance']]);
        }

        if ($result['state'] === GeoFence::UNKNOWN) {
            return response()->json(['state' => GeoFence::UNKNOWN, 'distance' => $result['distance']]);
        }

        // Clearly outside.
        $request->session()->forget('geo.inside_until');

        $visit = $fence->watching($member) ? Attendance::inside()->where('customer_id', $member->id)->latest('checked_in_at')->first() : null;

        if ($visit) {
            $limits->close($visit, now(), SessionLimits::REASON_LEFT_AREA);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['state' => GeoFence::OUTSIDE, 'distance' => $result['distance'], 'ended' => true, 'redirect' => route('login')]);
        }

        return response()->json(['state' => GeoFence::OUTSIDE, 'distance' => $result['distance'], 'ended' => false]);
    }
}
