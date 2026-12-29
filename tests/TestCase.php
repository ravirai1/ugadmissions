<?php

namespace Tests;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests switch between users in one session, which a real browser cannot do without logging in.
     * Forget the password fingerprint AuthenticateSession keeps, so the switch is not treated as a
     * password change on another device.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        if ($this->app->bound('session.store')) {
            $store = $this->app['session.store'];
            $store->forget(['password_hash_web', 'password_hash_admin']);
            $store->save(); // the next request reloads the session from its handler
        }

        // An applicant always signs in on the web guard, even right after a test acted as staff
        // (actingAs($admin, 'admin') makes 'admin' the default guard for the rest of the test).
        $guard ??= $user instanceof User ? 'web' : null;

        return parent::actingAs($user, $guard);
    }

    /**
     * Reads a downloaded .xlsx back as sheet title => rows (each row an array of cell values).
     *
     * @return array<string, array<int, array<int, mixed>>>
     */
    protected function xlsxSheets(TestResponse $res): array
    {
        $this->assertStringContainsString('spreadsheetml', (string) $res->headers->get('Content-Type'));
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $res->streamedContent());
        try {
            $book = IOFactory::createReader('Xlsx')->load($file);
            $sheets = [];
            foreach ($book->getAllSheets() as $sheet) {
                $sheets[$sheet->getTitle()] = $sheet->toArray(null, false, false, false);
            }

            return $sheets;
        } finally {
            @unlink($file);
        }
    }

    /** All the text of an .xlsx download, for assertStringContainsString checks. */
    protected function xlsxText(TestResponse $res): string
    {
        return collect($this->xlsxSheets($res))->flatten()->implode("\n");
    }
}
