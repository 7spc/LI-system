<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $governorate = DB::table('governorates')
            ->where('country_id', 'IQ')->where('code', 'LI-IQ-HALABJA')->value('id');
        if ($governorate === null) {
            throw new RuntimeException('Halabja governorate reference is required.');
        }
        // Ministry-approved 2023 hierarchy; governorate established in 2025.
        // These identifiers are internal, not official statistical codes.
        $source = 'Iraq Ministry of Planning, 2023-07-09, https://mop.gov.iq/archives/12510; Law 7/2025, https://moj.gov.iq/view.9222/; partial LI catalog v1';
        $district = '01KB0000000000000000000101';
        DB::table('districts')->insert([
            'id' => $district, 'governorate_id' => $governorate,
            'code' => 'LI-IQ-HALABJA-CENTRAL', 'name_ar' => 'حلبجة',
            'name_en' => 'Halabja', 'source_ref' => $source,
        ]);
        // Regional order of 2024-05-09 promotes Khurmal within Halabja.
        // This draft has never merged; retain its original internal identity.
        DB::table('districts')->insert([
            'id' => '01KB0000000000000000000103', 'governorate_id' => $governorate,
            'code' => 'LI-IQ-HALABJA-KHURMAL', 'name_ar' => 'خورمال',
            'name_en' => 'Khurmal',
            'source_ref' => 'Kurdistan Region Presidency; https://presidency.gov.krd/ar/the-president-of-the-kurdistan-region-signs-an-order-making-khurmal-an-administrative-district/; effective 2024-05-09; national code unverified',
        ]);
        foreach ([
            ['01KB0000000000000000000102', 'LI-IQ-HALABJA-SIRWAN', 'سيروان', 'Sirwan'],
            ['01KB0000000000000000000104', 'LI-IQ-HALABJA-BIYARA', 'بيارة', 'Biyara'],
            ['01KB0000000000000000000105', 'LI-IQ-HALABJA-BAMU', 'بامو', 'Bamu'],
        ] as [$id, $code, $ar, $en]) {
            DB::table('subdistricts')->insert([
                'id' => $id, 'district_id' => $district, 'code' => $code,
                'name_ar' => $ar, 'name_en' => $en, 'source_ref' => $source,
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
