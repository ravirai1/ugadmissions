@extends('layouts.frontend')
@section('title', 'My Queries')
@section('page_title', 'My Queries')
@section('content')
<div class="container" style="max-width: 900px">
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('help.query') }}" class="btn btn-primary"><i class="fa fa-plus me-1"></i>Send a new query</a>
        <a href="{{ route('help.chat') }}" class="btn btn-outline-primary"><i class="fa fa-comments me-1"></i>Chat with the helpdesk</a>
        <a href="{{ route('applicant.dashboard') }}" class="btn btn-link ms-auto">Back to dashboard</a>
    </div>
    <div class="p-4 border">
        <p class="small text-muted">Queries you sent from the help form, including any sent earlier from {{ $user->email }}. You are emailed when the helpdesk replies.</p>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Query no.</th><th>Subject</th><th>Sent</th><th>Status</th><th>Last update</th><th></th></tr></thead>
                <tbody>
                @forelse ($tickets as $t)
                    <tr class="{{ $t->unread_for_user ? 'fw-bold' : '' }}">
                        <td>{{ $t->ticket_no }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($t->subject, 60) }}@if ($t->unread_for_user) <span class="badge bg-success">New reply</span>@endif</td>
                        <td class="text-nowrap small">{{ $t->created_at->timezone('Asia/Kolkata')->format('d M Y') }}</td>
                        <td><span class="badge {{ ['open' => 'bg-warning text-dark', 'answered' => 'bg-success', 'closed' => 'bg-secondary'][$t->status] ?? 'bg-secondary' }}">{{ $t->publicStatus() }}</span></td>
                        <td class="text-nowrap small">{{ $t->last_message_at?->timezone('Asia/Kolkata')->format('d M, h:i A') }}</td>
                        <td><a href="{{ route('help.mine.show', $t) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">You have not sent any queries yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
