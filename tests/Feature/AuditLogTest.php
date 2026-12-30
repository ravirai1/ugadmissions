<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): Admin
    {
        return Admin::create(['name' => ucfirst($role).' Staff', 'email' => $role.uniqid().'@ststephens.edu', 'password' => 'Str0ng@Passw0rd', 'role' => $role, 'is_active' => true, 'must_change_password' => false]);
    }

    private function as(Admin $a)
    {
        return $this->actingAs($a, 'admin')->withSession(['admin_otp_verified' => true, 'admin_last_activity' => time()]);
    }

    public function test_every_change_by_applicants_staff_and_system_is_logged_with_old_and_new_values(): void
    {
        $this->seed(MasterDataSeeder::class);

        // system / self: a new account is logged as the applicant's own action, password never stored
        $user = User::factory()->create(['name' => 'Asha Thomas', 'cuet_no' => '270000000001']);
        $created = AuditLog::where('action', 'user.created')->where('subject_id', $user->id)->sole();
        $this->assertSame(AuditLog::APPLICANT, $created->actor_type);
        $this->assertSame($user->id, $created->user_id);
        $this->assertSame('(changed)', $created->new_values['password']);
        $this->assertArrayNotHasKey('remember_token', $created->new_values);

        // applicant edits their application: field-level old and new values, linked to the application
        $this->actingAs($user);
        $app = new Application;
        $app->user_id = $user->id;
        $app->forceFill(['status' => Application::DRAFT, 'gender' => 'Female', 'application_no' => 'SSC27000123'])->save();
        $app->forceFill(['gender' => 'Male'])->save();
        $log = AuditLog::where('action', 'application.updated')->sole();
        $this->assertSame(AuditLog::APPLICANT, $log->actor_type);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($app->id, $log->application_id);
        $this->assertSame(['gender' => 'Female'], $log->old_values);
        $this->assertSame(['gender' => 'Male'], $log->new_values);

        // saving without a real change, or touching only timestamps / login stamps, writes nothing
        $count = AuditLog::count();
        $app->save();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => '10.0.0.1'])->save();
        $this->assertSame($count, AuditLog::count());

        $user->update(['password' => 'N3w-Passw0rd!x']);
        $pw = AuditLog::where('action', 'user.updated')->latest('id')->first();
        $this->assertSame(['password' => '(changed)'], $pw->old_values);
        $this->assertSame(['password' => '(changed)'], $pw->new_values);
        $this->assertStringNotContainsString('$2y$', json_encode($pw->getAttributes()));

        // staff change: actor is the staff member even with an applicant session around
        Auth::guard('web')->forgetUser();
        $admin = $this->staff(Roles::ADMIN);
        $this->actingAs($admin, 'admin');
        $course = Course::first();
        $course->update(['seats' => ['UR' => 7]]);
        $c = AuditLog::where('action', 'course.updated')->sole();
        $this->assertSame(AuditLog::STAFF, $c->actor_type);
        $this->assertSame($admin->id, $c->admin_id);
        $this->assertSame(['UR' => 7], json_decode($c->new_values['seats'], true));

        // deletes keep the last values, and the application's history survives its deletion
        $app->delete();
        $del = AuditLog::where('action', 'application.deleted')->sole();
        $this->assertSame('Male', $del->old_values['gender']);
        $this->assertSame(3, AuditLog::where('application_id', $app->id)->count()); // created, updated, deleted

        // the log is append-only
        $this->expectException(LogicException::class);
        $c->update(['action' => 'tampered']);
    }

    public function test_audit_rows_cannot_be_deleted(): void
    {
        $row = AuditLog::record('test.entry');
        $this->assertSame(AuditLog::SYSTEM, $row->actor_type);
        $this->expectException(LogicException::class);
        $row->delete();
    }

    public function test_super_admin_filters_and_exports_the_audit_log(): void
    {
        $user = User::factory()->create(['name' => 'Asha Thomas']);
        $this->actingAs($user);
        $app = new Application;
        $app->user_id = $user->id;
        $app->forceFill(['status' => 'draft', 'gender' => 'Female', 'application_no' => 'SSC27000456'])->save();
        $app->forceFill(['gender' => 'Male'])->save();
        Auth::guard('web')->forgetUser();

        $super = $this->staff(Roles::SUPER_ADMIN);
        $base = '/'.config('admissions.admin_path').'/security/audit-log';
        $this->as($this->staff(Roles::ADMIN))->get($base)->assertForbidden();
        $this->as($this->staff(Roles::ADMIN))->get("$base/export")->assertForbidden();

        $this->as($super)->get($base)->assertOk()->assertSee('application.updated')->assertSee('Asha Thomas')->assertSee('Applicant');
        $this->as($super)->get("$base?application=SSC27000456&actor=applicant")->assertOk()->assertSee('application.updated');
        $this->as($super)->get("$base?actor=staff")->assertOk()->assertDontSee('application.updated');
        $this->as($super)->get("$base?q=Asha")->assertOk()->assertSee('application.updated');
        $this->as($super)->get("$base?action=bad'quote")->assertSessionHasErrors('action');

        $sheets = $this->xlsxSheets($this->as($super)->get("$base/export?application=SSC27000456"));
        $rows = $sheets['Audit log'];
        $header = array_flip($rows[0]);
        $updated = collect($rows)->first(fn ($r) => $r[$header['Action']] === 'application.updated');
        $this->assertSame('Applicant', $updated[$header['Who']]);
        $this->assertSame('SSC27000456', $updated[$header['Application no']]);
        $this->assertSame('gender: Female → Male', $updated[$header['Changes (old → new)']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'audit.export', 'admin_id' => $super->id]);
    }
}
