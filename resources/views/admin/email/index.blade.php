@extends('layouts.admin')
@section('title', 'Email (Amazon SES)')
@section('content')
@php $ist = fn ($d) => $d?->timezone('Asia/Kolkata')->format('d M Y, h:i A'); $yes = '<i class="fas fa-check-circle text-success me-1"></i>'; $no = '<i class="fas fa-exclamation-triangle text-warning me-1"></i>'; @endphp
@error('mail')<div class="alert alert-danger">{{ $message }}</div>@enderror
<div class="row">
    <div class="col-lg-6">
        <div class="card"><div class="card-header"><div class="card-title">How email is sent</div></div><div class="card-body">
            <table class="table table-sm small mb-3">
                <tr><th style="width: 40%">Mailer</th><td>
                    @foreach ($chain as $i => $m)
                        @if ($i)<i class="fas fa-arrow-right mx-1 text-muted"></i>@endif
                        <span class="badge {{ $m === 'ses' ? 'bg-success' : 'bg-secondary' }}">{{ $m === 'ses' ? 'Amazon SES API' : ($m === 'smtp' ? 'SMTP ('.$smtpHost.')' : $m) }}</span>
                    @endforeach
                    @if ($mailer === 'failover')<div class="text-muted mt-1">If one fails, the next is tried.</div>@endif
                </td></tr>
                <tr><th>SES API</th><td>{{ $sesTransport }} · region {{ $region }}</td></tr>
                <tr><th>SES API keys</th><td>{!! $hasKeys ? $yes.'Set' : $no.'Not set (SES_KEY, SES_SECRET)' !!}</td></tr>
                <tr><th>From</th><td>{{ $from['name'] ?? '' }} &lt;{{ $from['address'] ?? '' }}&gt;</td></tr>
                <tr><th>Configuration set</th><td>{!! $configSet ? $yes.e($configSet) : $no.'Not set (SES_CONFIGURATION_SET)' !!}</td></tr>
                <tr><th>Bounce/complaint topic</th><td class="text-break">{!! $topic ? $yes.e($topic) : $no.'Not set (SES_SNS_TOPIC_ARN): bounces are not recorded' !!}</td></tr>
                <tr><th>Webhook URL for SNS</th><td><code class="text-break">{{ route('webhooks.ses') }}</code></td></tr>
            </table>
            <form method="POST" action="{{ route('admin.email.test') }}">@csrf<button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-paper-plane me-1"></i>Send a test email to {{ auth('admin')->user()->email }}</button></form>
        </div></div>
        <div class="card"><div class="card-header"><div class="card-title">Setting up SES</div></div><div class="card-body small">
            <ol class="mb-0 ps-3">
                <li>In the SES console (region {{ $region }}), verify the domain of {{ $from['address'] ?? 'the From address' }} with DKIM, and request production access so applicants can be emailed.</li>
                <li>Create an IAM user allowed only <code>ses:SendEmail</code> and <code>ses:SendRawEmail</code>. Put its keys in <code>SES_KEY</code> and <code>SES_SECRET</code>, and set <code>MAIL_MAILER=failover</code> (SES API first, SES SMTP as backup) or <code>MAIL_MAILER=ses</code>.</li>
                <li>Create an SNS topic, add an HTTPS subscription to the webhook URL above, and set its ARN in <code>SES_SNS_TOPIC_ARN</code>. The portal confirms the subscription by itself.</li>
                <li>Create a configuration set that sends Bounce and Complaint events to that topic, and set its name in <code>SES_CONFIGURATION_SET</code>.</li>
            </ol>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card"><div class="card-header"><div class="card-title">Suppression list</div></div><div class="card-body">
            <p class="small text-muted">The portal does not email these addresses. SES adds permanent bounces and spam complaints automatically; too many of them can get the College's SES account paused.
                Bounced: {{ $counts['bounce'] ?? 0 }} · Complaints: {{ $counts['complaint'] ?? 0 }} · Added by staff: {{ $counts['manual'] ?? 0 }}</p>
            <form class="d-flex gap-2 mb-3" method="GET"><input class="form-control form-control-sm" name="q" value="{{ $q }}" placeholder="Search email"><button class="btn btn-outline-secondary btn-sm">Search</button></form>
            <div class="table-responsive"><table class="table table-sm small align-middle">
                <thead><tr><th>Email</th><th>Reason</th><th>Emails held back</th><th></th></tr></thead>
                <tbody>
                @forelse ($suppressions as $s)
                    <tr>
                        <td class="text-break">{{ $s->email }}<br><span class="text-muted">{{ $ist($s->created_at) }}</span></td>
                        <td>{{ \App\Models\EmailSuppression::REASONS[$s->reason] ?? $s->reason }}@if ($s->detail)<br><span class="text-muted">{{ \Illuminate\Support\Str::limit($s->detail, 80) }}</span>@endif</td>
                        <td>{{ $s->blocked_count }}@if ($s->last_blocked_at)<br><span class="text-muted">last {{ $ist($s->last_blocked_at) }}</span>@endif</td>
                        <td class="text-end"><form method="POST" action="{{ route('admin.email.unsuppress', $s) }}" data-confirm="Start emailing {{ $s->email }} again? Only do this if the applicant has fixed their mailbox.">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm" type="submit">Remove</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted">No suppressed addresses.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            {{ $suppressions->links() }}
            <form method="POST" action="{{ route('admin.email.suppress') }}" class="row g-2 mt-2">
                @csrf
                <div class="col-md-5"><input type="email" class="form-control form-control-sm @error('email') is-invalid @enderror" name="email" placeholder="Stop emailing this address" required></div>
                <div class="col-md-5"><input class="form-control form-control-sm" name="detail" placeholder="Reason (optional)" maxlength="300"></div>
                <div class="col-md-2"><button class="btn btn-outline-primary btn-sm w-100" type="submit">Add</button></div>
            </form>
        </div></div>
    </div>
</div>
@endsection
