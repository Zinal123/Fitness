<?php

namespace App\Http\Controllers;

use Illuminate\Database\DatabaseManager;
use Illuminate\Http\JsonResponse;

/**
 * Public "is the site alive?" check for uptime monitors and load balancers.
 * Reveals nothing but ok / not ok.
 */
class HealthController extends Controller
{
    public function __invoke(DatabaseManager $db): JsonResponse
    {
        try {
            $db->select('select 1');
        } catch (\Throwable) {
            return response()->json(['status' => 'unavailable'], 503);
        }

        return response()->json(['status' => 'ok']);
    }
}
