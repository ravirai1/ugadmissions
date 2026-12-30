<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PrintLog;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentService;
use App\Support\ApplicantExport;
use App\Support\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index(Request $request)
    {
        $wait = now()->subMinutes(config('payment.status_check_after_minutes'));

        return view('admin.payments.index', [
            'payments' => $this->filtered($request)->with('application.user')->latest('id')->paginate(25)->withQueryString(),
            'stats' => [
                'collected' => (float) Payment::where('status', Payment::SUCCESS)->sum('amount'),
                'success' => Payment::where('status', Payment::SUCCESS)->count(),
                'today' => (float) Payment::where('status', Payment::SUCCESS)->whereDate('paid_at', today())->sum('amount'),
                'unconfirmed' => Payment::whereIn('status', [Payment::INITIATED, Payment::PENDING])->where('created_at', '<=', $wait)->count(),
                'failed' => Payment::where('status', Payment::FAILED)->count(),
                'duplicates' => Payment::where('is_duplicate', true)->count(),
                'refunded' => (float) Payment::where('refund_status', Payment::REFUNDED)->sum('refund_amount'),
                'refunds' => Payment::whereNotNull('refund_status')->count(),
            ],
            'purposes' => Payment::PURPOSES,
            'gatewayLabels' => GatewayManager::LABELS,
            'byGateway' => Payment::where('status', Payment::SUCCESS)->selectRaw('gateway, count(*) as n, sum(amount) as total')->groupBy('gateway')->get()->keyBy('gateway'),
        ]);
    }

    public function show(Payment $payment)
    {
        return view('admin.payments.show', ['payment' => $payment->load('application.user', 'events.admin')]);
    }

    /** "Check with gateway" for one payment (any time, unlike applicants who wait 45 minutes). */
    public function check(Request $request, Payment $payment)
    {
        $before = $payment->status;
        $payment = $this->payments->check($payment, 'admin', $request->user('admin'), $request->ip());
        AuditLog::record('payment.check', $payment, ['from' => $before, 'to' => $payment->status]);

        return back()->with('status', "{$payment->order_no}: ".match ($payment->status) {
            Payment::SUCCESS => "confirmed as paid. Receipt {$payment->receipt_no}.",
            Payment::FAILED => $payment->gatewayLabel().' reports the payment as not successful.',
            default => $payment->gatewayLabel().' has not confirmed this payment yet.',
        });
    }

    /** Re-check every unconfirmed payment older than the wait period (up to 100 per click). */
    public function checkPending(Request $request)
    {
        $list = Payment::whereIn('status', [Payment::INITIATED, Payment::PENDING])
            ->where('created_at', '<=', now()->subMinutes(config('payment.status_check_after_minutes')))
            ->orderBy('id')->limit(100)->get();

        $ok = 0;
        foreach ($list as $p) {
            $ok += $this->payments->check($p, 'admin', $request->user('admin'), $request->ip())->isSuccess() ? 1 : 0;
        }
        AuditLog::record('payment.check_pending', null, ['checked' => $list->count(), 'confirmed' => $ok]);

        return back()->with('status', "Checked {$list->count()} unconfirmed payment(s) with the gateways; {$ok} confirmed as paid and receipts generated.");
    }

    public function receipt(Payment $payment)
    {
        abort_unless($payment->isSuccess(), 404);
        PrintLog::record('receipt', $payment->application, ['receipt_no' => $payment->receipt_no]);

        return view('payment.receipt', ['payment' => $payment->load('application.user'), 'back' => route('admin.payments.show', $payment)]);
    }

    /** CSV (opens in Excel) of the filtered list. */
    public function export(Request $request): StreamedResponse
    {
        AuditLog::record('payment.export', null, $request->only('status', 'gateway', 'purpose', 'q', 'from', 'to', 'duplicates', 'refunds'));
        $payments = $this->filtered($request)->with(collect(ApplicantExport::WITH)->map(fn ($r) => 'application.'.$r)->all())->orderBy('id')->get();

        $rows = $payments->map(fn (Payment $p) => array_merge([
            $p->order_no, (string) $p->receipt_no, $p->gatewayLabel(), $p->purposeLabel(), (float) $p->amount, $p->status, $p->is_duplicate ? 'Yes' : 'No',
            (string) $p->gateway_ref, (string) $p->bank_ref, (string) $p->pay_mode, ApplicantExport::istTime($p->created_at), ApplicantExport::istTime($p->paid_at),
            (string) $p->refundLabel(), $p->refund_status ? (float) $p->refund_amount : '', (string) $p->refund_ref, ApplicantExport::istTime($p->refunded_at ?? $p->refund_initiated_at), (string) $p->refund_remarks,
        ], ApplicantExport::row($p->application)));

        $totals = $payments->where('status', Payment::SUCCESS)->where('is_duplicate', false)
            ->groupBy(fn ($p) => $p->gatewayLabel().' | '.$p->purposeLabel())
            ->map(fn ($g, $k) => [...explode(' | ', $k), $g->count(), (float) $g->sum('amount')])->sortKeys()->values()->all();

        return Excel::download('payments-'.now('Asia/Kolkata')->format('Ymd-Hi').'.xlsx', [
            'Payments' => [
                'headers' => array_merge(['Order no', 'Receipt no', 'Gateway', 'Purpose', 'Amount (Rs)', 'Status', 'Duplicate', 'Gateway ref', 'Bank ref', 'Mode', 'Initiated (IST)', 'Paid (IST)', 'Refund status', 'Refund amount (Rs)', 'Refund ref', 'Refund date (IST)', 'Refund remarks'], ApplicantExport::HEADERS),
                'rows' => $rows,
            ],
            'Totals (successful)' => ['headers' => ['Gateway', 'Purpose', 'Payments', 'Amount (Rs)'], 'rows' => $totals],
            ...ApplicantExport::breakdowns($payments->where('status', Payment::SUCCESS)->pluck('application')),
        ]);
    }

    /**
     * Refund register. Refunds are paid from the bank by Accounts (gateway refund or NEFT); here they record it so
     * the candidate sees it on their payment history. Only a successful payment can be refunded.
     */
    public function refund(Request $request, Payment $payment)
    {
        abort_unless($payment->isSuccess(), 422, 'Only a successful payment can be refunded.');
        $data = $request->validate([
            'refund_status' => ['required', 'in:'.implode(',', array_keys(Payment::REFUND_STATUSES))],
            'refund_amount' => ['required', 'numeric', 'min:1', 'max:'.$payment->amount],
            'refund_ref' => ['required_if:refund_status,'.Payment::REFUNDED, 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\/\-_.]+$/'],
            'refund_remarks' => ['required', 'string', 'min:5', 'max:500'],
        ], ['refund_ref.required_if' => 'Enter the bank / gateway refund reference.', 'refund_ref.regex' => 'Use letters, digits and / - _ . only.']);

        $before = $payment->only('refund_status', 'refund_amount', 'refund_ref');
        $payment->forceFill($data + [
            'refund_by' => $request->user('admin')->id,
            'refund_initiated_at' => $payment->refund_initiated_at ?? now(),
            'refunded_at' => $data['refund_status'] === Payment::REFUNDED ? ($payment->refunded_at ?? now()) : null,
        ])->save();
        AuditLog::record('payment.refund', $payment, ['before' => $before, 'after' => $payment->only('refund_status', 'refund_amount', 'refund_ref')]);

        return back()->with('status', "{$payment->order_no}: ".strtolower($payment->refundLabel()).' recorded.');
    }

    private function filtered(Request $request): Builder
    {
        $q = Payment::query();

        if ($s = $request->query('status')) {
            $s === 'unconfirmed'
                ? $q->whereIn('status', [Payment::INITIATED, Payment::PENDING])
                : $q->where('status', $s);
        }
        if (($g = $request->query('gateway')) && isset(GatewayManager::LABELS[$g])) {
            $q->where('gateway', $g);
        }
        if (($p = $request->query('purpose')) && isset(Payment::PURPOSES[$p])) {
            $q->where('purpose', $p);
        }
        if ($request->boolean('duplicates')) {
            $q->where('is_duplicate', true);
        }
        if ($request->boolean('refunds')) {
            $q->whereNotNull('refund_status');
        }
        if ($from = $request->date('from', 'Y-m-d', 'Asia/Kolkata')) {
            $q->where('created_at', '>=', $from->startOfDay()->setTimezone('UTC'));
        }
        if ($to = $request->date('to', 'Y-m-d', 'Asia/Kolkata')) {
            $q->where('created_at', '<=', $to->endOfDay()->setTimezone('UTC'));
        }
        if ($term = trim((string) $request->query('q'))) {
            $q->where(function (Builder $w) use ($term) {
                $w->where('order_no', $term)->orWhere('receipt_no', $term)->orWhere('gateway_ref', $term)->orWhere('bank_ref', $term)
                    ->orWhereHas('application', fn ($a) => $a->where('application_no', $term)
                        ->orWhereHas('user', fn ($u) => $u->where('email', $term)->orWhere('cuet_no', $term)->orWhere('mobile', $term)->orWhere('name', 'like', '%'.addcslashes($term, '%_\\').'%')));
            });
        }

        return $q;
    }
}
