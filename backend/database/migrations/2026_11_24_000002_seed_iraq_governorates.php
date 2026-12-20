<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Stable application-owned identifiers, not official statistical or ISO subdivision codes.
        $baseline = 'Iraq Ministry of Planning, population estimates by governorate; https://cosit.gov.iq/index.php/ar/2013-01-31-08-43-38 ; LI catalog v1 (2026-11-24)';
        $halabja = 'Iraqi Gazette 4824, Law 7/2025; https://moj.gov.iq/view.9222/ ; Gazette 4825, Decree 21/2025; https://www.moj.gov.iq/view.9248/ ; LI catalog v1';
        DB::table('countries')->insert(['id' => 'IQ', 'name_ar' => 'العراق', 'name_en' => 'Iraq', 'source_ref' => $baseline]);
        foreach ([
            ['01KB0000000000000000000001', 'LI-IQ-ANBAR', 'الأنبار', 'Anbar'],
            ['01KB0000000000000000000002', 'LI-IQ-BABYLON', 'بابل', 'Babylon'],
            ['01KB0000000000000000000003', 'LI-IQ-BAGHDAD', 'بغداد', 'Baghdad'],
            ['01KB0000000000000000000004', 'LI-IQ-BASRA', 'البصرة', 'Basra'],
            ['01KB0000000000000000000005', 'LI-IQ-DHI_QAR', 'ذي قار', 'Dhi Qar'],
            ['01KB0000000000000000000006', 'LI-IQ-DIYALA', 'ديالى', 'Diyala'],
            ['01KB0000000000000000000007', 'LI-IQ-DUHOK', 'دهوك', 'Duhok'],
            ['01KB0000000000000000000008', 'LI-IQ-ERBIL', 'أربيل', 'Erbil'],
            ['01KB0000000000000000000009', 'LI-IQ-HALABJA', 'حلبجة', 'Halabja'],
            ['01KB0000000000000000000010', 'LI-IQ-KARBALA', 'كربلاء', 'Karbala'],
            ['01KB0000000000000000000011', 'LI-IQ-KIRKUK', 'كركوك', 'Kirkuk'],
            ['01KB0000000000000000000012', 'LI-IQ-MAYSAN', 'ميسان', 'Maysan'],
            ['01KB0000000000000000000013', 'LI-IQ-MUTHANNA', 'المثنى', 'Muthanna'],
            ['01KB0000000000000000000014', 'LI-IQ-NAJAF', 'النجف', 'Najaf'],
            ['01KB0000000000000000000015', 'LI-IQ-NINEVEH', 'نينوى', 'Nineveh'],
            ['01KB0000000000000000000016', 'LI-IQ-QADISIYAH', 'القادسية', 'Al-Qadisiyah'],
            ['01KB0000000000000000000017', 'LI-IQ-SALAH_AL_DIN', 'صلاح الدين', 'Salah Al-Din'],
            ['01KB0000000000000000000018', 'LI-IQ-SULAYMANIYAH', 'السليمانية', 'Sulaymaniyah'],
            ['01KB0000000000000000000019', 'LI-IQ-WASIT', 'واسط', 'Wasit'],
        ] as [$id, $code, $ar, $en]) {
            DB::table('governorates')->insert([
                'id' => $id, 'country_id' => 'IQ', 'code' => $code,
                'name_ar' => $ar, 'name_en' => $en,
                'source_ref' => $code === 'LI-IQ-HALABJA' ? $halabja : $baseline,
            ]);
        }
        // District/subdistrict source codes and current parent relationships require a separately reviewed snapshot.
    }

    public function down(): void
    {
        throw new RuntimeException('Geographic catalog is forward-only; preserve existing references.');
    }
};
