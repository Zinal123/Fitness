<?php

namespace App\Http\Controllers;

use App\Services\GlobalControls;
use Illuminate\View\View;

/** What a member sees while the gym has blocked all members (Global controls). */
class MembersClosedController extends Controller
{
    public function __invoke(GlobalControls $controls): View
    {
        return view('members-closed', ['message' => $controls->membersMessage()]);
    }
}
