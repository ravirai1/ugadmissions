@extends('layouts.frontend')
@section('title', 'Query '.$ticket->ticket_no)
@section('page_title', 'Query Status')
@section('content')
<div class="container" style="max-width: 820px">
    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    <div class="p-4 border mb-4">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h5 class="mb-0">{{ $ticket->subject }}</h5>
            <span class="badge ms-auto {{ ['open' => 'bg-warning text-dark', 'answered' => 'bg-success', 'closed' => 'bg-secondary'][$ticket->status] ?? 'bg-secondary' }}">{{ $ticket->publicStatus() }}</span>
        </div>
        <p class="small text-muted mb-0">Query no. <strong>{{ $ticket->ticket_no }}</strong> · sent {{ $ticket->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} · {{ $ticket->email }}</p>
    </div>

    @foreach ($ticket->messages as $m)
        <div class="p-3 mb-3 border {{ $m->sender === 'staff' ? 'bg-light border-success' : '' }}" style="{{ $m->sender === 'staff' ? 'border-left: 4px solid var(--bs-success) !important' : '' }}">
            <div class="small text-muted mb-1"><strong class="{{ $m->sender === 'staff' ? 'text-success' : '' }}">{{ $m->sender === 'staff' ? 'Admissions Helpdesk' : 'You' }}</strong> · {{ $m->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
            <div style="white-space: pre-line">{{ $m->body }}</div>
            @if ($m->attachment_path && $attachmentRoute)<div class="small mt-1"><a href="{{ route($attachmentRoute, $m) }}" target="_blank" rel="noopener"><i class="fa fa-paperclip me-1"></i>Attachment</a></div>@endif
        </div>
    @endforeach

    @if ($ticket->status === 'open')
        <div class="alert alert-warning small">The helpdesk has not replied yet. You will get an email as soon as they do.</div>
    @endif

    @if ($action)
        <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="p-4 border mt-3">
            @csrf
            <label class="form-label" for="message">Reply or add more details</label>
            <textarea class="form-control mb-2" id="message" name="message" rows="4" maxlength="3000" required>{{ old('message') }}</textarea>
            <input type="file" class="form-control mb-2" name="attachment" accept=".jpg,.jpeg,.png">
            <div class="form-text mb-3">Screenshot optional: JPG or PNG, up to 2 MB.</div>
            <button class="btn btn-primary px-4">Send</button>
        </form>
    @elseif ($ticket->status === 'closed')
        <div class="alert alert-secondary small">This query is closed. If you still need help, <a href="{{ route('help.query') }}">send a new query</a> and mention {{ $ticket->ticket_no }}.</div>
    @else
        <p class="small text-muted mt-3">To reply, log in and open <strong>My queries</strong>, or <a href="{{ route('help.query') }}">send a new query</a> mentioning {{ $ticket->ticket_no }}.</p>
    @endif
    <p class="mt-3"><a href="{{ auth('web')->check() ? route('help.mine') : route('help.track') }}">&larr; {{ auth('web')->check() ? 'All my queries' : 'Track another query' }}</a></p>
</div>
@endsection
