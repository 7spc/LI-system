<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GeographyTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_iraq_governorate_catalog_has_stable_unique_entries(): void
    {
        $rows = DB::table('governorates')->where('country_id', 'IQ')->get();
        $this->assertCount(19, $rows);
        $this->assertCount(19, $rows->pluck('code')->unique());
        $this->assertSame('العراق', DB::table('countries')->where('id', 'IQ')->value('name_ar'));
        $halabja = $rows->firstWhere('code', 'LI-IQ-HALABJA');
        $this->assertNotNull($halabja);
        $this->assertSame('حلبجة', $halabja->name_ar);
        $this->assertStringContainsString('Law 7/2025', $halabja->source_ref);
    }

    public function test_halabja_documented_hierarchy(): void
    {
        $governorate = DB::table('governorates')->where('country_id', 'IQ')->where('code', 'LI-IQ-HALABJA')->value('id');
        $this->assertNotNull($governorate);
        $district = DB::table('districts')->where('governorate_id', $governorate)->where('code', 'LI-IQ-HALABJA-CENTRAL')->first();
        $this->assertNotNull($district);
        $this->assertSame('حلبجة', $district->name_ar);
        $this->assertStringContainsString('https://mop.gov.iq/archives/12510', $district->source_ref);
        $this->assertSame(
            ['LI-IQ-HALABJA-BAMU', 'LI-IQ-HALABJA-BIYARA', 'LI-IQ-HALABJA-KHURMAL', 'LI-IQ-HALABJA-SIRWAN'],
            DB::table('subdistricts')->where('district_id', $district->id)->whereIn('code', [
                'LI-IQ-HALABJA-BAMU', 'LI-IQ-HALABJA-BIYARA', 'LI-IQ-HALABJA-KHURMAL', 'LI-IQ-HALABJA-SIRWAN',
            ])->orderBy('code')->pluck('code')->all()
        );
    }

    public function test_ministry_updates_have_expected_parent_and_source(): void
    {
        $rows = DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->whereIn('s.code', ['LI-IQ-DIYALA-SAADIYA', 'LI-IQ-BAGHDAD-SAMA_TARMIYA',
                'LI-IQ-BABYLON-TUNIS', 'LI-IQ-BABYLON-BORSIPPA', 'LI-IQ-BABYLON-RARANJIYA', 'LI-IQ-DHI_QAR-UR'])
            ->get(['s.code', 's.source_ref', 'd.code as district_code', 'g.code as governorate_code'])
            ->keyBy('code');
        $this->assertCount(6, $rows);
        foreach ([
            'LI-IQ-DIYALA-SAADIYA' => 'LI-IQ-DIYALA-JALAWLA',
            'LI-IQ-BAGHDAD-SAMA_TARMIYA' => 'LI-IQ-BAGHDAD-TARMIYA',
            'LI-IQ-BABYLON-TUNIS' => 'LI-IQ-BABYLON-MAHAWIL',
            'LI-IQ-BABYLON-BORSIPPA' => 'LI-IQ-BABYLON-KIFL',
            'LI-IQ-BABYLON-RARANJIYA' => 'LI-IQ-BABYLON-NUKHAYLA',
            'LI-IQ-DHI_QAR-UR' => 'LI-IQ-DHI_QAR-NASIRIYA',
        ] as $child => $parent) {
            $this->assertSame($parent, $rows[$child]->district_code);
            $this->assertStringStartsWith($rows[$child]->governorate_code.'-', $parent);
            $this->assertStringContainsString('https://mop.gov.iq/archives/', $rows[$child]->source_ref);
        }
        $this->assertSame(1, DB::table('districts')->where('code', 'LI-IQ-BASRA-SAFWAN')->count());
    }

    public function test_verified_additions_preserve_new_ur_identity_and_parent(): void
    {
        $expected = [
            'LI-IQ-DIYALA-SENSEL' => ['سنسل', 'LI-IQ-DIYALA-MUQDADIYA', 'LI-IQ-DIYALA', '21024', '33188'],
            'LI-IQ-DHI_QAR-ERIDU' => ['أريدو', 'LI-IQ-DHI_QAR-NASIRIYA', 'LI-IQ-DHI_QAR', '33017', '40664'],
            'LI-IQ-DHI_QAR-NEW_DHI_QAR' => ['ذي قار الجديدة', 'LI-IQ-DHI_QAR-NASIRIYA', 'LI-IQ-DHI_QAR', '33018', '40664'],
            'LI-IQ-DHI_QAR-UR' => ['أور الجديدة', 'LI-IQ-DHI_QAR-NASIRIYA', 'LI-IQ-DHI_QAR', '33019', '40664'],
        ];
        $rows = DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')
            ->whereIn('s.code', array_keys($expected))
            ->get(['s.id', 's.code', 's.name_ar', 's.source_ref', 'd.code as district_code', 'g.code as governorate_code']);
        $this->assertCount(4, $rows);
        $this->assertCount(4, $rows->pluck('code')->unique());
        $rows = $rows->keyBy('code');
        foreach ($expected as $code => [$name, $district, $governorate, $official, $article]) {
            $row = $rows[$code];
            $this->assertSame($name, $row->name_ar);
            $this->assertSame($district, $row->district_code);
            $this->assertSame($governorate, $row->governorate_code);
            $this->assertStringContainsString('https://mop.gov.iq/archives/'.$article, $row->source_ref);
            $this->assertStringEndsWith($official, $row->source_ref);
        }
        $this->assertSame('01KB0000000000000000000213', $rows['LI-IQ-DHI_QAR-UR']->id);
        $this->assertStringNotContainsString('33016', $rows['LI-IQ-DHI_QAR-UR']->source_ref);
    }

    public function test_geography_integrity_and_tenant_isolation(): void
    {
        $config = config('database.connections.pgsql');
        $config['username'] = getenv('TEST_OWNER_USERNAME') ?: 'postgres';
        $config['password'] = getenv('TEST_OWNER_PASSWORD') ?: '';
        config(['database.connections.geo_owner' => $config]);
        $owner = DB::connection('geo_owner');
        $g1 = (string) Str::ulid();
        $g2 = (string) Str::ulid();
        $d = (string) Str::ulid();
        $s = (string) Str::ulid();
        $a = (string) Str::ulid();
        $b = (string) Str::ulid();
        $ref = ['name_ar' => 'Synthetic', 'name_en' => 'Synthetic', 'source_ref' => 'test-only'];
        $owner->table('countries')->insertOrIgnore(['id' => 'ZZ'] + $ref);
        foreach ([$g1, $g2] as $g) {
            $owner->table('governorates')->insert(['id' => $g, 'country_id' => 'ZZ', 'code' => $g] + $ref);
        }
        $owner->table('districts')->insert(['id' => $d, 'governorate_id' => $g1, 'code' => $d] + $ref);
        $owner->table('subdistricts')->insert(['id' => $s, 'district_id' => $d, 'code' => $s] + $ref);
        try {
            foreach ([$a, $b] as $id) {
                $owner->table('organizations')->insert(['id' => $id, 'type' => 'laboratory', 'display_name' => 'Synthetic geography', 'governorate_id' => $g1, 'district_id' => $d, 'subdistrict_id' => $s]);
            }
            $this->assertSame(1, DB::table('governorates')->where('id', $g1)->count());
            $this->assertSame(0, DB::table('organizations')->where('governorate_id', $g1)->count());
            DB::transaction(function () use ($a, $b, $g1): void {
                DB::selectOne("SELECT set_config('li.organization_id', ?, true)", [$a]);
                $this->assertSame([$a], DB::table('organizations')->where('governorate_id', $g1)->pluck('id')->all());
                $this->assertSame(0, DB::table('organizations')->where('id', $b)->update(['governorate_id' => null]));
            });
            foreach ([['governorate_id' => $g2], ['governorate_id' => null], ['district_id' => null]] as $invalid) {
                try {
                    $owner->table('organizations')->where('id', $a)->update($invalid);
                    $this->fail('Invalid geographic hierarchy accepted.');
                } catch (QueryException $e) {
                    $this->assertContains((string) $e->getCode(), ['23503', '23514']);
                }
            }
            try {
                DB::table('governorates')->where('id', $g1)->update(['name_en' => 'Forbidden']);
                $this->fail('Runtime reference write accepted.');
            } catch (QueryException $e) {
                $this->assertSame('42501', (string) $e->getCode());
            }
            $this->assertSame(3, DB::table('pg_indexes')->where('schemaname', 'public')->where('tablename', 'organizations')->whereIn('indexname', ['org_geo_type_status_idx', 'org_geo_district_idx', 'org_geo_subdistrict_idx'])->count());
        } finally {
            $owner->table('organizations')->whereIn('id', [$a, $b])->delete();
            $owner->table('subdistricts')->where('id', $s)->delete();
            $owner->table('districts')->where('id', $d)->delete();
            $owner->table('governorates')->whereIn('id', [$g1, $g2])->delete();
        }
    }
}
