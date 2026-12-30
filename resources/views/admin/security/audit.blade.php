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
            <table class="table table-sm align-middle small audit-table">
                <thead><tr><th>Time (IST)</th><th>Who</th><th>Action</th><th>Record</th><th>IP / page</th></tr></thead>
                @forelse ($logs as $log)
                    @php $changes = $log->changes(); @endphp
                    <tbody class="border-bottom">
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at->timezone('Asia/Kolkata')->format('d M Y h:i:s A') }}</td>
                            <td><span class="badge bg-{{ $actorBadge[$log->actor_type] ?? 'secondary' }}">{{ \App\Models\AuditLog::ACTORS[$log->actor_type] ?? $log->actor_type }}</span> {{ $log->admin?->name ?? $log->user?->name }}@if ($log->admin)<span class="text-muted"> ({{ $log->admin->role }})</span>@endif</td>
                            <td><code>{{ $log->action }}</code></td>
                            <td>{{ $log->subjectLabel() }}@if ($log->application) · <a href="{{ route('admin.security.audit', ['application' => $log->application->application_no]) }}">{{ $log->application->application_no }}</a>@endif</td>
                            <td class="text-break">{{ $log->ip }} <span class="text-muted">{{ $log->url }}</span></td>
                        </tr>
                        @if ($changes || $log->meta)
                            <tr class="audit-detail">
                                <td colspan="5" class="pt-0">
                                    @if ($changes)
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach ($changes as $field => [$old, $new])
                                                <span class="border rounded px-2 py-1 bg-light text-break" style="max-width:100%">
                                                    <span class="text-muted">{{ $field }}:</span>
                                                    @if ($log->old_values !== null)<del class="text-danger">{{ \Illuminate\Support\Str::limit($old, 80) }}</del> → @endif
                                                    <span class="text-success">{{ \Illuminate\Support\Str::limit($new, 80) }}</span>
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if ($log->meta)<div class="text-muted text-break mt-1">{{ \Illuminate\Support\Str::limit(json_encode($log->meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 300) }}</div>@endif
                                </td>
                            </tr>
                        @endif
                    </tbody>
                @empty
                    <tbody><tr><td colspan="5" class="text-center text-muted">No entries.</td></tr></tbody>
                @endforelse
            </table>
        </div>
        <style>.audit-table td{height:auto!important;padding:.35rem .5rem!important}.audit-table .audit-detail td{border-top:0}</style>
        {{ $logs->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
