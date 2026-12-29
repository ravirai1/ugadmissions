<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\SeatOffer;
use App\Services\AllotmentService;
use App\Services\InterviewService;
use App\Services\MeritService;
use App\Support\Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Merit lists course-wise and category-wise (CUET 85 + interview 15 = 100), and the highest merit across courses. */
class MeritController extends Controller
{
    public function __construct(private MeritService $merit, private AllotmentService $allotment) {}

    public function index()
    {
        $courses = Course::orderBy('sort')->get();

        return view('admin.merit.index', [
            'courses' => $courses,
            'lists' => $courses->mapWithKeys(fn ($c) => [$c->id => $this->merit->forCourse($c)]),
            'highest' => $this->merit->highest(),
            'locked' => InterviewService::lockedCourses(),
        ]);
    }

    /** Interview result tabs for one course, then the merit list overall and by category. */
    public const LISTS = ['all' => 'All candidates', 'present' => 'Present', 'absent' => 'Absent', 'not_marked' => 'Attendance not marked'];

    public function show(Request $request, Course $course)
    {
        $list = $this->merit->forCourse($course);
        $tab = array_key_exists($request->query('list'), self::LISTS) ? $request->query('list') : null;
        $category = $tab ? null : $request->query('category');
        $status = $this->statuses($course, $list['ranked']);
        $groups = $this->groups($list);

        return view('admin.merit.show', [
            'course' => $course,
            'list' => $list,
            'tab' => $tab,
            'groups' => $groups,
            'lists' => self::LISTS,
            'rows' => $tab ? $groups[$tab] : ($category ? $list['ranked']->filter(fn ($r) => AllotmentService::fits($r, $category))->values() : $list['ranked']),
            'category' => $category,
            'categories' => $this->categories($course, $list),
            'categoryNames' => Category::pluck('name', 'code'),
            'seats' => AllotmentService::seats($course),
            'status' => $status,
            'locked' => InterviewService::isLocked($course->id),
        ]);
    }

    /** One workbook with every tab: all candidates, present, absent, not marked, the merit list and each category. */
    public function export(Course $course)
    {
        $list = $this->merit->forCourse($course);
        $status = $this->statuses($course, $list['ranked']);
        $groups = $this->groups($list);
        AuditLog::record('merit.export', $course);

        $headers = ['Rank', 'Category rank', 'Application no', 'Name', 'Gender', 'Category', 'CST', 'PwBD', 'Residence', 'CUET no', 'Email', 'Mobile', 'DU preference', 'Interview date', 'Interview time', 'Attendance',
            'CUET verified', 'CUET max', 'CUET (85)', 'Interview (15)', 'Panel members', 'Total (100)', 'Class 12 %', 'Date of birth', 'Status'];
        $line = fn (array $r, $catRank = '') => [
            $r['rank'] ?? '', $catRank, $r['app']->application_no, $r['app']->user->name, (string) $r['app']->gender, $r['category'], $r['cst'] ? 'Yes' : 'No', $r['pwbd'] ? 'Yes' : 'No',
            $r['app']->residence ? 'Yes' : 'No', (string) $r['app']->user->cuet_no, (string) $r['app']->user->email, (string) $r['app']->user->mobile, $r['choice']->du_preference,
            (string) $r['letter']->interview_date?->format('d-m-Y'), (string) $r['letter']->reporting_time, ucfirst((string) $r['letter']->attendance) ?: 'Not marked', $r['cuet_raw'], $r['cuet_max'], $r['cuet'], $r['panel'] ? $r['interview'] : '', $r['panel'],
            $r['panel'] ? $r['total'] : '', $r['class12'], (string) $r['app']->dob?->format('d-m-Y'), $status[$r['app']->id]['label'] ?? '',
        ];

        $sheets = [];
        foreach (self::LISTS as $key => $title) {
            $sheets[$title] = ['headers' => $headers, 'rows' => $groups[$key]->map(fn ($r) => $line($r))->all()];
        }
        $sheets['Merit list (overall)'] = ['headers' => $headers, 'rows' => $list['ranked']->map(fn ($r) => $line($r, $r['cat_rank']))->all()];
        foreach ($this->categories($course, $list) as $cat) {
            $sheets['Merit '.$cat] = ['headers' => $headers, 'rows' => $list['ranked']->filter(fn ($r) => AllotmentService::fits($r, $cat))->values()->map(fn ($r, $i) => $line($r, $i + 1))->all()];
        }
        $sheets['Gender'] = ['headers' => ['Gender', 'All candidates', 'Present', 'Ranked'], 'rows' => $groups['all']->groupBy(fn ($r) => (string) $r['app']->gender ?: 'Not given')->sortKeys()
            ->map(fn ($g, $k) => [$k, $g->count(), $groups['present']->filter(fn ($r) => (string) $r['app']->gender === $k)->count(), $list['ranked']->filter(fn ($r) => (string) $r['app']->gender === $k)->count()])->values()->all()];

        return Excel::download('merit-'.$course->code.'.xlsx', $sheets);
    }

