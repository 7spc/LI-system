<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Ministry announcements explicitly name these parents. Preserve stable IDs.
        $nasiriya = DB::table('districts as d')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')
            ->where('g.code', 'LI-IQ-DHI_QAR')
            ->where('d.code', 'LI-IQ-DHI_QAR-NASIRIYA')
            ->value('d.id');
        $diyala = DB::table('governorates')->where('country_id', 'IQ')
            ->where('code', 'LI-IQ-DIYALA')->value('id');
        if ($nasiriya !== '01KB0000000000000000000212' || $diyala === null) {
            throw new RuntimeException('Required geographic parent missing or unexpected.');
        }

        $nasiriyaSource = 'Iraq Ministry of Planning; https://mop.gov.iq/archives/40664; announced 2026-11-22; administrative code ';
        $corrected = DB::table('subdistricts')
            ->where('id', '01KB0000000000000000000213')
            ->where('district_id', $nasiriya)
            ->where('code', 'LI-IQ-DHI_QAR-UR')
            ->where('name_ar', 'أور')
            ->where('source_ref', 'like', '%archives/40664%33019')
            ->update([
                'name_ar' => 'أور الجديدة',
                'name_en' => 'New Ur',
                'source_ref' => $nasiriyaSource.'33019',
            ]);
        if ($corrected !== 1) {
            throw new RuntimeException('Unexpected prior New Ur reference; review before migration.');
        }

        $muqdadiya = '01KB0000000000000000000214';
        $senselSource = 'Iraq Ministry of Planning; https://mop.gov.iq/archives/33188; announced 2025-09-03';
        DB::table('districts')->insert([
            'id' => $muqdadiya, 'governorate_id' => $diyala,
            'code' => 'LI-IQ-DIYALA-MUQDADIYA',
            'name_ar' => 'المقدادية', 'name_en' => 'Al-Muqdadiya',
            'source_ref' => $senselSource,
        ]);
        DB::table('subdistricts')->insert([
            [
                'id' => '01KB0000000000000000000215', 'district_id' => $muqdadiya,
                'code' => 'LI-IQ-DIYALA-SENSEL',
                'name_ar' => 'سنسل', 'name_en' => 'Sensel',
                'source_ref' => $senselSource.'; announced administrative code 21024',
            ],
            [
                'id' => '01KB0000000000000000000216', 'district_id' => $nasiriya,
                'code' => 'LI-IQ-DHI_QAR-ERIDU',
                'name_ar' => 'أريدو', 'name_en' => 'Eridu',
                'source_ref' => $nasiriyaSource.'33017',
            ],
            [
                'id' => '01KB0000000000000000000217', 'district_id' => $nasiriya,
                'code' => 'LI-IQ-DHI_QAR-NEW_DHI_QAR',
                'name_ar' => 'ذي قار الجديدة', 'name_en' => 'New Dhi Qar',
                'source_ref' => $nasiriyaSource.'33018',
            ],
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
