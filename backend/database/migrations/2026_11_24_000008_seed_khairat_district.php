<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $governorate = DB::table('governorates')->where('country_id', 'IQ')
            ->where('code', 'LI-IQ-KARBALA')->value('id');
        if ($governorate === null) {
            throw new RuntimeException('Required Karbala governorate reference missing.');
        }
        DB::table('districts')->insert([
            'id' => '01KB0000000000000000000228',
            'governorate_id' => $governorate,
            'code' => 'LI-IQ-KARBALA-KHAIRAT',
            'name_ar' => 'الخيرات',
            'name_en' => 'Al-Khairat',
            'source_ref' => 'Iraq Ministry of Planning; https://mop.gov.iq/archives/37453; announced 2026-05-13; district promotion; announced administrative code 25071',
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
