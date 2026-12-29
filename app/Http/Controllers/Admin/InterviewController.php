<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CallLetter;
use App\Models\Course;
use App\Models\Setting;
use App\Services\InterviewService;
use App\Support\ApplicantExport;
use App\Support\Excel;
use App\Support\InterviewInstructions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Admin: issue interview call letters course-wise and finalise marks. */
class InterviewController extends Controller
{
    public function __construct(private InterviewService $interviews) {}

    public function index()
    {
        $counts = CallLetter::selectRaw("course_id, count(*) as issued, sum(case when attendance = 'present' then 1 else 0 end) as present, sum(case when attendance = 'absent' then 1 else 0 end) as absent")
            ->groupBy('course_id')->get()->keyBy('course_id');

        return view('admin.interviews.index', [
            'courses' => Course::orderBy('sort')->get(),
            'counts' => $counts,
            'eligible' => Course::orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $this->interviews->eligible($c)->count()]),
            'locked' => InterviewService::lockedCourses(),
        ]);
    }

    /** Attendance summary: present, absent and not marked, by date and course, with marks progress. */
    public function summary()
    {
        $rows = CallLetter::query()
            ->selectRaw("interview_date, course_id, count(*) as issued,
                sum(case when attendance = 'present' then 1 else 0 end) as present,
                sum(case when attendance = 'absent' then 1 else 0 end) as absent,
                sum(case when attendance is null then 1 else 0 end) as unmarked,
                sum(case when exists (select 1 from interview_marks m where m.call_letter_id = call_letters.id) then 1 else 0 end) as marked")
            ->groupBy('interview_date', 'course_id')->orderBy('interview_date')->orderBy('course_id')->get();
        $courses = Course::pluck('name', 'id');
        $sum = fn ($c, $k) => (int) $c->sum($k);
        $totals = ['issued' => $sum($rows, 'issued'), 'present' => $sum($rows, 'present'), 'absent' => $sum($rows, 'absent'), 'unmarked' => $sum($rows, 'unmarked'), 'marked' => $sum($rows, 'marked')];

        return view('admin.interviews.summary', [
            'byDate' => $rows->groupBy(fn ($r) => Carbon::parse($r->interview_date)->toDateString()),
            'byCourse' => $rows->groupBy('course_id')->map(fn ($g) => ['issued' => $sum($g, 'issued'), 'present' => $sum($g, 'present'), 'absent' => $sum($g, 'absent'), 'unmarked' => $sum($g, 'unmarked'), 'marked' => $sum($g, 'marked')]),
            'courses' => $courses,
            'totals' => $totals,
        ]);
    }

    /** Excel list of issued call letters, for one course (?course=) or all, with applicant details. */
    public function export(Request $request)
    {
        $course = $request->integer('course') ?: null;
        $letters = CallLetter::when($course, fn ($q) => $q->where('course_id', $course))
            ->with([...collect(ApplicantExport::WITH)->map(fn ($r) => 'application.'.$r)->all(), 'course', 'marks'])
            ->orderBy('course_id')->orderBy('interview_date')->orderBy('id')->get();
        AuditLog::record('call_letters.export', null, ['course' => $course, 'count' => $letters->count()]);

        $rows = $letters->map(fn (CallLetter $l) => array_merge([
            (string) $l->letter_no, (string) $l->course?->name, $l->isOnline() ? 'Online' : 'In person', (string) $l->interview_date?->format('d-m-Y'),
            (string) $l->reporting_time, (string) $l->venue, (string) $l->meeting_link, ApplicantExport::istTime($l->emailed_at),
            ucfirst((string) $l->attendance), $l->cuet_part !== null ? (float) $l->cuet_part : '', $l->interviewScore() ?? '',
        ], ApplicantExport::row($l->application)));

        $byCourse = $letters->groupBy(fn ($l) => (string) $l->course?->name)->sortKeys()->map(fn ($g, $name) => [
            $name, $g->count(), $g->filter->isOnline()->count(), $g->where('attendance', CallLetter::PRESENT)->count(), $g->where('attendance', CallLetter::ABSENT)->count(),
        ])->values()->all();

        $name = $course ? 'call-letters-'.(Course::whereKey($course)->value('code') ?? $course) : 'call-letters-all';

        return Excel::download(str($name)->slug().'-'.now('Asia/Kolkata')->format('Ymd-Hi').'.xlsx', [
            'Call letters' => [
                'headers' => array_merge(['Letter no', 'Course', 'Mode', 'Interview date', 'Reporting time', 'Venue', 'Meeting link', 'Emailed (IST)', 'Attendance', 'CUET part (85)', 'Interview score'], ApplicantExport::HEADERS),
                'rows' => $rows,
            ],
            'By course' => ['headers' => ['Course', 'Letters issued', 'Online', 'Present', 'Absent'], 'rows' => $byCourse],
            ...ApplicantExport::breakdowns($letters->pluck('application')),
        ]);
    }

    public function course(Course $course)
    {
        $letters = CallLetter::where('course_id', $course->id)->with('application.user', 'marks')->orderBy('interview_date')->orderBy('id')->get();
        $issued = $letters->pluck('application_course_id')->all();

        return view('admin.interviews.course', [
            'course' => $course,
            'letters' => $letters,
            'pending' => $this->interviews->eligible($course)->reject(fn ($c) => in_array($c->id, $issued, true))->sortBy(fn ($c) => $c->application->application_no)->values(),
            'locked' => InterviewService::isLocked($course->id),
            'venue' => config('admissions.merit.interview_venue'),
        ]);
    }

    public function issue(Request $request, Course $course)
    {
        $data = $request->validate([
            'interview_date' => ['required', 'date', 'after_or_equal:today'],
            'reporting_time' => ['required', 'string', 'max:20'],
            'mode' => ['nullable', Rule::in(array_keys(InterviewInstructions::MODES))], // missing = in person
            'venue' => ['required', 'string', 'max:250'],
            'meeting_link' => ['exclude_unless:mode,online', 'required', 'url:https', 'max:500'],
            'choices' => ['required', 'array', 'min:1'],
            'choices.*' => ['integer'],
        ], [
            'choices.required' => 'Tick at least one candidate.',
            'meeting_link.required' => 'Give the meeting link for an online interview.',
            'meeting_link.url' => 'The meeting link must start with https://',
        ]);

        $choices = $this->interviews->eligible($course)->whereIn('id', array_map('intval', $data['choices']));
        $letters = $this->interviews->issue($course, $choices, $data['interview_date'], $data['reporting_time'], $data['venue'], $request->user('admin'), $request->boolean('email', true),
            ['mode' => $data['mode'] ?? 'in_person', 'meeting_link' => $data['meeting_link'] ?? null]);

        return back()->with('status', "{$letters->count()} call letters issued".($request->boolean('email', true) ? ' and emailed.' : '.'));
    }

    /** Instructions shown below the interview details on call letters, for online and in-person interviews. */
    public function instructions()
    {
        return view('admin.interviews.instructions', ['texts' => InterviewInstructions::all(), 'modes' => InterviewInstructions::MODES]);
    }

    public function saveInstructions(Request $request)
    {
        $data = $request->validate([
            'online' => ['required', 'string', 'max:5000'],
            'in_person' => ['required', 'string', 'max:5000'],
        ]);
        $before = InterviewInstructions::all();
        Setting::put(InterviewInstructions::KEY, $data, $request->user('admin')->id);
        AuditLog::record('interview.instructions', null, ['before' => $before, 'after' => $data]);

        return back()->with('status', 'Instructions saved. Call letters show the new text straight away.');
    }

    public function cancel(CallLetter $letter)
    {
        abort_if($letter->attendance !== null || InterviewService::isLocked($letter->course_id), 422, 'Attendance is already marked for this call letter.');
        AuditLog::record('interview.cancel', $letter, ['letter_no' => $letter->letter_no]);
        $letter->delete();

        return back()->with('status', 'Call letter cancelled.');
    }

    public function lock(Request $request, Course $course)
    {
        $lock = $request->boolean('lock');
        $this->interviews->setLocked($course, $lock, $request->user('admin'));

        return back()->with('status', $lock ? 'Marks finalised. The course can now go into seat allotment.' : 'Marks unlocked for changes.');
    }
}
