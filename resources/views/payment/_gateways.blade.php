{{-- Choice of payment gateway inside a pay form. $gateways: enabled gateway names; $idp: unique prefix for ids. --}}
@php $gws = $gateways ?? []; $idp = $idp ?? 'gw'; @endphp
@if (count($gws) > 1)
    <fieldset class="mb-3">
        <legend class="form-label small fw-bold mb-1">Pay through</legend>
        @foreach ($gws as $i => $g)
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="gateway" id="{{ $idp }}-{{ $g }}" value="{{ $g }}" @checked(old('gateway', $gws[0]) === $g) required>
                <label class="form-check-label" for="{{ $idp }}-{{ $g }}">{{ \App\Services\Payments\GatewayManager::label($g) }}</label>
            </div>
        @endforeach
        <div class="form-text">Both accept net banking, debit and credit cards and UPI. If one is not working, try the other.</div>
    </fieldset>
@elseif (count($gws) === 1)
    <input type="hidden" name="gateway" value="{{ $gws[0] }}">
@else
    <div class="alert alert-warning small">Online payment is paused for a short while. Please try again later.</div>
@endif
