<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationTemplate;
use Illuminate\Http\RedirectResponse;

/** Saved announcement texts. They are created from the announcement form ("save as template"); here they can be removed. */
class NotificationTemplateController extends Controller
{
    public function destroy(NotificationTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('success', "Template \"{$template->name}\" was deleted.");
    }
}
