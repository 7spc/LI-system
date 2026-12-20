<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The promotion decision is explicit, but its published code is duplicated.
        // Keep application-owned IDs and codes; do not assign either official code.
        $promotion = 'Iraq Ministry of Planning; https://mop.gov.iq/archives/31571; announced 2025-06-03; district promotion confirmed; official code unresolved';
        foreach ([
            ['01KB0000000000000000000224', 'LI-IQ-BASRA', 'LI-IQ-BASRA-IZZ_AL_DIN_SALIM', 'عز الدين سليم', 'Izz Al-Din Salim', $promotion],
            ['01KB0000000000000000000225', 'LI-IQ-BABYLON', 'LI-IQ-BABYLON-ISKANDARIYA', 'الإسكندرية', 'Al-Iskandariya', $promotion],
            ['01KB0000000000000000000226', 'LI-IQ-BASRA', 'LI-IQ-BASRA-ZUBAIR', 'الزبير', 'Al-Zubair', 'Iraq Ministry of Planning; annual achievements report 2024, regional and local development activities, item 26; Al-Khor parent'],
        ] as [$id, $governorateCode, $code, $ar, $en, $source]) {
            $governorate = DB::table('governorates')->where('country_id', 'IQ')
                ->where('code', $governorateCode)->value('id');
            if ($governorate === null) {
                throw new RuntimeException('Required Iraqi governorate reference missing.');
            }
            DB::table('districts')->insert([
                'id' => $id, 'governorate_id' => $governorate,
                'code' => $code, 'name_ar' => $ar, 'name_en' => $en,
                'source_ref' => $source,
            ]);
        }

        DB::table('subdistricts')->insert([
            'id' => '01KB0000000000000000000227',
            'district_id' => '01KB0000000000000000000226',
            'code' => 'LI-IQ-BASRA-KHOR',
            'name_ar' => 'الخور', 'name_en' => 'Al-Khor',
            'source_ref' => 'Iraq Ministry of Planning; https://mop.gov.iq/archives/18487; announced 2024-01-21; parent corroborated by annual achievements report 2024 item 26; announced administrative code 35034',
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
