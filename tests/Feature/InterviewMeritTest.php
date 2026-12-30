<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Application;
use App\Models\ApplicationCourse;
use App\Models\CallLetter;
use App\Models\Category;
use App\Models\Class12Subject;
use App\Models\Course;
use App\Models\InterviewMark;
use App\Models\Scrutiny;
use App\Models\SeatOffer;
use App\Models\User;
use App\Notifications\CallLetterIssued;
use App\Notifications\SeatOffered;
use App\Notifications\SeatWithdrawn;
use App\Services\AllotmentService;
use App\Services\InterviewService;
use App\Services\MeritService;
use App\Support\Roles;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InterviewMeritTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    private Course $phy;

    private Course $eco;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->base = '/'.config('admissions.admin_path');
        $this->phy = Course::where('code', 'BSC-PHY')->first();
        $this->eco = Course::where('code', 'BA-ECO')->first();
        Notification::fake();
    }

    private function staff(string $role, ?int $dept = null): Admin
    {
        return Admin::create(['name' => ucfirst($role).' '.uniqid(), 'email' => $role.uniqid().'@ststephens.edu', 'password' => 'Str0ng@Passw0rd', 'role' => $role, 'department_id' => $dept, 'is_active' => true, 'must_change_password' => false]);
    }

    private function as(Admin $a)
    {
        return $this->actingAs($a, 'admin')->withSession(['admin_otp_verified' => true, 'admin_last_activity' => time()]);
    }

    /**
     * A paid, scrutiny-approved applicant. $courses: [Course, du_preference, verified CUET score (3 papers, max 750)].
     */
    private function candidate(string $name, array $courses, string $category = 'UR', ?string $sub = null, string $dob = '2008-01-01', float $class12 = 90, bool $pwbd = false): Application
    {
        $n = ++$this->seq;
        $user = User::factory()->create(['name' => $name]);
        $app = new Application;
        $app->user_id = $user->id;
        $app->forceFill([
            'status' => Application::SUBMITTED, 'submitted_at' => now(), 'fee_paid_at' => now(), 'application_no' => 'SSC27'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
            'dob' => $dob, 'gender' => 'Female', 'category_code' => $category, 'christian_subcategory' => $sub, 'is_pwbd' => $pwbd,
        ])->save();
        $app->class12Marks()->create(['class12_subject_id' => Class12Subject::first()->id, 'max_marks' => 100, 'marks_obtained' => $class12]);
        foreach ($courses as [$course, $pref, $score]) {
            $choice = ApplicationCourse::create(['application_id' => $app->id, 'course_id' => $course->id, 'du_preference' => $pref, 'papers' => [1, 2, 3], 'cuet_score' => $score, 'payment_status' => 'paid']);
            Scrutiny::create(['application_id' => $app->id, 'application_course_id' => $choice->id, 'type' => Scrutiny::ACADEMIC, 'status' => Scrutiny::APPROVED, 'verified_cuet_score' => $score]);
        }
        if ($category === Category::CHRISTIAN) {
            Scrutiny::create(['application_id' => $app->id, 'type' => Scrutiny::RELIGIOUS, 'status' => Scrutiny::APPROVED]);
        }

        return $app->refresh();
    }

    /** Give a candidate a call letter, mark present and enter panel marks directly. */
    private function interviewed(Application $app, Course $course, array $marks): CallLetter
    {
        $choice = $app->courses()->where('course_id', $course->id)->first();
        $letter = CallLetter::create(['application_id' => $app->id, 'application_course_id' => $choice->id, 'course_id' => $course->id, 'interview_date' => now()->toDateString(), 'reporting_time' => '9 AM', 'venue' => 'Hall']);
        $letter->forceFill(['attendance' => CallLetter::PRESENT])->save();
        foreach ($marks as $m) {
            InterviewMark::create(['call_letter_id' => $letter->id, 'admin_id' => $this->staff(Roles::INTERVIEW_PANEL)->id, 'marks' => $m]);
        }

        return $letter;
    }

    public function test_call_letters_attendance_and_panel_marks(): void
    {
        $asha = $this->candidate('Asha', [[$this->phy, 1, 600]]);
        $ravi = $this->candidate('Ravi', [[$this->phy, 1, 550]]);
        $pending = $this->candidate('Pending', [[$this->phy, 1, 500]]);
        $pending->scrutinies()->update(['status' => Scrutiny::PENDING]);
        $admin = $this->staff(Roles::ADMIN);

        $this->as($admin)->get($this->base.'/interviews')->assertOk()->assertSee('B.Sc. (Hons.) Physics');
        $this->as($admin)->get($this->base."/interviews/course/{$this->phy->id}")->assertOk()->assertSee('SSC27000001')->assertSee('SSC27000002')->assertDontSee('SSC27000003');

        $choices = ApplicationCourse::whereIn('application_id', [$asha->id, $ravi->id, $pending->id])->pluck('id')->all();
        $this->as($admin)->post($this->base."/interviews/course/{$this->phy->id}/issue", ['interview_date' => now()->addDays(2)->toDateString(), 'reporting_time' => '09:00 AM', 'venue' => 'College Hall', 'choices' => $choices, 'email' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, CallLetter::count(), 'only eligible candidates get letters');
        Notification::assertSentTo($asha->user, CallLetterIssued::class);
        $letter = CallLetter::where('application_id', $asha->id)->first();
        $this->assertMatchesRegularExpression('/^SSC27CL\d{6}$/', $letter->letter_no);

        // the CUET part (out of 85) is saved when the letter is issued and later edits do not move it
        $expected = MeritService::cuetPart($letter->choice);
        $this->assertEquals($expected['part'], (float) $letter->cuet_part);
        $this->assertEquals($expected['raw'], (float) $letter->cuet_raw);
        $this->assertSame($expected['max'], (int) $letter->cuet_max);
        Scrutiny::where('application_course_id', $letter->application_course_id)->update(['verified_cuet_score' => 1]);
        $this->assertEquals($expected['part'], app(MeritService::class)->row($letter->fresh(['application.scrutinies', 'application.class12Marks', 'choice', 'marks']))['cuet']);
        $this->as($admin)->get($this->base."/interviews/course/{$this->phy->id}")->assertOk()->assertSee('CUET (85)')->assertSee((string) $letter->cuet_part);

        // applicant sees the letter with a QR code; nobody else can
        $this->actingAs($asha->user)->get('/applicant/dashboard')->assertSee('Called for interview')->assertSee('Download call letter')->assertSee('Call letter issued')->assertSee(route('applicant.call-letter', $letter), false);
        $this->actingAs($pending->user)->get('/applicant/dashboard')->assertDontSee('Called for interview')->assertDontSee('Call letter issued')->assertSee('My account'); // not eligible, no letter
        $this->actingAs($asha->user)->get("/applicant/call-letter/{$letter->id}")->assertOk()->assertSee($letter->letter_no)->assertSee('data:image/svg+xml;base64', false);
        $this->actingAs($ravi->user)->get("/applicant/call-letter/{$letter->id}")->assertNotFound();

        // attendance desk
        $desk = $this->staff(Roles::ATTENDANCE);
        $this->as($this->staff(Roles::PRINT))->get($this->base."/attendance/scan/{$letter->qr_token}")->assertForbidden();
        $this->as($desk)->get($this->base."/attendance/scan/{$letter->qr_token}")->assertOk()->assertSee('Asha')->assertSee('not today')->assertSee('Date of birth');
        $this->as($desk)->post($this->base."/attendance/{$letter->id}", ['attendance' => 'present'])->assertSessionHasNoErrors();
        $this->assertSame('present', $letter->refresh()->attendance);
        $this->as($this->staff(Roles::ADMIN))->get($this->base.'/interviews/summary')->assertOk()->assertSee('Attendance')->assertSee($this->phy->name);
        $this->assertSame($desk->id, $letter->attendance_by);
        $raviLetter = CallLetter::where('application_id', $ravi->id)->first();
        $this->as($desk)->post($this->base."/attendance/{$raviLetter->id}", ['attendance' => 'absent']);

        // panel marks: own department only, out of 15, present candidates only, averaged
        $p1 = $this->staff(Roles::INTERVIEW_PANEL, $this->phy->department_id);
        $p2 = $this->staff(Roles::INTERVIEW_PANEL, $this->phy->department_id);
        $ecoPanel = $this->staff(Roles::INTERVIEW_PANEL, $this->eco->department_id);
        $this->as($p1)->get($this->base.'/panel?course='.$this->phy->id)->assertOk()->assertSee($letter->letter_no)->assertSee('View profile');
        $this->as($p1)->get($this->base.'/applications/'.$letter->application_id)->assertOk();
        $this->as($ecoPanel)->post($this->base."/panel/{$this->phy->id}", ['marks' => [$letter->id => 10]])->assertForbidden();
        $this->as($p1)->post($this->base."/panel/{$this->phy->id}", ['marks' => [$letter->id => 16]])->assertSessionHasErrors('marks.'.$letter->id);
        $this->as($p1)->post($this->base."/panel/{$this->phy->id}", ['marks' => [$raviLetter->id => 10]])->assertSessionHasErrors('marks');
        $this->as($p1)->post($this->base."/panel/{$this->phy->id}", ['marks' => [$letter->id => 12]])->assertSessionHasNoErrors();
        $this->as($p2)->post($this->base."/panel/{$this->phy->id}", ['marks' => [$letter->id => 13.5]])->assertSessionHasNoErrors();
        $this->assertSame(12.75, $letter->refresh()->interviewScore());

        // cannot mark absent once scored; finalising locks marks and attendance
        $this->as($desk)->post($this->base."/attendance/{$letter->id}", ['attendance' => 'absent'])->assertSessionHasErrors('attendance');
        $this->as($admin)->post($this->base."/interviews/course/{$this->phy->id}/lock", ['lock' => 1]);
        $this->assertTrue(InterviewService::isLocked($this->phy->id));
        $this->as($p1)->post($this->base."/panel/{$this->phy->id}", ['marks' => [$letter->id => 15]])->assertSessionHasErrors('locked');
        $this->assertSame(12.75, $letter->refresh()->interviewScore());

        // marks sheet for signature: own department only, both members' marks, average, total and signature lines
        $sheet = $this->xlsxSheets($this->as($p1)->get($this->base."/panel/{$this->phy->id}/marks-sheet")->assertOk())['Marks for signature'];
        $head = $sheet[0];
        $this->assertSame(['S.No', 'Name', 'Gender', 'Application no', 'CUET no', 'Residence', 'Email', 'Mobile', 'Course', 'Category', 'Interview date', 'Interview time', 'Attendance', 'CUET (85%)'], array_slice($head, 0, 14));
        $this->assertContains($p1->name.' (out of 15)', $head);
        $this->assertSame(['Interview (15%)', 'Total (100)', 'Candidate signature'], array_slice($head, -3));
        $asha_row = collect($sheet)->first(fn ($r) => ($r[3] ?? null) === $asha->application_no);
        $row = array_combine($head, $asha_row);
        $this->assertSame('Asha', $row['Name']);
        $this->assertSame($letter->interview_date->format('d-m-Y'), $row['Interview date']);
        $this->assertSame('09:00 AM', $row['Interview time']);
        $this->assertEquals(12.75, $row['Interview (15%)']);
        $this->assertEquals(round((float) $letter->cuet_part + 12.75, 2), $row['Total (100)']);
        $this->assertStringContainsString('Signature: ____', collect($sheet)->flatten()->implode(' '));
        $this->as($ecoPanel)->get($this->base."/panel/{$this->phy->id}/marks-sheet")->assertForbidden();
        $this->as($p1)->get($this->base.'/panel?course='.$this->phy->id)->assertOk()->assertSee('Marks sheet for signature');

        // Excel list of letters, per course and for all courses
        $sheets = $this->xlsxSheets($this->as($admin)->get($this->base.'/interviews/export?course='.$this->phy->id)->assertOk());
        $this->assertCount(3, $sheets['Call letters']);
        $row = array_combine($sheets['Call letters'][0], $sheets['Call letters'][1]);
        $this->assertSame($letter->letter_no, $row['Letter no']);
        $this->assertSame('Present', $row['Attendance']);
        $this->assertEquals(12.75, $row['Interview score']);
        $this->assertSame([$this->phy->name, 2, 0, 1, 1], array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $sheets['By course'][1]));
        $this->assertCount(3, $this->xlsxSheets($this->as($admin)->get($this->base.'/interviews/export')->assertOk())['Call letters']);
        $this->as($p1)->get($this->base.'/interviews/export')->assertForbidden();

        // print desk prints call letters
        $this->as($this->staff(Roles::PRINT))->get($this->base.'/print/call-letters?course_id='.$this->phy->id)->assertOk()->assertSee($letter->letter_no)->assertSee($raviLetter->letter_no);
    }

    public function test_merit_is_out_of_100_with_tie_breaks(): void
    {
        // 600/750 x 85 = 68.00; (12 + 13) / 2 = 12.50; total 80.50
        $a = $this->candidate('First', [[$this->phy, 1, 600]]);
        $this->interviewed($a, $this->phy, [12, 13]);
        // same total, higher CUET part wins: 615/750 x 85 = 69.70; interview 10.80; total 80.50
        $b = $this->candidate('HigherCuet', [[$this->phy, 1, 615]]);
        $this->interviewed($b, $this->phy, [10.8]);
        // identical scores: higher Class 12 % wins, then the older applicant
        $c = $this->candidate('Younger', [[$this->phy, 1, 540]], dob: '2008-06-01', class12: 95);
        $this->interviewed($c, $this->phy, [10]);
        $d = $this->candidate('Older', [[$this->phy, 1, 540]], dob: '2007-06-01', class12: 95);
        $this->interviewed($d, $this->phy, [10]);
        $e = $this->candidate('LowerClass12', [[$this->phy, 1, 540]], dob: '2006-01-01', class12: 80);
        $this->interviewed($e, $this->phy, [10]);
        $absent = $this->candidate('Absent', [[$this->phy, 1, 700]]);
        $this->interviewed($absent, $this->phy, [])->forceFill(['attendance' => 'absent'])->save();

        $list = app(MeritService::class)->forCourse($this->phy);
        $this->assertSame(['HigherCuet', 'First', 'Older', 'Younger', 'LowerClass12'], $list['ranked']->map(fn ($r) => $r['app']->user->name)->all());
        $first = $list['ranked'][1];
        $this->assertSame(68.0, $first['cuet']);
        $this->assertSame(12.5, $first['interview']);
        $this->assertSame(80.5, $first['total']);
        $this->assertCount(1, $list['absent']);

        $admin = $this->staff(Roles::ADMIN);
        $this->as($admin)->get($this->base."/merit/{$this->phy->id}")->assertOk()->assertSee('CUET (85)')->assertSee('Interview (15)')->assertSee('Total (100)')->assertSee('80.50');
        $this->as($admin)->get($this->base.'/merit')->assertOk()->assertSee('Highest merit')->assertSee('HigherCuet');
        // interview tabs: all candidates, present, absent
        $this->as($admin)->get($this->base."/merit/{$this->phy->id}?list=all")->assertOk()->assertSee('All candidates (6)')->assertSee('Present (5)')->assertSee('Absent (1)')->assertSee('Absent');
        $this->as($admin)->get($this->base."/merit/{$this->phy->id}?list=absent")->assertOk()->assertSee($absent->application_no)->assertDontSee($a->application_no);
        $this->as($admin)->get($this->base."/merit/{$this->phy->id}?list=present")->assertOk()->assertSee($a->application_no)->assertDontSee($absent->application_no);

        // one workbook with every tab, each row with gender and interview date and time
        $sheets = $this->xlsxSheets($this->as($admin)->get($this->base."/merit/{$this->phy->id}/export")->assertOk());
        foreach (['All candidates', 'Present', 'Absent', 'Attendance not marked', 'Merit list (overall)', 'Gender'] as $title) {
            $this->assertArrayHasKey($title, $sheets);
        }
        $this->assertCount(7, $sheets['All candidates']);
        $this->assertCount(2, $sheets['Absent']);
        $row = array_combine($sheets['Merit list (overall)'][0], $sheets['Merit list (overall)'][1]);
        $this->assertSame('HigherCuet', $row['Name']);
        $this->assertSame(1, (int) $row['Rank']);
        $this->assertNotSame('', $row['Gender']);
        $this->assertNotSame('', $row['Interview date']);
        $this->assertArrayHasKey('Interview time', $row);
        $this->as($this->staff(Roles::INTERVIEW_PANEL, $this->phy->department_id))->get($this->base."/merit/{$this->phy->id}")->assertForbidden();
    }

    public function test_allotment_gives_first_preference_and_offers_lapse(): void
    {
        $this->phy->update(['seats' => ['UR' => 1, 'CNI' => 1]]);
        $this->eco->update(['seats' => ['UR' => 1]]);

        // Top of both lists, prefers Economics: gets Economics, shown as already selected in Physics.
        $top = $this->candidate('Top', [[$this->eco, 1, 700], [$this->phy, 2, 700]]);
        $this->interviewed($top, $this->eco, [14]);
        $this->interviewed($top, $this->phy, [14]);
        // Second in Physics: takes the Physics UR seat that Top left.
        $second = $this->candidate('Second', [[$this->phy, 1, 650]]);
        $this->interviewed($second, $this->phy, [12]);
        // CNI candidate below Second: takes the CNI seat.
        $cni = $this->candidate('Cni', [[$this->phy, 1, 600]], Category::CHRISTIAN, 'CNI');
        $this->interviewed($cni, $this->phy, [12]);
        // Waiting list in Physics.
        $wait = $this->candidate('Wait', [[$this->phy, 1, 550]]);
        $this->interviewed($wait, $this->phy, [12]);

        $admin = $this->staff(Roles::ADMIN);
        // nothing until marks are finalised
        $this->assertSame([], app(AllotmentService::class)->preview()['assigned']);
        $svc = app(InterviewService::class);
        $svc->setLocked($this->phy, true, $admin);
        $svc->setLocked($this->eco, true, $admin);

        $assigned = app(AllotmentService::class)->preview()['assigned'];
        $this->assertSame([$this->eco->id, 'UR'], [$assigned[$top->id]['course_id'], $assigned[$top->id]['bucket']]);
        $this->assertSame([$this->phy->id, 'UR'], [$assigned[$second->id]['course_id'], $assigned[$second->id]['bucket']]);
        $this->assertSame([$this->phy->id, 'CNI'], [$assigned[$cni->id]['course_id'], $assigned[$cni->id]['bucket']]);
        $this->assertArrayNotHasKey($wait->id, $assigned);

        $this->as($admin)->get($this->base."/merit/{$this->phy->id}")->assertSee('Already selected – first preference: B.A. (Hons.) Economics');
        $this->as($admin)->get($this->base.'/allotment')->assertOk()->assertSee('Publish round');

        $deadline = now('Asia/Kolkata')->addDays(2)->format('Y-m-d\TH:i');
        $this->as($admin)->post($this->base.'/allotment/publish', ['deadline' => $deadline])->assertRedirect();
        $this->assertSame(3, SeatOffer::where('round', 1)->count());
        Notification::assertSentTo($top->user, SeatOffered::class);
        $offer = SeatOffer::where('application_id', $top->id)->first();
        $this->assertMatchesRegularExpression('/^SSC27OF\d{6}$/', $offer->offer_no);

        // the applicant sees the offer, other course disabled; accepts
        $this->actingAs($top->user)->get('/applicant/dashboard')->assertSee('Seat offered')->assertSee('Already selected – first preference');
        $this->actingAs($second->user)->get("/applicant/offer/{$offer->id}")->assertNotFound();
        $this->actingAs($top->user)->get("/applicant/offer/{$offer->id}")->assertOk()->assertSee('93.33'); // 700/750 x 85 = 79.33 + 14
        $this->actingAs($top->user)->post("/applicant/offer/{$offer->id}", ['decision' => 'accept'])->assertSessionHasErrors('confirm');
        $this->actingAs($top->user)->post("/applicant/offer/{$offer->id}", ['decision' => 'accept', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(SeatOffer::ACCEPTED, $offer->refresh()->status);

        // Second lets the Physics seat lapse; the next round offers it to Wait
        $this->travel(3)->days();
        $this->assertSame(2, app(AllotmentService::class)->lapse()); // Second and Cni did not respond
        $this->actingAs($second->user)->post('/applicant/offer/'.SeatOffer::where('application_id', $second->id)->value('id'), ['decision' => 'accept', 'confirm' => 1])->assertSessionHasErrors('offer');
        $assigned = app(AllotmentService::class)->preview()['assigned'];
        $this->assertSame([$wait->id], array_keys($assigned), 'the lapsed UR seat goes to the next in merit; the CNI seat has no CNI candidate left');

        // selected list dashboard and export
        $this->as($admin)->get($this->base.'/allotment/selected')->assertOk()->assertSee('Category-wise')->assertSee('SSC27OF');
        $this->as($admin)->get($this->base.'/allotment/selected/export')->assertOk();
        $this->as($this->staff(Roles::ACCOUNTS))->get($this->base.'/allotment/selected')->assertForbidden();
    }

    public function test_offer_holders_move_up_to_a_higher_preference_in_later_rounds(): void
    {
        $this->phy->update(['seats' => ['UR' => 1]]);
        $this->eco->update(['seats' => ['UR' => 1]]);
        $admin = $this->staff(Roles::ADMIN);

        // Lead takes the one Economics seat. Mover prefers Economics but gets Physics in round 1.
        $lead = $this->candidate('Lead', [[$this->eco, 1, 720]]);
        $this->interviewed($lead, $this->eco, [14]);
        $mover = $this->candidate('Mover', [[$this->eco, 1, 700], [$this->phy, 2, 700]]);
        $this->interviewed($mover, $this->eco, [13]);
        $this->interviewed($mover, $this->phy, [13]);
        $next = $this->candidate('Next', [[$this->phy, 1, 600]]);
        $this->interviewed($next, $this->phy, [12]);
        $pwbd = $this->candidate('Pwbd', [[$this->phy, 1, 500]], pwbd: true);
        $this->interviewed($pwbd, $this->phy, [10]);
        app(InterviewService::class)->setLocked($this->phy, true, $admin);
        app(InterviewService::class)->setLocked($this->eco, true, $admin);

        // PwBD seats are extra: 5% of 1 seat rounds up to 1, so Pwbd gets a supernumerary Physics seat.
        $svc = app(AllotmentService::class);
        $r1 = $svc->publish(now()->addDays(2), $admin)->keyBy('application_id');
        $this->assertSame($this->eco->id, $r1[$lead->id]->course_id);
        $this->assertSame($this->phy->id, $r1[$mover->id]->course_id);
        $this->assertSame('PWBD', $r1[$pwbd->id]->seat_category);
        $this->assertArrayNotHasKey($next->id, $r1->all());
        $this->actingAs($mover->user)->get('/applicant/dashboard')->assertSee('you will be moved up if a seat opens');

        // Mover accepts Physics; Lead declines Economics. Round 2 moves Mover up and gives Physics to Next.
        $svc->respond($r1[$mover->id], true, null);
        $svc->respond($r1[$lead->id], false, null);
        $preview = $svc->preview();
        $this->assertSame($r1[$mover->id]->id, $preview['assigned'][$mover->id]['from']->id);
        $this->as($admin)->get($this->base.'/allotment')->assertSee('Moving up from B.Sc. (Hons.) Physics');

        $r2 = $svc->publish(now()->addDays(4), $admin)->keyBy('application_id');
        $this->assertSame($this->eco->id, $r2[$mover->id]->course_id);
        $this->assertSame(SeatOffer::ACCEPTED, $r2[$mover->id]->status, 'already accepted, so the upgraded seat is confirmed');
        $this->assertSame(SeatOffer::UPGRADED, $r1[$mover->id]->refresh()->status);
        $this->assertSame($this->phy->id, $r2[$next->id]->course_id);
        $this->assertArrayNotHasKey($lead->id, $r2->all(), 'declined candidates are not considered again');
        $this->assertArrayNotHasKey($pwbd->id, $r2->all(), 'holders staying where they are get no new offer');
        Notification::assertSentTo($mover->user, SeatOffered::class, fn ($n) => str_contains($n->toMail($mover->user)->subject, 'Seat moved up'));

        // nothing left to change
        $this->assertSame([], $svc->preview()['assigned']);
    }

    public function test_accepted_seat_can_be_withdrawn_and_goes_to_the_next_candidate(): void
    {
        $this->phy->update(['seats' => ['UR' => 1]]);
        $this->eco->update(['seats' => ['UR' => 1]]);
        $admin = $this->staff(Roles::ADMIN);
        $first = $this->candidate('First', [[$this->phy, 1, 700]]);
        $this->interviewed($first, $this->phy, [14]);
        $next = $this->candidate('Next', [[$this->phy, 1, 600]]);
        $this->interviewed($next, $this->phy, [12]);
        $ecoTop = $this->candidate('EcoTop', [[$this->eco, 1, 700]]);
        $this->interviewed($ecoTop, $this->eco, [14]);
        app(InterviewService::class)->setLocked($this->phy, true, $admin);
        app(InterviewService::class)->setLocked($this->eco, true, $admin);

        $svc = app(AllotmentService::class);
        $r1 = $svc->publish(now()->addDays(2), $admin)->keyBy('application_id');
        $offer = $r1[$first->id];
        $url = "/applicant/offer/{$offer->id}";

        // an offer not yet accepted cannot be withdrawn (decline it instead)
        $this->actingAs($first->user)->get($url)->assertDontSee('Withdraw this seat');
        $this->actingAs($first->user)->post("$url/withdraw", ['reason' => 'Joining elsewhere', 'password' => 'password', 'confirm_text' => 'WITHDRAW'])->assertSessionHasErrors('offer');

        $svc->respond($offer, true, null);
        $this->actingAs($first->user)->get($url)->assertSee('Withdraw this seat');
        // someone else's offer, wrong password, confirmation not typed
        $this->actingAs($next->user)->post("$url/withdraw", ['reason' => 'Joining elsewhere', 'password' => 'password', 'confirm_text' => 'WITHDRAW'])->assertNotFound();
        $this->actingAs($first->user)->post("$url/withdraw", ['reason' => 'Joining elsewhere', 'password' => 'wrong-one', 'confirm_text' => 'withdraw'])
            ->assertSessionHasErrors(['password', 'confirm_text']);
        $this->assertSame(SeatOffer::ACCEPTED, $offer->refresh()->status);

        $this->actingAs($first->user)->post("$url/withdraw", ['reason' => 'Joining IIT Delhi', 'password' => 'password', 'confirm_text' => 'WITHDRAW'])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $offer->refresh();
        $this->assertSame(SeatOffer::WITHDRAWN, $offer->status);
        $this->assertSame('Joining IIT Delhi', $offer->withdrawal_reason);
        $this->assertNull($offer->withdrawn_by);
        Notification::assertSentTo($first->user, SeatWithdrawn::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'allotment.withdraw']);
        $this->actingAs($first->user)->get($url)->assertSee('This seat was withdrawn')->assertDontSee('Withdraw my seat');
        $this->actingAs($first->user)->get('/applicant/dashboard')->assertSee('Withdrawn');

        // the seat is free: Next gets it in round 2, First is not considered again
        $r2 = $svc->publish(now()->addDays(4), $admin)->keyBy('application_id');
        $this->assertSame($this->phy->id, $r2[$next->id]->course_id);
        $this->assertArrayNotHasKey($first->id, $r2->all());

        // admin withdraws on a written request; Accounts cannot
        $eco = $r1[$ecoTop->id];
        $svc->respond($eco, true, null);
        $this->as($admin)->get($this->base.'/allotment/selected')->assertSee('Withdraw seat');
        $this->as($this->staff(Roles::ACCOUNTS))->post($this->base."/allotment/offers/{$eco->id}/withdraw", ['reason' => 'Email request'])->assertForbidden();
        $this->as($admin)->post($this->base."/allotment/offers/{$eco->id}/withdraw", [])->assertSessionHasErrors('reason');
        $this->as($admin)->post($this->base."/allotment/offers/{$eco->id}/withdraw", ['reason' => 'Email of 2 Aug from candidate'])->assertSessionHasNoErrors();
        $this->assertSame(SeatOffer::WITHDRAWN, $eco->refresh()->status);
        $this->assertSame($admin->id, $eco->withdrawn_by);
        $this->as($admin)->post($this->base."/allotment/offers/{$eco->id}/withdraw", ['reason' => 'Twice'])->assertSessionHasErrors('offer');

        $sheets = $this->xlsxSheets($this->as($admin)->get($this->base.'/allotment/selected/export'));
        $rows = collect($sheets['Offers'])->keyBy(0);
        $headers = $sheets['Offers'][0];
        $by = array_search('Withdrawn by', $headers, true);
        $this->assertSame('Candidate', $rows[$offer->offer_no][$by]);
        $this->assertSame($admin->name, $rows[$eco->offer_no][$by]);
    }

    public function test_cst_seats_go_to_christian_scheduled_tribe_applicants(): void
    {
        $admin = $this->staff(Roles::ADMIN);
        $this->as($admin)->get($this->base.'/seats')->assertSee('CST');
        $this->as($admin)->put($this->base.'/seats', ['pwbd_percent' => 0, 'seats' => [$this->phy->id => ['UR' => 1, 'CNI' => 1, 'CST' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(['UR' => 1, 'CNI' => 1, 'CST' => 1], $this->phy->refresh()->seats);

        $top = $this->candidate('Top', [[$this->phy, 1, 700]]);
        $cni = $this->candidate('CniOne', [[$this->phy, 1, 650]], Category::CHRISTIAN, 'CNI');
        $cniTwo = $this->candidate('CniTwo', [[$this->phy, 1, 640]], Category::CHRISTIAN, 'CNI');
        $cst = $this->candidate('CstOne', [[$this->phy, 1, 500]], Category::CHRISTIAN, 'COTH');
        $cst->forceFill(['is_cst' => true])->save();
        foreach ([$top, $cni, $cniTwo, $cst] as $a) {
            $this->interviewed($a, $this->phy, [10]);
        }
        app(InterviewService::class)->setLocked($this->phy, true, $admin);

        $assigned = app(AllotmentService::class)->preview()['assigned'];
        $this->assertSame('UR', $assigned[$top->id]['bucket']);
        $this->assertSame('CNI', $assigned[$cni->id]['bucket']);
        $this->assertSame('CST', $assigned[$cst->id]['bucket'], 'the CST seat goes to the CST applicant even below a CNI applicant');
        $this->assertArrayNotHasKey($cniTwo->id, $assigned);
        $this->as($admin)->get($this->base."/merit/{$this->phy->id}?category=CST")->assertOk()->assertSee('CstOne')->assertDontSee('CniTwo');
    }

    public function test_online_interview_letters_show_link_and_admin_instructions(): void
    {
        $asha = $this->candidate('Asha', [[$this->phy, 1, 600]]);
        $admin = $this->staff(Roles::ADMIN);
        $choices = ApplicationCourse::where('application_id', $asha->id)->pluck('id')->all();
        $url = $this->base."/interviews/course/{$this->phy->id}/issue";
        $base = ['interview_date' => now()->addDays(3)->toDateString(), 'reporting_time' => '10:00 AM', 'venue' => 'Online (Google Meet)', 'choices' => $choices, 'mode' => 'online'];

        $this->as($admin)->post($url, $base)->assertSessionHasErrors('meeting_link');
        $this->as($admin)->post($url, $base + ['meeting_link' => 'http://meet.example.com/x'])->assertSessionHasErrors('meeting_link');

        // admin writes the instructions
        $this->as($this->staff(Roles::PRINT))->get($this->base.'/interviews/instructions')->assertForbidden();
        $this->as($admin)->get($this->base.'/interviews/instructions')->assertOk()->assertSee('Online interview');
        $this->as($admin)->put($this->base.'/interviews/instructions', ['online' => "Keep your camera on.\n\nJoin 15 minutes early.", 'in_person' => 'Bring your ID.'])->assertSessionHasNoErrors();

        $this->as($admin)->post($url, $base + ['meeting_link' => 'https://meet.google.com/abc-defg-hij', 'email' => 1])->assertSessionHasNoErrors();
        $letter = CallLetter::firstOrFail();
        $this->assertTrue($letter->isOnline());

        $this->actingAs($asha->user)->get('/applicant/dashboard')->assertSee('Called for an online interview')->assertSee('https://meet.google.com/abc-defg-hij', false);
        $this->actingAs($asha->user)->get("/applicant/call-letter/{$letter->id}")->assertOk()
            ->assertSee('Online interview')->assertSee('https://meet.google.com/abc-defg-hij', false)
            ->assertSeeInOrder(['Instructions', 'Keep your camera on.', 'Join 15 minutes early.'])
            ->assertDontSee('Bring your ID.')->assertDontSee('Show at the attendance desk');
        Notification::assertSentTo($asha->user, CallLetterIssued::class, function ($n) use ($asha) {
            $text = implode("\n", $n->toMail($asha->user)->introLines);

            return str_contains($text, 'https://meet.google.com/abc-defg-hij') && str_contains($text, 'Keep your camera on.');
        });
    }
}
