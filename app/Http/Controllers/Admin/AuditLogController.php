<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Read-only view of the audit log. Guarded by "can:audit.view" (see routes/web.php).
 * Entries cannot be edited or deleted from here.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $action = (string) $request->query('action');
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        $logs = AuditLog::query()
            ->with('actor')
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $q->where(fn ($w) => $w
                    ->where('description', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhereHas('actor', fn ($a) => $a->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'actions' => AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action'),
        ]);
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', (string) $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
