@extends('layouts.admin')
@section('title', 'Payment '.$payment->order_no)
@section('content')
@php
    $ist = fn ($d) => $d?->timezone('Asia/Kolkata')->format('d M Y h:i:s A') ?? '–';
    $u = $payment->application?->user;
@endphp
<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <h5 class="card-title mb-0">Transaction</h5>
                    <div class="d-flex gap-2">
                        @if ($payment->isSuccess())
                            <a class="btn btn-sm btn-primary" href="{{ route('admin.payments.receipt', $payment) }}" target="_blank" rel="noopener"><i class="fas fa-receipt me-1"></i>Receipt</a>
                        @else
                            <form method="POST" action="{{ route('admin.payments.check', $payment) }}">@csrf<button class="btn btn-sm btn-warning" type="submit"><i class="fas fa-sync me-1"></i>Check with {{ $payment->gatewayLabel() }}</button></form>
                        @endif
                    </div>
                </div>
                <table class="table table-sm">
                    <tr><th>Order no.</th><td>{{ $payment->order_no }}</td></tr>
                    <tr><th>Status</th><td>{{ ucfirst($payment->status) }} @if ($payment->is_duplicate)<span class="badge badge-warning">Duplicate – refund review</span>@endif</td></tr>
                    <tr><th>Purpose</th><td>{{ $payment->purposeLabel() }}</td></tr>
                    <tr><th>Amount</th><td>₹{{ number_format((float) $payment->amount, 2) }}</td></tr>
                    <tr><th>Items</th><td>@foreach ($payment->items as $i){{ $i['label'] }} (₹{{ $i['amount'] }})@if (! $loop->last), @endif @endforeach</td></tr>
                    <tr><th>Receipt no.</th><td>{{ $payment->receipt_no ?: '–' }}</td></tr>
                    <tr><th>Gateway</th><td>{{ $payment->gatewayLabel() }}</td></tr>
                    <tr><th>Gateway ref.</th><td>{{ $payment->gateway_ref ?: '–' }}</td></tr>
                    <tr><th>Bank ref.</th><td>{{ $payment->bank_ref ?: '–' }}</td></tr>
                    <tr><th>Mode</th><td>{{ $payment->pay_mode ?: '–' }}</td></tr>
                    <tr><th>Gateway status</th><td>{{ $payment->gateway_status ?: '–' }} {{ $payment->gateway_reason }}</td></tr>
                    <tr><th>Initiated</th><td>{{ $ist($payment->created_at) }} from {{ $payment->initiated_ip }}</td></tr>
                    <tr><th>Paid</th><td>{{ $ist($payment->paid_at) }}</td></tr>
                    <tr><th>Last checked with gateway</th><td>{{ $ist($payment->last_checked_at) }} ({{ $payment->check_count }} checks)</td></tr>
                    @if ($payment->refund_status)
                        <tr><th>Refund</th><td><strong>{{ $payment->refundLabel() }}</strong> ₹{{ number_format((float) $payment->refund_amount, 2) }}@if ($payment->refund_ref), ref. {{ $payment->refund_ref }}@endif<br><span class="small text-muted">{{ $payment->refund_remarks }} · {{ $ist($payment->refunded_at ?? $payment->refund_initiated_at) }} by {{ $payment->refundBy?->name }}</span></td></tr>
                    @endif
                </table>
                @if ($payment->isSuccess())
                    <details class="border rounded p-2" @if ($errors->hasAny(['refund_status', 'refund_amount', 'refund_ref', 'refund_remarks'])) open @endif>
                        <summary class="fw-bold">{{ $payment->refund_status ? 'Update refund' : 'Record a refund' }}</summary>
                        <p class="small text-muted mt-2 mb-2">Refund the money through {{ $payment->gatewayLabel() }} or the bank first, then record it here. The candidate sees it on their payment history.</p>
                        <form method="POST" action="{{ route('admin.payments.refund', $payment) }}">
                            @csrf
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small" for="refund_status">Status</label>
                                    <select class="form-select form-select-sm" name="refund_status" id="refund_status" required>
                                        @foreach (\App\Models\Payment::REFUND_STATUSES as $k => $label)<option value="{{ $k }}" @selected(old('refund_status', $payment->refund_status) === $k)>{{ $label }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small" for="refund_amount">Amount (₹)</label>
                                    <input class="form-control form-control-sm @error('refund_amount') is-invalid @enderror" type="number" step="0.01" min="1" max="{{ $payment->amount }}" name="refund_amount" id="refund_amount" value="{{ old('refund_amount', $payment->refund_amount ?? $payment->amount) }}" required>
                                    @error('refund_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small" for="refund_ref">Refund reference</label>
                                    <input class="form-control form-control-sm @error('refund_ref') is-invalid @enderror" name="refund_ref" id="refund_ref" maxlength="100" value="{{ old('refund_ref', $payment->refund_ref) }}">
                                    @error('refund_ref')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small" for="refund_remarks">Reason / remarks</label>
                                    <input class="form-control form-control-sm @error('refund_remarks') is-invalid @enderror" name="refund_remarks" id="refund_remarks" maxlength="500" value="{{ old('refund_remarks', $payment->refund_remarks ?? ($payment->is_duplicate ? 'Duplicate payment' : '')) }}" required>
                                    @error('refund_remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <button class="btn btn-sm btn-dark mt-2" type="submit"><i class="fas fa-undo me-1"></i>Save refund</button>
                        </form>
                    </details>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h5 class="card-title">Applicant</h5>
                <table class="table table-sm">
                    <tr><th>Name</th><td>{{ $u?->name }}</td></tr>
                    <tr><th>Application no.</th><td>{{ $payment->application?->application_no }}</td></tr>
                    <tr><th>CUET no.</th><td>{{ $u?->cuet_no }}</td></tr>
                    <tr><th>Email</th><td>{{ $u?->email }}</td></tr>
                    <tr><th>Mobile</th><td>{{ $u?->mobile }}</td></tr>
                    <tr><th>Application fee paid</th><td>{{ $ist($payment->application?->fee_paid_at) }}</td></tr>
                </table>
            </div>
        </div>
        <div class="card">
            <div class="card-body">
                <h5 class="card-title">History</h5>
                <ul class="list-unstyled small mb-0">
                    @foreach ($payment->events as $e)
                        <li class="border-bottom py-2">
                            <strong>{{ $ist($e->created_at) }}</strong> · {{ str_replace('_', ' ', $e->source) }}
                            @if ($e->status)<span class="badge badge-secondary">{{ $e->status }}</span>@endif
                            @if ($e->admin) by {{ $e->admin->name }}@endif
                            <br><span class="text-muted">{{ $e->detail }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</div>
<a href="{{ route('admin.payments.index') }}" class="btn btn-outline-secondary btn-sm">Back to payments</a>
@endsection
