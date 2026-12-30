@extends('layouts.admin')
@section('title', 'Audit Log')
@section('content')
@php $actorBadge = ['staff' => 'primary', 'applicant' => 'success', 'system' => 'secondary']; @endphp
<div class="card">
    <div class="card-body">
        <p class="text-muted small">Every action in the portal: staff actions, and every record created, changed or deleted by staff, applicants or the system, with the old and new values. Entries cannot be edited or deleted. Passwords and other secrets are shown only as "(changed)".</p>
        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-2">
                <select class="form-select" name="actor" aria-label="Who">
                    <option value="">Everyone</option>
                    @foreach (\App\Models\AuditLog::ACTORS as $k => $label)<option value="{{ $k }}" @selected(request('actor') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Name, email, CUET no, IP or action"></div>
            <div class="col-md-2">
                <select class="form-select" name="action" aria-label="Module">
                    <option value="">Any action</option>
                    @foreach ($modules as $m)<option value="{{ $m }}." @selected(request('action') === $m.'.')>{{ $m }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select class="form-select" name="type" aria-label="Record type">
                    <option value="">Any record</option>
                    @foreach ($types as $t => $label)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3"><input class="form-control" name="application" value="{{ request('application') }}" placeholder="Application no. (SSC27…)"></div>
            <div class="col-md-2"><input class="form-control" type="date" name="from" value="{{ request('from') }}" aria-label="From"></div>
            <div class="col-md-2"><input class="form-control" type="date" name="to" value="{{ request('to') }}" aria-label="To"></div>
            @if (request('subject'))<input type="hidden" name="subject" value="{{ request('subject') }}">@endif
            <div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
            <div class="col-md-2"><a class="btn btn-outline-secondary w-100" href="{{ route('admin.security.audit') }}">Clear</a></div>
            <div class="col-md-2"><a class="btn btn-success w-100" href="{{ route('admin.security.audit.export', request()->query()) }}"><i class="fas fa-file-excel me-1"></i>Excel</a></div>
        </form>
        <div class="table-responsive">
            <table class="table table-striped table-sm align-middle">
                <thead><tr><th>Time (IST)</th><th>Who</th><th>Action</th><th>Record</th><th>Changes</th><th>IP / page</th></tr></thead>
                <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="text-nowrap small">{{ $log->created_at->timezone('Asia/Kolkata')->format('d M Y h:i:s A') }}</td>
                        <td class="small"><span class="badge bg-{{ $actorBadge[$log->actor_type] ?? 'secondary' }}">{{ \App\Models\AuditLog::ACTORS[$log->actor_type] ?? $log->actor_type }}</span><br>{{ $log->admin?->name ?? $log->user?->name }}@if ($log->admin)<span class="text-muted"> ({{ $log->admin->role }})</span>@endif</td>
                        <td><code>{{ $log->action }}</code></td>
                        <td class="small">{{ $log->subjectLabel() }}@if ($log->application)<br><a href="{{ route('admin.security.audit', ['application' => $log->application->application_no]) }}">{{ $log->application->application_no }}</a>@endif</td>
                        <td class="small" style="max-width:420px">
                            @php $changes = $log->changes(); @endphp
                            @if ($changes)
                                <details @if (count($changes) <= 3) open @endif>
                                    <summary>{{ count($changes) }} {{ \Illuminate\Support\Str::plural('field', count($changes)) }}</summary>
                                    <table class="table table-sm table-borderless mb-0">
                                        @foreach ($changes as $field => [$old, $new])
                                            <tr><td class="text-muted pe-2">{{ $field }}</td><td class="text-danger text-break">{{ \Illuminate\Support\Str::limit($old, 120) }}</td><td>→</td><td class="text-success text-break">{{ \Illuminate\Support\Str::limit($new, 120) }}</td></tr>
                                        @endforeach
                                    </table>
                                </details>
                            @endif
                            @if ($log->meta)<div class="text-break">{{ \Illuminate\Support\Str::limit(json_encode($log->meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 300) }}</div>@endif
                        </td>
                        <td class="small text-break">{{ $log->ip }}<br><span class="text-muted">{{ $log->url }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">No entries.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
