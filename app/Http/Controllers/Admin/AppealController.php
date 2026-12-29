<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ScrutinyAppeal;
use App\Services\AppealService;
use App\Support\ApplicantExport;
use App\Support\Excel;
use App\Support\Roles;
use Illuminate\Http\Request;
use RuntimeException;

/** Appeals against scrutiny rejections. Admins can see them; only the TFA admin decides. */
class AppealController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', 'in:all,'.implode(',', array_keys(ScrutinyAppeal::STATUSES))]])['status'] ?? ScrutinyAppeal::PENDING;

        return view('admin.appeals.index', [
            'appeals' => ScrutinyAppeal::with('application.user', 'scrutiny.applicationCourse.course', 'decidedBy')
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString(),
            'counts' => ScrutinyAppeal::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'status' => $status,
        ]);
    }

    public function export(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', 'in:all,'.implode(',', array_keys(ScrutinyAppeal::STATUSES))]])['status'] ?? 'all';
        $appeals = ScrutinyAppeal::with([...collect(ApplicantExport::WITH)->map(fn ($r) => 'application.'.$r)->all(), 'scrutiny.applicationCourse.course', 'decidedBy'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))->orderBy('id')->get();
        AuditLog::record('appeal.export', null, ['status' => $status, 'count' => $appeals->count()]);

        $rows = $appeals->map(fn (ScrutinyAppeal $a) => array_merge([
            ApplicantExport::istTime($a->created_at), $a->scrutiny?->type === 'religious' ? 'Religious' : 'Academic: '.$a->scrutiny?->applicationCourse?->course?->name,
            $a->statusLabel(), (string) $a->rejection_remarks, (string) $a->reason, (string) $a->decision_remarks, (string) $a->decidedBy?->name, ApplicantExport::istTime($a->decided_at),
        ], ApplicantExport::row($a->application)));

        return Excel::download('appeals-'.now('Asia/Kolkata')->format('Ymd-Hi').'.xlsx', [
            'Appeals' => [
                'headers' => array_merge(['Received (IST)', 'Scrutiny', 'Status', 'Rejection remarks', 'Appeal reason', 'Decision remarks', 'Decided by', 'Decided (IST)'], ApplicantExport::HEADERS),
                'rows' => $rows,
            ],
            ...ApplicantExport::breakdowns($appeals->pluck('application')),
        ]);
    }

    public function show(Request $request, ScrutinyAppeal $appeal)
    {
        return view('admin.appeals.show', [
            'a' => $appeal->load('application.user', 'scrutiny.applicationCourse.course', 'scrutiny.reviewer', 'scrutiny.reviewFlaggedBy', 'attachments', 'decidedBy'),
            'canDecide' => $appeal->isPending() && $request->user('admin')->hasRole(Roles::TFA),
        ]);
    }

    public function decide(Request $request, ScrutinyAppeal $appeal, AppealService $appeals)
    {
        abort_unless($request->user('admin')->hasRole(Roles::TFA), 403, 'Only the TFA admin can decide appeals.');
        $data = $request->validate([
            'outcome' => ['required', 'in:'.ScrutinyAppeal::UPHELD.','.ScrutinyAppeal::ALLOWED],
            'remarks' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['remarks.required' => 'Write the remarks the applicant will see.']);

        try {
            $appeals->decide($appeal, $data['outcome'], $data['remarks'], $request->user('admin'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['outcome' => $e->getMessage()]);
        }

        return redirect()->route('admin.appeals.index')->with('status', $data['outcome'] === ScrutinyAppeal::ALLOWED
            ? 'Appeal accepted. The record is back in the scrutiny queue.'
            : 'Appeal rejected. The rejection stands.');
    }
}
