@extends('layouts.frontend')
@section('title', 'Track your query')
@section('page_title', 'Track Your Query')
@section('content')
<div class="container" style="max-width: 560px">
    <form method="POST" action="{{ route('help.track.find') }}" class="p-4 border">
        @csrf
        <p class="small text-muted">Enter the query number from your acknowledgement email (for example HD2700012) and the email address you used.</p>
        <div class="mb-3">
            <label class="form-label" for="ticket_no">Query number <span class="req">*</span></label>
            <input class="form-control @error('ticket_no') is-invalid @enderror" id="ticket_no" name="ticket_no" maxlength="20" value="{{ old('ticket_no') }}" required>
            @error('ticket_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label class="form-label" for="email">Email <span class="req">*</span></label>
            <input type="email" class="form-control" id="email" name="email" maxlength="150" value="{{ old('email') }}" required>
        </div>
        <button class="btn btn-primary px-4">Check status</button>
        <a href="{{ route('help.query') }}" class="btn btn-link">Send a new query</a>
    </form>
</div>
@endsection