    /**
     * Every call letter of the course as a merit row (with rank when ranked), grouped for the tabs.
     *
     * @return array<string, Collection>
     */
    private function groups(array $list): array
    {
        $rows = fn ($letters) => $letters->map(fn ($l) => $this->merit->row($l))->values();
        $present = $list['ranked']->concat($rows($list['pending']))->values();
        $absent = $rows($list['absent']);
        $notMarked = $rows($list['notMarked']);

        return ['all' => $present->concat($absent)->concat($notMarked)->values(), 'present' => $present, 'absent' => $absent, 'not_marked' => $notMarked];
    }

    private function categories(Course $course, array $list)
    {
        return collect(AllotmentService::seats($course))->keys()->merge($list['ranked']->pluck('category'))->unique()->values();
    }

    /**
     * Status of each ranked candidate: their offer (if any), or what the next allotment round would do.
     *
     * @return array<int, array{label: string, kind: string}>
     */
    private function statuses(Course $course, $ranked): array
    {
        $offers = SeatOffer::whereIn('application_id', $ranked->map(fn ($r) => $r['app']->id))->with('course', 'choice')->latest('id')->get()->unique('application_id')->keyBy('application_id');
        $preview = InterviewService::isLocked($course->id) ? $this->allotment->preview()['assigned'] : [];
        $out = [];
        foreach ($ranked as $r) {
            $id = $r['app']->id;
            $myPref = $r['choice']->du_preference;
            if (($a = $preview[$id] ?? null) && $a['course_id'] === $course->id && $a['from']) {
                $out[$id] = ['kind' => 'next', 'label' => 'Moves up here in next round ('.$a['bucket'].')'];
            } elseif ($o = $offers[$id] ?? null) {
                $out[$id] = match (true) {
                    $o->course_id === $course->id => ['kind' => $o->status, 'label' => SeatOffer::STATUSES[$o->status].' ('.$o->seat_category.', round '.$o->round.')'],
                    in_array($o->status, SeatOffer::ACTIVE, true) && $o->choice->du_preference > $myPref => ['kind' => 'waiting', 'label' => 'Waiting (holds a seat in '.$o->course->name.', can move up)'],
                    default => ['kind' => 'elsewhere', 'label' => 'Already selected – first preference: '.$o->course->name],
                };
                if ($o->course_id !== $course->id && ! in_array($o->status, SeatOffer::ACTIVE, true)) {
                    $out[$id] = ['kind' => $o->status, 'label' => SeatOffer::STATUSES[$o->status].' in '.$o->course->name];
                }
            } elseif ($a = $preview[$id] ?? null) {
                $other = $a['course_id'] !== $course->id;
                $out[$id] = ! $other
                    ? ['kind' => 'next', 'label' => 'In next round ('.$a['bucket'].')']
                    : ['kind' => 'elsewhere', 'label' => 'Already selected – first preference: '.Course::find($a['course_id'])->name];
                if ($other && $a['row']['choice']->du_preference > $myPref) {
                    $out[$id] = ['kind' => 'waiting', 'label' => 'Waiting'];
                }
            }
        }

        return $out;
    }
}
