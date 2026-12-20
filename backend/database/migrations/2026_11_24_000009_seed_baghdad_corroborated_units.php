<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $governorate = DB::table('governorates')->where('country_id', 'IQ')
            ->where('code', 'LI-IQ-BAGHDAD')->value('id');
        if ($governorate === null) {
            throw new RuntimeException('Required Baghdad governorate reference missing.');
        }
        $abstract = 'Iraq CSGIS; https://cosit.gov.iq/documents/AAS2024/01.pdf; Table 1/5, PDF page 14; 2024 statistical hierarchy';
        foreach ([
            ['01KB0000000000000000000229', 'LI-IQ-BAGHDAD-RISAFA', 'الرصافة', 'Al-Risafa',
                '01KB0000000000000000000230', 'LI-IQ-BAGHDAD-ZAAFARANIYA', 'الزعفرانية', 'Al-Zaafaraniya',
                'Ministry statement reported by NINA; https://ninanews.com/website/News/Details?Key=1026064; announced administrative code 23015'],
            ['01KB0000000000000000000231', 'LI-IQ-BAGHDAD-ADHAMIYA', 'الأعظمية', 'Al-Adhamiya',
                '01KB0000000000000000000232', 'LI-IQ-BAGHDAD-RABEE', 'الربيع', 'Al-Rabee',
                'Iraq Ministry of Planning; https://mop.gov.iq/archives/24606; map approval 2024-08-15; official code unverified'],
        ] as [$id, $code, $ar, $en, $childId, $childCode, $childAr, $childEn, $evidence]) {
            DB::table('districts')->insert([
                'id' => $id, 'governorate_id' => $governorate, 'code' => $code,
                'name_ar' => $ar, 'name_en' => $en, 'source_ref' => $abstract,
            ]);
            DB::table('subdistricts')->insert([
                'id' => $childId, 'district_id' => $id, 'code' => $childCode,
                'name_ar' => $childAr, 'name_en' => $childEn,
                'source_ref' => $abstract.'; '.$evidence,
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
