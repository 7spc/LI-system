<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $governorate = DB::table('governorates')->where('country_id', 'IQ')
            ->where('code', 'LI-IQ-KIRKUK')->value('id');
        if ($governorate === null) {
            throw new RuntimeException('Required Kirkuk governorate reference missing.');
        }

        $district = '01KB0000000000000000000233';
        $source = 'Iraq CSGIS; https://cosit.gov.iq/documents/AAS2024/01.pdf; Table 1/5, PDF index 10; 2024 statistical hierarchy';
        DB::table('districts')->insert([
            'id' => $district, 'governorate_id' => $governorate,
            'code' => 'LI-IQ-KIRKUK-CENTRAL',
            'name_ar' => 'كركوك', 'name_en' => 'Kirkuk',
            'source_ref' => $source,
        ]);
        foreach ([
            ['01KB0000000000000000000234', 'LI-IQ-KIRKUK-QARA_HANJEER', 'قره هنجير (الربيع)', 'Qara Hanjeer (Al-Rabeea)'],
            ['01KB0000000000000000000235', 'LI-IQ-KIRKUK-SHWAN', 'شوان', 'Shwan'],
            ['01KB0000000000000000000236', 'LI-IQ-KIRKUK-MULTAQA', 'الملتقى (ملا عبد الله)', 'Al-Multaqa (Mulla Abdullah)'],
            ['01KB0000000000000000000237', 'LI-IQ-KIRKUK-YAYCHI', 'يايجي', 'Yaychi'],
            ['01KB0000000000000000000238', 'LI-IQ-KIRKUK-ALTUN_KUPRI', 'التون كوبري', 'Altun Kupri'],
        ] as [$id, $code, $ar, $en]) {
            DB::table('subdistricts')->insert([
                'id' => $id, 'district_id' => $district, 'code' => $code,
                'name_ar' => $ar, 'name_en' => $en,
                'source_ref' => $source.'; Ministry of Planning https://mop.gov.iq/archives/24606; official code unverified',
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
