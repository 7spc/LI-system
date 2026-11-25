<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $governorate = DB::table('governorates')->where('country_id', 'IQ')
            ->where('code', 'LI-IQ-MAYSAN')->value('id');
        if ($governorate === null) {
            throw new RuntimeException('Required Maysan governorate reference missing.');
        }

        // The Ministry confirms the child code; the local district head's
        // reported statement corroborates the parent, not a certified directory.
        $parent = '01KB0000000000000000000239';
        $local = 'Al-Mirbad local administration report https://www.al-mirbad.com/detail/204637; council report https://www.al-mirbad.com/detail/206141; indexed excerpts checked 2026-11-25; parent subject to independent review';
        DB::table('districts')->insert([
            'id' => $parent, 'governorate_id' => $governorate,
            'code' => 'LI-IQ-MAYSAN-AMARA',
            'name_ar' => 'العمارة', 'name_en' => 'Al-Amara',
            'source_ref' => $local,
        ]);
        DB::table('subdistricts')->insert([
            'id' => '01KB0000000000000000000240', 'district_id' => $parent,
            'code' => 'LI-IQ-MAYSAN-TAYEB',
            'name_ar' => 'الطيب', 'name_en' => 'Al-Tayeb',
            'source_ref' => 'Iraq Ministry of Planning https://mop.gov.iq/archives/31734; announced 2025-06-22; administrative code 34013; '.$local,
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
