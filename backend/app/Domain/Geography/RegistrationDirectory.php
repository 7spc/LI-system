<?php

declare(strict_types=1);

namespace App\Domain\Geography;

final class RegistrationDirectory
{
    public static function tree(): array
    {
        $tree = [];
        foreach (\Illuminate\Support\Facades\DB::selectFromWriteConnection(
            'SELECT province,district,area FROM lab_registration.registration_places ORDER BY province,district,area'
        ) as $row) {
            $tree[$row->province][$row->district] ??= [];
            if ($row->area && ! in_array($row->area, $tree[$row->province][$row->district], true)) {
                $tree[$row->province][$row->district][] = $row->area;
            }
        }
        return $tree;
    }

    public static function basis(array $data): string
    {
        $rows = \Illuminate\Support\Facades\DB::selectFromWriteConnection(
            'SELECT basis FROM lab_registration.place_sources WHERE province=? AND district=? AND area=? LIMIT 2',
            [$data['governorate'], $data['district'], $data['subdistrict']]
        );

        return count($rows) === 1 ? $rows[0]->basis : 'review';
    }

    public static function contains(array $data): bool
    {
        if (self::basis($data) === 'review') {
            return false;
        }
        if (! empty($data['location'])) {
            [$lat, $lon] = array_map('floatval', explode(',', $data['location']));
            return $lat >= 29 && $lat <= 37.5 && $lon >= 38.7 && $lon <= 48.7;
        }
        return true;
    }
}
