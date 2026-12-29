@extends('layouts.admin')
@section('title', 'Fees & Payment Gateways')
@section('content')
<div class="card" style="max-width: 640px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.settings.fees.update') }}">
            @csrf @method('PUT')
            @foreach ($labels as $key => $label)
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-7 col-form-label" for="{{ $key }}">{{ $label }}</label>
                    <div class="col-sm-5">
                        <div class="input-group">
                            <span class="input-group-text">₹</span>
                            <input type="number" min="0" max="100000" class="form-control @error($key) is-invalid @enderror" id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $fees[$key]) }}" required>
                        </div>
                    </div>
                </div>
            @endforeach
            <p class="small text-muted">New fees apply to payments started after saving. Payments already started keep the amount shown to the applicant at that time. Every change is recorded in the audit log.</p>
            <button class="btn btn-primary" type="submit">Save fees</button>
        </form>
    </div>
</div>

<div class="card" style="max-width: 640px">
    <div class="card-header"><div class="card-title">Payment gateways</div></div>
    <div class="card-body">
        @error('gateways')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
        <form method="POST" action="{{ route('admin.settings.gateways.update') }}">
            @csrf @method('PUT')
            @foreach ($available as $g => $info)
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="gw-{{ $g }}" name="gateways[]" value="{{ $g }}" @checked($info['on'])>
                    <label class="form-check-label" for="gw-{{ $g }}">{{ $info['label'] }} @if ($info['fake'])<span class="badge bg-warning text-dark ms-1">Test mode</span>@endif</label>
                </div>
            @endforeach
            @foreach ($notConfigured as $g)
                <p class="small text-muted mb-2">{{ \App\Services\Payments\GatewayManager::label($g) }} is not set up on this server (add it to PAYMENT_GATEWAYS).</p>
            @endforeach
            <p class="small text-muted">Applicants choose between the gateways switched on here. Switch one off if it is having an outage; payments already started through it are still checked and completed. Keep at least one on.</p>
            <button class="btn btn-primary" type="submit">Save gateways</button>
        </form>
    </div>
</div>
@endsection
