<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EmailSuppression;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Email delivery (Amazon SES): what is configured, a test email, and the bounce/complaint suppression list. */
class EmailController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $mailer = (string) config('mail.default');

        return view('admin.email.index', [
            'mailer' => $mailer,
            'chain' => $mailer === 'failover' ? config('mail.mailers.failover.mailers') : [$mailer],
            'sesTransport' => config('mail.mailers.ses.transport'),
            'region' => config('services.ses.region'),
            'hasKeys' => filled(config('services.ses.key')) && filled(config('services.ses.secret')),
            'smtpHost' => config('mail.mailers.smtp.host'),
            'configSet' => config('mail.mailers.ses.options.ConfigurationSetName'),
            'topic' => config('mail.ses_events.topic_arn'),
            'from' => config('mail.from'),
            'q' => $q,
            'suppressions' => EmailSuppression::when($q !== '', fn ($w) => $w->where('email', 'like', '%'.addcslashes(strtolower($q), '%_\\').'%'))
                ->latest('id')->paginate(30)->withQueryString(),
            'counts' => EmailSuppression::selectRaw('reason, count(*) as n')->groupBy('reason')->pluck('n', 'reason'),
        ]);
    }

    /** Sends a test email to the signed-in staff member's own address. */
    public function test(Request $request)
    {
        $me = $request->user('admin');
        try {
            Mail::raw("This is a test email from the St. Stephen's College admissions portal.\n\nIf you can read this, email delivery through ".config('mail.default')." is working.\n\nSent ".now('Asia/Kolkata')->format('d M Y, h:i A').' IST.', function ($m) use ($me) {
                $m->to($me->email, $me->name)->subject('Test email from the admissions portal');
            });
        } catch (\Throwable $e) {
            Log::error('Test email failed', ['error' => $e->getMessage()]);

            return back()->withErrors(['mail' => 'Sending failed: '.mb_substr($e->getMessage(), 0, 300)]);
        }
        AuditLog::record('email.test', null, ['to' => $me->email, 'mailer' => config('mail.default')]);

        return back()->with('status', EmailSuppression::isSuppressed($me->email)
            ? 'Your address is on the suppression list, so the test email was not sent. Remove it below and try again.'
            : "Test email sent to {$me->email}. It should arrive within a minute.");
    }

    public function suppress(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'detail' => ['nullable', 'string', 'max:300']]);
        $row = EmailSuppression::add($data['email'], 'manual', $data['detail'] ?? null);
        AuditLog::record('email.suppress', $row, ['email' => $row->email]);

        return back()->with('status', "{$row->email} will not be emailed.");
    }

    public function unsuppress(EmailSuppression $suppression)
    {
        AuditLog::record('email.unsuppress', $suppression, ['email' => $suppression->email, 'reason' => $suppression->reason]);
        $suppression->delete();

        return back()->with('status', "{$suppression->email} removed from the suppression list. Emails to it will be sent again.");
    }
}
