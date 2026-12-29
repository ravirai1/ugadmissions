@extends('layouts.frontend')
@section('title', 'Resend Verification Email')
@section('page_title', 'Resend Verification Email')
@section('content')
<div class="container auth-card">
    <div class="card p-4">
        @if (session('status'))<div class="alert alert-success small">{{ session('status') }}</div>@endif
        <p class="text-muted">Enter the email you registered with and we will send a new link to verify your account.</p>
        <form method="POST" action="{{ route('verification.resend.send') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label" for="email">Registered email</label>
                <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" maxlength="150" required autofocus>
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @include('partials.captcha')
            <button type="submit" class="btn btn-primary w-100 py-2">Resend Verification Link</button>
        </form>
        <ul class="small text-muted mt-3 mb-0 ps-3">
            <li>Look in your spam or junk folder, and search for mail from {{ config('mail.from.address') }}.</li>
            <li>The link works for 60 minutes.</li>
            <li>If the email address itself was wrong, register again with the correct one, or <a href="{{ route('help.query') }}">send us a query</a>.</li>
        </ul>
        <p class="text-center mt-3 mb-0"><a href="{{ route('login') }}">Back to login</a></p>
    </div>
</div>
@endsection
