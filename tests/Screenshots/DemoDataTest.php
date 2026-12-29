<?php

namespace Tests\Screenshots;

use App\Models\Admin;
use App\Models\Application;
use App\Models\CallLetter;
use App\Models\Course;
use App\Models\CuetUpdate;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\FakeGateway;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FillsApplication;
use Tests\TestCase;

/**
 * Fills a file database with demo applicants at different stages, for the screenshot walkthrough.
 * Not part of the normal test suites; run only by the screenshots workflow.
 */
class DemoDataTest extends TestCase
{
    use FillsApplication;

    private User $user;

    private function applicant(string $name, string $email): User
    {
        $u = User::create(['name' => $name, 'email' => $email, 'mobile' => '98'.random_int(10000000, 99999999), 'cuet_no' => '27'.random_int(1000000000, 9999999999), 'password' => 'Demo@12345']);
        $u->forceFill(['email_verified_at' => now(), 'consent_at' => now(), 'consent_ip' => '127.0.0.1'])->save();

        return $this->user = $u;
    }

    /** Fills every step up to the preview (not submitted). */
    private function fillAll(): Application
    {
        $this->fillToCourses();
        $this->go('courses', ['csas_application_no' => 'DU27'.random_int(100000, 999999), 'residence' => '1', 'courses' => [
            Course::where('code', 'BSC-PHY')->value('id') => ['selected' => 1, 'du_preference' => 2, 'language' => $this->sub('ENG'), 'combination' => 'PCM (Physics, Chemistry, Mathematics)'],
            Course::where('code', 'BA-ECO')->value('id') => ['selected' => 1, 'du_preference' => 3, 'jmc_preference' => 1, 'language' => $this->sub('ENG'), 'domains' => [$this->sub('MAT'), $this->sub('ECO')]],
        ]])->assertSessionHasNoErrors();

        $app = Application::where('user_id', $this->user->id)->first();
        $this->go('statements', [
            'statement_college' => "I would like to study at St. Stephen's College because of its long tradition of residential learning, its tutorial system and the chance to take part in societies such as the Shakespeare Society and the Planning Forum. I hope to contribute to college life through debating and community service.",
            'course_statement' => $app->courses()->pluck('id')->mapWithKeys(fn ($id) => [$id => 'I have enjoyed this subject throughout school and took part in olympiads and projects. I want to study it in depth and go on to research.'])->all(),
        ])->assertSessionHasNoErrors();

        foreach ($app->requiredDocumentTypes() as $type) {
            $file = in_array($type, ['photo', 'signature'], true) ? $this->goodImage($type) : UploadedFile::fake()->image("$type.png", 600, 800)->size(200);
            $this->actingAs($this->user)->post("/application/documents/$type", ['file' => $file])->assertSessionHasNoErrors();
        }
        $this->go('documents', ['photo_declaration' => '1'])->assertSessionHasNoErrors();

        return $app->refresh();
    }

    private function submit(): void
    {
        $this->actingAs($this->user)->post('/application/submit', ['declaration' => '1'])->assertRedirect('/applicant/dashboard');
    }

    private function pay(): Payment
    {
        $this->actingAs($this->user)->post('/payment/application', ['gateway' => 'sbi_epay'])->assertOk();
        $p = Payment::latest('id')->first();
        $sig = (new FakeGateway)->sign($p->order_no);
        $this->actingAs($this->user)->post('/payment/fake/complete', ['order_no' => $p->order_no, 'sig' => $sig, 'outcome' => 'success']);
        $this->post('/payment/sbi/response', ['order_no' => $p->order_no, 'sig' => $sig, 'outcome' => 'success']);

        return $p->refresh();
    }

    public function test_make_demo_data(): void
    {
        Notification::fake();

        $super = Admin::create(['name' => 'Portal Super Admin', 'email' => 'super@demo.test', 'password' => 'Demo@12345', 'role' => Roles::SUPER_ADMIN, 'is_active' => true, 'must_change_password' => false]);

        // 1. Priya: every step filled, ready to submit
        $this->applicant('Priya Thomas', 'priya@demo.test');
        $this->fillAll();

        // 2. Meera: submitted, fee not paid yet (used for the live payment walkthrough)
        $this->applicant('Meera George', 'meera@demo.test');
        $this->fillAll();
        $this->submit();

        // 3. Rahul: submitted, paid, call letter issued
        $this->applicant('Rahul Mathew', 'rahul@demo.test');
        $app = $this->fillAll();
        $this->submit();
        $this->assertTrue($this->pay()->isSuccess());
        $choice = $app->courses()->first();
        CallLetter::create(['application_id' => $app->id, 'application_course_id' => $choice->id, 'course_id' => $choice->course_id,
            'interview_date' => now()->addDays(10)->toDateString(), 'reporting_time' => '09:30', 'venue' => 'Seminar Room, Main Building', 'issued_by' => $super->id,
            ...collect(\App\Services\MeritService::cuetPart($choice))->mapWithKeys(fn ($v, $k) => ['cuet_'.$k => $v])->all()]);
        file_put_contents(storage_path('demo-course-id'), (string) $choice->course_id); // for the walkthrough
        // interview done: present, marked by two panel members
        $letter = CallLetter::where('application_id', $app->id)->first();
        $letter->forceFill(['attendance' => CallLetter::PRESENT, 'attendance_at' => now()])->save();
        foreach ([['Dr. Anil Kumar (Panel)', 'panel1@demo.test', 12.5], ['Dr. Susan John (Panel)', 'panel2@demo.test', 13]] as [$name, $email, $marks]) {
            $member = \App\Models\Admin::create(['name' => $name, 'email' => $email, 'password' => 'Demo@12345Staff', 'role' => \App\Support\Roles::INTERVIEW_PANEL, 'department_id' => $choice->course->department_id, 'is_active' => true, 'must_change_password' => false]);
            \App\Models\InterviewMark::create(['call_letter_id' => $letter->id, 'admin_id' => $member->id, 'marks' => $marks]);
        }

        // Website content
        Notice::create(['title' => 'UG Admissions 2027: online applications open', 'body' => 'Applications for undergraduate admission 2027-28 are now open on this portal.', 'audience' => 'public', 'is_published' => true, 'is_pinned' => true, 'in_ticker' => true, 'published_at' => now(), 'created_by' => $super->id]);
        CuetUpdate::create(['category' => 'news', 'title' => 'NTA opens CUET-UG 2027 registration', 'body' => 'Candidates can register on the NTA CUET-UG website. Choose your papers according to the courses you plan to apply for.', 'source' => 'nta', 'link_url' => 'https://cuet.nta.nic.in/', 'link_label' => 'CUET-UG website', 'is_published' => true, 'is_pinned' => true, 'published_at' => now()]);
        CuetUpdate::create(['category' => 'advisory', 'title' => 'Beware of fake admission websites', 'source' => 'du', 'is_published' => true, 'published_at' => now()->subDays(3)]);
        CuetUpdate::create(['category' => 'date', 'title' => 'Last date to register for CUET-UG', 'event_date' => now()->addDays(20)->toDateString(), 'source' => 'nta', 'is_published' => true, 'published_at' => now()]);
        CuetUpdate::create(['category' => 'date', 'title' => 'CUET-UG information bulletin released', 'event_date' => now()->subDays(5)->toDateString(), 'source' => 'nta', 'is_published' => true, 'published_at' => now()]);

        $this->assertSame(3, User::count());
    }
}
