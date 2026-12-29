<?php

namespace Database\Seeders;

use App\Models\CuetUpdate;
use Illuminate\Database\Seeder;

/** Starting links for the CUET page. Admin edits them under CUET Page. Runs only on an empty table. */
class CuetSeeder extends Seeder
{
    public function run(): void
    {
        if (CuetUpdate::exists()) {
            return;
        }
        $rows = [
            ['title' => 'NTA CUET-UG official website', 'link_url' => 'https://cuet.nta.nic.in/', 'link_label' => 'CUET-UG (NTA)', 'source' => 'nta'],
            ['title' => 'University of Delhi CSAS (UG) portal', 'link_url' => 'https://admission.uod.ac.in/', 'link_label' => 'DU CSAS (UG) portal', 'source' => 'du'],
        ];
        foreach ($rows as $r) {
            CuetUpdate::create($r + ['category' => CuetUpdate::LINK, 'is_published' => true, 'published_at' => now()->subDays(8)]);
        }
        CuetUpdate::create(['category' => CuetUpdate::DATE, 'title' => 'CUET-UG 2027 schedule', 'event_date_label' => 'To be announced by NTA', 'source' => 'nta', 'is_published' => true, 'published_at' => now()->subDays(8)]);
    }
}
