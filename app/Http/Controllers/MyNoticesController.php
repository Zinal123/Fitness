<?php

namespace App\Http\Controllers;

use App\Models\MemberNotice;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: "Notifications", the notices the app sent me. Opening the page marks the ones shown as read.
 * Guarded by "can:my_notices.view".
 */
class MyNoticesController extends Controller
{
    public function __invoke(Request $request): View
    {
        $notices = MemberNotice::query()
            ->where('user_id', $request->user()->id)
            ->latest('notified_at')->latest('id')
            ->paginate(20);

        // What was new when the page opened is still shown as new; only the next visit sees it as read.
        $newIds = $notices->getCollection()->whereNull('read_at')->pluck('id');

        MemberNotice::whereIn('id', $newIds)->update(['read_at' => now()]);

        return view('my-notices', ['notices' => $notices, 'newIds' => $newIds->all()]);
    }
}
