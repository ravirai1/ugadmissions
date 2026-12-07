@extends('layouts.admin')
@section('title', 'Helpdesk Summary')
@section('content')
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach (['' => 'Queries + chat', 'query' => 'Queries (form)', 'chat' => 'Chat'] as $k => $l)
        <a href="{{ route('admin.helpdesk.summary', $k ? ['channel' => $k] : []) }}" class="btn btn-sm {{ ($channel ?? '') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
    @endforeach
    <a href="{{ route('admin.helpdesk.index') }}" class="btn btn-sm btn-outline-secondary ms-auto">Inbox</a>
    <a href="{{ route('admin.helpdesk.report') }}" class="btn btn-sm btn-outline-secondary">14-day report</a>
</div>
<div class="row">
    @foreach ([['Total received', $stats['total'], ''], ['Pending reply', $stats['pending'], 'warning'], ['Replied', $stats['replied'], 'success'], ['Closed', $stats['closed'], 'secondary'], ['Pending over 24 h', $stats['over24'], 'danger'], ['Today', $stats['today'], 'info'], ['Last 7 days', $stats['week'], 'info']] as [$l, $n, $c])
        <div class="col-6 col-md"><div class="card card-stats card-round"><div class="card-body py-3"><p class="card-category mb-1 {{ $c ? 'text-'.$c : '' }}">{{ $l }}</p><h4 class="card-title mb-0">{{ $n }}</h4></div></div></div>
    @endforeach
</div>

<div class="card">
    <div class="card-header"><h4 class="card-title mb-0">Pending list <small class="text-muted">(awaiting reply, oldest first)</small></h4></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle">
                <thead><tr><th>Ticket</th><th>From</th><th>Subject</th><th>Type</th><th>Waiting</th><th>Assigned</th><th></th></tr></thead>
                <tbody>
                @forelse ($pending as $t)
                    @php($hrs = $t->last_message_at ? (int) $t->last_message_at->diffInHours(now()) : 0)
                    <tr>
                        <td>{{ $t->ticket_no }}@if ($t->staff_replies) <span class="badge badge-info">follow-up</span>@endif</td>
                        <td>{{ $t->name }}<br><span class="small text-muted">{{ $t->email }}</span></td>
                        <td class="small">{{ \Illuminate\Support\Str::limit($t->subject, 60) }}</td>
                        <td>{{ ucfirst($t->channel) }}</td>
                        <td class="text-nowrap {{ $hrs >= 24 ? 'text-danger fw-bold' : '' }}">{{ $t->last_message_at?->diffForHumans(null, true) }}</td>
                        <td class="small">{{ $t->assignee?->name ?? '–' }}</td>
                        <td><a href="{{ route('admin.helpdesk.show', $t) }}" class="btn btn-sm btn-primary">Reply</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted">Nothing pending.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h4 class="card-title mb-0">Replied list <small class="text-muted">(latest first)</small></h4></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle">
                <thead><tr><th>Ticket</th><th>From</th><th>Subject</th><th>Status</th><th>First reply in</th><th>Last reply</th><th>Replied by</th><th></th></tr></thead>
                <tbody>
                @forelse ($replied as $t)
                    @php($last = $t->messages->first())
                    <tr>
                        <td>{{ $t->ticket_no }}</td>
                        <td>{{ $t->name }}<br><span class="small text-muted">{{ $t->email }}</span></td>
                        <td class="small">{{ \Illuminate\Support\Str::limit($t->subject, 60) }}</td>
                        <td>{{ \App\Models\Ticket::STATUSES[$t->status] }}</td>
                        <td class="small text-nowrap">{{ $t->created_at->diffForHumans($t->first_response_at, true) }}</td>
                        <td class="small text-nowrap">{{ $last?->created_at->timezone('Asia/Kolkata')->format('d M, h:i A') }}</td>
                        <td class="small">{{ $last?->admin?->name ?? '–' }}</td>
                        <td><a href="{{ route('admin.helpdesk.show', $t) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted">No replies yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
