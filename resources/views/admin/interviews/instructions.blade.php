@extends('layouts.admin')
@section('title', 'Interview Instructions')
@section('content')
<div class="mb-3"><a href="{{ route('admin.interviews.index') }}" class="btn btn-outline-secondary btn-sm">Back to interviews</a></div>
<div class="card" style="max-width: 980px"><div class="card-body">
    <p class="small text-muted">These instructions are printed below the interview details on every call letter, on the applicant's dashboard and in the call letter email. Write one instruction per line. Changes show on call letters already issued as well.</p>
    <form method="POST" action="{{ route('admin.interviews.instructions.save') }}">
        @csrf @method('PUT')
        <div class="row g-4">
            @foreach ($modes as $key => $label)
                <div class="col-lg-6">
                    <label class="form-label fw-bold" for="{{ $key }}">{{ $label }}</label>
                    <textarea class="form-control @error($key) is-invalid @enderror" id="{{ $key }}" name="{{ $key }}" rows="14" maxlength="5000" required>{{ old($key, $texts[$key]) }}</textarea>
                    @error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">{{ $key === 'online' ? 'Shown when call letters are issued as "Online". The meeting link is printed above these instructions.' : 'Shown when call letters are issued as "In person".' }}</div>
                </div>
            @endforeach
        </div>
        <button class="btn btn-primary mt-3" type="submit">Save instructions</button>
    </form>
</div></div>
@endsection
