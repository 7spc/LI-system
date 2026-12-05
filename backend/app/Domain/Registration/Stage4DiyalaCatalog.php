<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Support\Facades\DB;
use stdClass;

/** Read-only catalog check for the local synthetic review queue. */
final class Stage4DiyalaCatalog
{
    public const GOVERNORATE = '01KB0000000000000000000006';
    public const DISTRICT = '01KB0000000000000000000201';
    public const SUBDISTRICT = '01KB0000000000000000000202';
    public const BASELINE = 'Iraq Ministry of Planning, population estimates by governorate; https://cosit.gov.iq/index.php/ar/2013-01-31-08-43-38 ; LI catalog v1 (2026-11-24)';
    public const DISTRICT_SOURCE = 'Iraq Ministry of Planning; https://mop.gov.iq/archives/36762; LI catalog partial v1; announced administrative code 21101';
    public const SUBDISTRICT_SOURCE = 'Iraq Ministry of Planning; https://mop.gov.iq/archives/36762; LI catalog partial v1; announced administrative code 21102';

    public static function approvedPlace(): ?stdClass
    {
        $matches = DB::table('countries as c')
            ->join('governorates as g', 'g.country_id', '=', 'c.id')
            ->join('districts as d', 'd.governorate_id', '=', 'g.id')
            ->join('subdistricts as s', 's.district_id', '=', 'd.id')
            ->where([
                'c.id' => 'IQ', 'c.source_ref' => self::BASELINE,
                'g.id' => self::GOVERNORATE, 'g.code' => 'LI-IQ-DIYALA', 'g.source_ref' => self::BASELINE,
                'd.id' => self::DISTRICT, 'd.code' => 'LI-IQ-DIYALA-JALAWLA', 'd.source_ref' => self::DISTRICT_SOURCE,
                's.id' => self::SUBDISTRICT, 's.code' => 'LI-IQ-DIYALA-SAADIYA', 's.source_ref' => self::SUBDISTRICT_SOURCE,
            ])
            ->limit(2)->get(['g.name_ar as governorate', 'd.name_ar as district', 's.name_ar as subdistrict']);

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
