<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Partial Ministry-announced hierarchy only; no inference from historical candidate data.
        foreach ([
            ['01KB0000000000000000000201', 'LI-IQ-DIYALA', 'LI-IQ-DIYALA-JALAWLA', 'جلولاء', 'Jalawla', 'https://mop.gov.iq/archives/36762', '21101', [
                ['01KB0000000000000000000202', 'LI-IQ-DIYALA-SAADIYA', 'السعدية', 'Al-Saadiya', '21102'],
            ]],
            ['01KB0000000000000000000203', 'LI-IQ-BAGHDAD', 'LI-IQ-BAGHDAD-TARMIYA', 'الطارمية', 'Al-Tarmiya', 'https://mop.gov.iq/archives/37106', null, [
                ['01KB0000000000000000000204', 'LI-IQ-BAGHDAD-SAMA_TARMIYA', 'سما الطارمية', 'Sama Al-Tarmiya', '23094'],
            ]],
            ['01KB0000000000000000000205', 'LI-IQ-BABYLON', 'LI-IQ-BABYLON-MAHAWIL', 'المحاويل', 'Al-Mahawil', 'https://mop.gov.iq/archives/33921', null, [
                ['01KB0000000000000000000206', 'LI-IQ-BABYLON-TUNIS', 'تونس', 'Tunis', '24025'],
            ]],
            // Kifl is the centre of Nukhayla district, not a separate district.
            // Retain the first draft identifier; reserve the unused 0209 ID.
            ['01KB0000000000000000000207', 'LI-IQ-BABYLON', 'LI-IQ-BABYLON-KIFL', 'النخيلة (الكفل)', 'Al-Nukhayla (Al-Kifl)', 'https://mop.gov.iq/archives/36741; https://ninanews.com/website/News/Details?key=1278786', null, [
                ['01KB0000000000000000000208', 'LI-IQ-BABYLON-BORSIPPA', 'بورسيبا', 'Borsippa', '24082'],
                ['01KB0000000000000000000210', 'LI-IQ-BABYLON-RARANJIYA', 'الرارنجية', 'Al-Raranjiya', null, 'https://mop.gov.iq/archives/37601'],
            ]],
            ['01KB0000000000000000000211', 'LI-IQ-BASRA', 'LI-IQ-BASRA-SAFWAN', 'سفوان', 'Safwan', 'https://mop.gov.iq/archives/18487', '35111', [

            ]],
            ['01KB0000000000000000000212', 'LI-IQ-DHI_QAR', 'LI-IQ-DHI_QAR-NASIRIYA', 'الناصرية', 'Al-Nasiriya', 'https://mop.gov.iq/archives/40664', null, [
                ['01KB0000000000000000000213', 'LI-IQ-DHI_QAR-UR', 'أور', 'Ur', '33019'],
            ]],
        ] as [$id, $govCode, $code, $ar, $en, $url, $official, $children]) {
            $governorate = DB::table('governorates')->where('country_id', 'IQ')
                ->where('code', $govCode)->value('id');
            if ($governorate === null) {
                throw new RuntimeException('Required governorate reference missing.');
            }
            $source = 'Iraq Ministry of Planning; '.$url.'; LI catalog partial v1';
            DB::table('districts')->insert([
                'id' => $id, 'governorate_id' => $governorate, 'code' => $code,
                'name_ar' => $ar, 'name_en' => $en,
                'source_ref' => $source.($official === null ? '' : '; announced administrative code '.$official),
            ]);
            foreach ($children as $child) {
                [$childId, $childCode, $childAr, $childEn, $childOfficial] = $child;
                $childSource = isset($child[5]) ? 'Iraq Ministry of Planning; '.$child[5].'; LI catalog partial v1' : $source;
                DB::table('subdistricts')->insert([
                    'id' => $childId, 'district_id' => $id, 'code' => $childCode,
                    'name_ar' => $childAr, 'name_en' => $childEn,
                    'source_ref' => $childSource.($childOfficial === null ? '' : '; announced administrative code '.$childOfficial),
                ]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
