<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Course;
use App\Models\CuetUpdate;
use App\Support\Roles;
use Database\Seeders\CuetSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CuetPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = Roles::ADMIN)
    {
        $a = Admin::create(['name' => 'Staff', 'email' => $role.uniqid().'@ststephens.edu', 'password' => 'Str0ng@Passw0rd', 'role' => $role, 'is_active' => true, 'must_change_password' => false]);

        return $this->actingAs($a, 'admin')->withSession(['admin_otp_verified' => true, 'admin_last_activity' => time()]);
    }

    public function test_public_page_shows_updates_dates_links_and_course_subjects(): void
    {
        $this->seed([MasterDataSeeder::class, CuetSeeder::class]);
        CuetUpdate::create(['category' => 'news', 'title' => 'CUET-UG 2027 registration opens', 'body' => 'Apply on the NTA site.', 'link_url' => 'https://cuet.nta.nic.in/notice.pdf', 'source' => 'nta', 'is_published' => true, 'is_pinned' => true, 'published_at' => now()]);
        CuetUpdate::create(['category' => 'advisory', 'title' => 'Advisory on fake websites', 'source' => 'du', 'is_published' => true, 'published_at' => now()->subDays(10)]);
        CuetUpdate::create(['category' => 'news', 'title' => 'Draft item', 'source' => 'nta', 'is_published' => false]);
        CuetUpdate::create(['category' => 'date', 'title' => 'Last date to register', 'event_date' => now()->addDays(5)->toDateString(), 'source' => 'nta', 'is_published' => true, 'published_at' => now()]);
        CuetUpdate::create(['category' => 'date', 'title' => 'Bulletin released', 'event_date' => now()->subDays(5)->toDateString(), 'source' => 'nta', 'is_published' => true, 'published_at' => now()]);

        $r = $this->get('/cuet')->assertOk()
            ->assertSee('CUET-UG 2027 registration opens')->assertSee('New')
            ->assertSee('Advisory on fake websites')->assertDontSee('Draft item')
            ->assertSeeInOrder(['Bulletin released', 'Last date to register', 'CUET-UG 2027 schedule'])
            ->assertSee('Upcoming')->assertSee('Over')
            ->assertSee('https://cuet.nta.nic.in/', false)
            ->assertSee(Course::where('code', 'BA-ECO')->value('name'))
            ->assertSee('including Mathematics')
            ->assertSee('fa-file-pdf', false);

        $this->get('/cuet?type=advisory')->assertOk()->assertSee('Advisory on fake websites')->assertDontSee('CUET-UG 2027 registration opens</h6>', false);
        $this->get('/')->assertSee(route('cuet'), false); // menu link
    }

    public function test_admin_manages_cuet_items(): void
    {
        $base = '/'.config('admissions.admin_path').'/cuet';
        $this->admin(Roles::HELPDESK)->get($base)->assertForbidden();

        $this->admin()->get($base)->assertOk()->assertSee('CUET Page');
        $this->admin()->post($base, ['category' => 'date', 'source' => 'nta', 'title' => 'Exam'])->assertSessionHasErrors('event_date');
        $this->admin()->post($base, ['category' => 'link', 'source' => 'nta', 'title' => 'NTA', 'link_url' => 'javascript:alert(1)'])->assertSessionHasErrors('link_url');
        $this->admin()->post($base, ['category' => 'news', 'source' => 'du', 'title' => 'Seat matrix out', 'link_url' => 'https://example.org/a.pdf', 'is_published' => '1'])
            ->assertRedirect(route('admin.cuet.index'));

        $item = CuetUpdate::firstOrFail();
        $this->assertNotNull($item->published_at);
        $this->admin()->put("$base/{$item->id}", ['category' => 'date', 'source' => 'du', 'title' => 'Seat matrix out', 'event_date_label' => 'Second week of May'])->assertRedirect();
        $this->assertSame('Second week of May', $item->fresh()->dateText());
        $this->assertFalse($item->fresh()->is_published);
        $this->get('/cuet')->assertDontSee('Seat matrix out');

        $this->admin()->delete("$base/{$item->id}")->assertRedirect();
        $this->assertDatabaseCount('cuet_updates', 0);
    }
}
