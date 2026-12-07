<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Staff view of money received: a searchable list and the printable receipt for each payment.
 */
class PaymentController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Payment::class, 'payment');
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        $query = Payment::query()
            ->visibleToStaff()
            ->when(in_array($request->query('status'), [Payment::STATUS_PAID, Payment::STATUS_FAILED], true), fn ($q) => $q->where('status', $request->query('status')))
            ->when(array_key_exists((string) $request->query('method'), Payment::METHODS), fn ($q) => $q->where('method', $request->query('method')))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->endOfDay()))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $q->where(fn ($w) => $w
                    ->where('receipt_number', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)));
            });

        // Totals follow the filters but count only money actually received.
        $received = (clone $query)->where('status', Payment::STATUS_PAID);

        return view('admin.payments.index', [
            'payments' => $query->with(['customer', 'plan', 'refunds'])->latest('id')->paginate(15)->withQueryString(),
            'total' => (float) $received->sum('amount'),
            // Money paid back against the payments listed (whenever the refund was made).
            'refunded' => (float) Refund::whereIn('payment_id', (clone $received)->select('payments.id'))->sum('amount'),
            'count' => $received->count(),
            'byMethod' => (clone $received)->selectRaw('method, sum(amount) as total')->groupBy('method')->pluck('total', 'method'),
        ]);
    }

    public function show(Payment $payment): View
    {
        return view('admin.payments.show', ['payment' => $payment->load(['customer', 'plan', 'membership', 'receiver', 'refunds.staff'])]);
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return filled($value) ? Carbon::parse((string) $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
