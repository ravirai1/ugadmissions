<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\CallLetter;
use App\Models\Course;
use App\Services\InterviewService;
use App\Services\MeritService;
use App\Support\Excel;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Interview panel: each member enters marks out of 15 for the candidates of their department's courses. */
class PanelController extends Controller
{
    public function __construct(private InterviewService $interviews) {}

    private function courses(Admin $admin)
    {
        $q = Course::orderBy('sort');
        if (! $admin->hasRole(Roles::ADMIN)) {
            $q->where('department_id', $admin->department_id ?? 0);
        }

        return $q->get();
    }

    public function index(Request $request)
    {
        $admin = $request->user('admin');
        $courses = $this->courses($admin);
        $course = $courses->firstWhere('id', $request->integer('course')) ?? $courses->first();
        $letters = collect();
        $dates = collect();
        $date = null;

        if ($course) {
            $dates = CallLetter::where('course_id', $course->id)->distinct()->orderBy('interview_date')->pluck('interview_date')->map(fn ($d) => $d->toDateString());
            $date = $dates->contains($request->query('date')) ? $request->query('date') : ($dates->first(fn ($d) => $d >= now('Asia/Kolkata')->toDateString()) ?? $dates->last());
            $letters = CallLetter::where('course_id', $course->id)->whereDate('interview_date', $date)
                ->with('application.user', 'marks.admin')->orderBy('id')->get();
        }

        return view('admin.panel.index', [
            'courses' => $courses, 'course' => $course, 'letters' => $letters, 'dates' => $dates, 'date' => $date,
            'me' => $admin, 'max' => InterviewService::maxMarks(),
            'locked' => $course ? InterviewService::isLocked($course->id) : false,
            'seeAll' => $admin->hasRole(Roles::ADMIN),
        ]);
    }

    public function save(Request $request, Course $course)
    {
        $admin = $request->user('admin');
        abort_unless($this->courses($admin)->contains('id', $course->id), 403);
        $max = InterviewService::maxMarks();
        $data = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:'.$max, 'multiple_of:0.5'],
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:300'],
        ], ['marks.*.max' => "Marks cannot be more than {$max}.", 'marks.*.multiple_of' => 'Use whole or half marks.']);

        $letters = CallLetter::where('course_id', $course->id)->whereIn('id', array_keys($data['marks']))->get()->keyBy('id');
        $saved = 0;
        DB::transaction(function () use ($data, $letters, $admin, &$saved) {
            foreach ($data['marks'] as $id => $value) {
                if ($value === null || $value === '' || ! isset($letters[$id])) {
                    continue;
                }
                $this->interviews->saveMarks($letters[$id], $admin, (float) $value, $data['remarks'][$id] ?? null);
                $saved++;
            }
        });

        return back()->with('status', "Marks saved for {$saved} candidates.");
    }

    /**
     * Marks sheet for signing: one row per candidate of the course (optionally one date), with the CUET part
     * fixed at issue, each panel member's marks, the average out of 15 and the total, then lines for signatures.
     */
    public function export(Request $request, Course $course, MeritService $merit)
    {
        $admin = $request->user('admin');
        abort_unless($this->courses($admin)->contains('id', $course->id), 403);
        $date = $request->query('date');
        $date = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null;

        $letters = CallLetter::where('course_id', $course->id)->when($date, fn ($q) => $q->whereDate('interview_date', $date))
            ->with(['application.user', 'application.scrutinies', 'application.class12Marks', 'choice', 'marks.admin'])
            ->orderBy('interview_date')->orderBy('id')->get();
        $members = $letters->flatMap->marks->pluck('admin')->filter()->unique('id')->sortBy('name')->values();
        AuditLog::record('interview.marks_sheet', $course, ['date' => $date, 'count' => $letters->count()]);

        $max = InterviewService::maxMarks();
        $rows = $letters->values()->map(function (CallLetter $l, int $i) use ($merit, $members, $course) {
            $r = $merit->row($l);
            $app = $l->application;
            $scored = $l->marks->isNotEmpty();
            $byMember = $l->marks->keyBy('admin_id');

            return [
                $i + 1, (string) $app->user?->name, (string) $app->gender, $app->application_no, (string) $app->user?->cuet_no, $app->residence ? 'Yes' : 'No',
                (string) $app->user?->email, (string) $app->user?->mobile, $course->name, $r['category'],
                (string) $l->interview_date?->format('d-m-Y'), (string) $l->reporting_time, ucfirst((string) $l->attendance) ?: 'Not marked', $r['cuet'],
                ...$members->map(fn ($m) => isset($byMember[$m->id]) ? (float) $byMember[$m->id]->marks : '')->all(),
                $scored ? $r['interview'] : '', $scored ? $r['total'] : '', '',
            ];
        });

        $width = 17 + $members->count();
        $blank = array_fill(0, $width, '');
        $line = fn (string $text) => array_replace($blank, [1 => $text]);
        $footer = [$blank, $line('Course: '.$course->name.($date ? ', interview on '.Carbon::parse($date)->format('d-m-Y') : ', all interview dates')), $line('Printed (IST): '.now('Asia/Kolkata')->format('d-m-Y H:i')), $blank];
        foreach ($members->isNotEmpty() ? $members : collect(range(1, 3))->map(fn () => null) as $m) {
            $footer[] = $line('Panel member: '.($m?->name ?? '____________________').'      Signature: ____________________      Date: __________');
        }
        $footer[] = $line('Head of Department / TFA nominee: ____________________      Signature: ____________________');

        return Excel::download(str('marks-'.$course->code.($date ? '-'.$date : ''))->slug().'.xlsx', ['Marks for signature' => [
            'headers' => ['S.No', 'Name', 'Gender', 'Application no', 'CUET no', 'Residence', 'Email', 'Mobile', 'Course', 'Category', 'Interview date', 'Interview time', 'Attendance',
                'CUET ('.MeritService::cuetWeight().'%)', ...$members->map(fn ($m) => $m->name.' (out of '.$max.')')->all(),
                'Interview ('.$max.'%)', 'Total (100)', 'Candidate signature'],
            'rows' => [...$rows->all(), ...$footer],
        ]]);
    }
}
