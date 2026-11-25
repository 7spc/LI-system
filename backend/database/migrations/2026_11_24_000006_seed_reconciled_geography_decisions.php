<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Explicit Ministry decisions only. Historical codes remain in the review catalog.
        foreach ([
            ['01KB0000000000000000000218', 'LI-IQ-DIYALA', 'LI-IQ-DIYALA-MANDALI', 'مندلي', 'Mandali', '10184', '2023-03-12', '21082', []],
            ['01KB0000000000000000000219', 'LI-IQ-DIYALA', 'LI-IQ-DIYALA-QARA_TAPA', 'قره تبه', 'Qara Tapa', '31879', '2025-07-02', '2109', [['01KB0000000000000000000220', 'LI-IQ-DIYALA-JABBARA', 'جبارة', 'Jabbara', '21092'], ['01KB0000000000000000000221', 'LI-IQ-DIYALA-KOKS', 'كوكس', 'Koks', '21093']]],
            ['01KB0000000000000000000222', 'LI-IQ-DHI_QAR', 'LI-IQ-DHI_QAR-QALAT_SIKAR', 'قلعة سكر', 'Qalat Sikar', '33156', '2025-09-01', null, [['01KB0000000000000000000223', 'LI-IQ-DHI_QAR-SALIHIYA', 'الصالحية', 'Al-Salihiya', '33092']]],
        ] as [$id, $governorateCode, $code, $ar, $en, $article, $date, $official, $children]) {
            $governorate = DB::table('governorates')->where('country_id', 'IQ')
                ->where('code', $governorateCode)->value('id');
            if ($governorate === null) {
                throw new RuntimeException('Required Iraqi governorate reference missing.');
            }
            $source = 'Iraq Ministry of Planning; https://mop.gov.iq/archives/'.$article.'; announced '.$date;
            DB::table('districts')->insert([
                'id' => $id, 'governorate_id' => $governorate,
                'code' => $code, 'name_ar' => $ar, 'name_en' => $en,
                'source_ref' => $source.($official === null ? '' : '; announced administrative code '.$official),
            ]);
            foreach ($children as [$childId, $childCode, $childAr, $childEn, $childOfficial]) {
                DB::table('subdistricts')->insert([
                    'id' => $childId, 'district_id' => $id, 'code' => $childCode,
                    'name_ar' => $childAr, 'name_en' => $childEn,
                    'source_ref' => $source.'; announced administrative code '.$childOfficial,
                ]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
