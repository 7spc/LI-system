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
            ['LI-IQ-HALABJA-BAMU', 'LI-IQ-HALABJA-BIYARA', 'LI-IQ-HALABJA-SIRWAN'],
            DB::table('subdistricts')->where('district_id', $district->id)->whereIn('code', [
                'LI-IQ-HALABJA-BAMU', 'LI-IQ-HALABJA-BIYARA', 'LI-IQ-HALABJA-SIRWAN',
            ])->orderBy('code')->pluck('code')->all()
        );
        $khurmal = DB::table('districts')->where('governorate_id', $governorate)
            ->where('code', 'LI-IQ-HALABJA-KHURMAL')->first();
        $this->assertNotNull($khurmal);
        $this->assertSame('01KB0000000000000000000103', $khurmal->id);
        $this->assertSame('خورمال', $khurmal->name_ar);
        $this->assertStringContainsString('https://presidency.gov.krd/ar/the-president-of-the-kurdistan-region-signs-an-order-making-khurmal-an-administrative-district/', $khurmal->source_ref);
        $this->assertSame(0, DB::table('subdistricts')->where('code', 'LI-IQ-HALABJA-KHURMAL')->count());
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
            'LI-IQ-BABYLON-RARANJIYA' => 'LI-IQ-BABYLON-KIFL',
            'LI-IQ-DHI_QAR-UR' => 'LI-IQ-DHI_QAR-NASIRIYA',
        ] as $child => $parent) {
            $this->assertSame($parent, $rows[$child]->district_code);
            $this->assertStringStartsWith($rows[$child]->governorate_code.'-', $parent);
            $this->assertStringContainsString('https://mop.gov.iq/archives/', $rows[$child]->source_ref);
        }
        $this->assertSame(1, DB::table('districts')->where('code', 'LI-IQ-BASRA-SAFWAN')->count());
    }

    public function test_nukhayla_kifl_is_one_district_with_both_children(): void
    {
        $rows = DB::table('districts as d')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->where('g.code', 'LI-IQ-BABYLON')
            ->whereIn('d.code', ['LI-IQ-BABYLON-KIFL', 'LI-IQ-BABYLON-NUKHAYLA'])
            ->get(['d.id', 'd.code', 'd.name_ar']);
        $this->assertCount(1, $rows);
        $this->assertSame('01KB0000000000000000000207', $rows->first()->id);
        $this->assertSame('النخيلة (الكفل)', $rows->first()->name_ar);
        $children = DB::table('subdistricts')->where('district_id', $rows->first()->id)
            ->orderBy('code')->get(['id', 'code', 'source_ref']);
        $this->assertSame(['LI-IQ-BABYLON-BORSIPPA', 'LI-IQ-BABYLON-RARANJIYA'], $children->pluck('code')->all());
        $this->assertSame(['01KB0000000000000000000208', '01KB0000000000000000000210'], $children->pluck('id')->all());
        $this->assertStringContainsString('https://mop.gov.iq/archives/36741', $children[0]->source_ref);
        $this->assertStringContainsString('https://mop.gov.iq/archives/37601', $children[1]->source_ref);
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

    public function test_reconciled_decisions_have_stable_ids_and_explicit_parents(): void
    {
        $expectedDistricts = [
            'LI-IQ-DIYALA-MANDALI' => ['01KB0000000000000000000218', 'مندلي', 'LI-IQ-DIYALA', '10184', '21082'],
            'LI-IQ-DIYALA-QARA_TAPA' => ['01KB0000000000000000000219', 'قره تبه', 'LI-IQ-DIYALA', '31879', '2109'],
            'LI-IQ-DHI_QAR-QALAT_SIKAR' => ['01KB0000000000000000000222', 'قلعة سكر', 'LI-IQ-DHI_QAR', '33156', null],
        ];
        $districts = DB::table('districts as d')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->whereIn('d.code', array_keys($expectedDistricts))
            ->get(['d.id', 'd.code', 'd.name_ar', 'd.source_ref', 'g.code as governorate_code']);
        $this->assertCount(3, $districts);
        $this->assertCount(3, $districts->pluck('code')->unique());
        foreach ($districts as $row) {
            [$id, $name, $governorate, $article, $official] = $expectedDistricts[$row->code];
            $this->assertSame($id, $row->id);
            $this->assertSame($name, $row->name_ar);
            $this->assertSame($governorate, $row->governorate_code);
            $this->assertStringContainsString('https://mop.gov.iq/archives/'.$article, $row->source_ref);
            if ($official !== null) {
                $this->assertStringEndsWith($official, $row->source_ref);
            } else {
                $this->assertStringNotContainsString('administrative code', $row->source_ref);
            }
        }

        $expectedChildren = [
            'LI-IQ-DIYALA-JABBARA' => ['01KB0000000000000000000220', 'جبارة', 'LI-IQ-DIYALA-QARA_TAPA', '21092'],
            'LI-IQ-DIYALA-KOKS' => ['01KB0000000000000000000221', 'كوكس', 'LI-IQ-DIYALA-QARA_TAPA', '21093'],
            'LI-IQ-DHI_QAR-SALIHIYA' => ['01KB0000000000000000000223', 'الصالحية', 'LI-IQ-DHI_QAR-QALAT_SIKAR', '33092'],
        ];
        $children = DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->whereIn('s.code', array_keys($expectedChildren))
            ->get(['s.id', 's.code', 's.name_ar', 's.source_ref', 'd.code as district_code']);
        $this->assertCount(3, $children);
        $this->assertCount(3, $children->pluck('code')->unique());
        foreach ($children as $row) {
            [$id, $name, $parent, $official] = $expectedChildren[$row->code];
            $this->assertSame($id, $row->id);
            $this->assertSame($name, $row->name_ar);
            $this->assertSame($parent, $row->district_code);
            $this->assertStringEndsWith($official, $row->source_ref);
        }
        // Promoted units must not also be imported as historical subdistricts.
        $this->assertSame(0, DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->whereIn('s.name_ar', ['مندلي', 'قرة تبة', 'قره تبه'])->count());
        $this->assertSame(1, DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->where('s.name_ar', 'كوكس')->count());
    }

    public function test_confirmed_identities_do_not_assign_disputed_official_code(): void
    {
        $expected = [
            'LI-IQ-BASRA-IZZ_AL_DIN_SALIM' => ['01KB0000000000000000000224', 'عز الدين سليم', 'LI-IQ-BASRA'],
            'LI-IQ-BABYLON-ISKANDARIYA' => ['01KB0000000000000000000225', 'الإسكندرية', 'LI-IQ-BABYLON'],
        ];
        $rows = DB::table('districts as d')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->whereIn('d.code', array_keys($expected))
            ->get(['d.id', 'd.code', 'd.name_ar', 'd.source_ref', 'g.code as governorate_code']);
        $this->assertCount(2, $rows);
        $this->assertCount(2, $rows->pluck('code')->unique());
        foreach ($rows as $row) {
            [$id, $name, $governorate] = $expected[$row->code];
            $this->assertSame($id, $row->id);
            $this->assertSame($name, $row->name_ar);
            $this->assertSame($governorate, $row->governorate_code);
            $this->assertStringContainsString('https://mop.gov.iq/archives/31571', $row->source_ref);
            $this->assertStringContainsString('official code unresolved', $row->source_ref);
            $this->assertStringNotContainsString('35121', $row->source_ref);
        }

        $khor = DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->where('s.code', 'LI-IQ-BASRA-KHOR')
            ->get(['s.id', 's.name_ar', 's.source_ref', 'd.code as district_code', 'g.code as governorate_code']);
        $this->assertCount(1, $khor);
        $row = $khor->first();
        $this->assertSame('01KB0000000000000000000227', $row->id);
        $this->assertSame('الخور', $row->name_ar);
        $this->assertSame('LI-IQ-BASRA-ZUBAIR', $row->district_code);
        $this->assertSame('LI-IQ-BASRA', $row->governorate_code);
        $this->assertStringEndsWith('35034', $row->source_ref);
        $this->assertStringContainsString('https://mop.gov.iq/archives/18487', $row->source_ref);
    }

    public function test_khairat_is_seeded_as_district_not_historical_subdistrict(): void
    {
        $rows = DB::table('districts as d')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->where('d.code', 'LI-IQ-KARBALA-KHAIRAT')
            ->get(['d.id', 'd.name_ar', 'd.source_ref', 'g.code as governorate_code']);
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertSame('01KB0000000000000000000228', $row->id);
        $this->assertSame('الخيرات', $row->name_ar);
        $this->assertSame('LI-IQ-KARBALA', $row->governorate_code);
        $this->assertStringContainsString('https://mop.gov.iq/archives/37453', $row->source_ref);
        $this->assertStringEndsWith('25071', $row->source_ref);
        $this->assertSame(0, DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.code', 'LI-IQ-KARBALA')->where('s.name_ar', 'الخيرات')->count());
    }

    public function test_baghdad_corroborated_units_have_explicit_parents_and_provenance(): void
    {
        $expected = [
            'LI-IQ-BAGHDAD-ZAAFARANIYA' => ['01KB0000000000000000000230', 'الزعفرانية', 'LI-IQ-BAGHDAD-RISAFA', '23015'],
            'LI-IQ-BAGHDAD-RABEE' => ['01KB0000000000000000000232', 'الربيع', 'LI-IQ-BAGHDAD-ADHAMIYA', 'official code unverified'],
        ];
        $rows = DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->whereIn('s.code', array_keys($expected))
            ->get(['s.id', 's.code', 's.name_ar', 's.source_ref', 'd.code as district_code', 'g.code as governorate_code']);
        $this->assertCount(2, $rows);
        $this->assertCount(2, $rows->pluck('code')->unique());
        foreach ($rows as $row) {
            [$id, $name, $parent, $evidence] = $expected[$row->code];
            $this->assertSame($id, $row->id);
            $this->assertSame($name, $row->name_ar);
            $this->assertSame($parent, $row->district_code);
            $this->assertSame('LI-IQ-BAGHDAD', $row->governorate_code);
            $this->assertStringContainsString('https://cosit.gov.iq/documents/AAS2024/01.pdf', $row->source_ref);
            $this->assertStringEndsWith($evidence, $row->source_ref);
        }
    }

    public function test_kirkuk_corroborated_units_are_distinct_and_share_explicit_parent(): void
    {
        $expected = [
            'LI-IQ-KIRKUK-QARA_HANJEER' => 'قره هنجير (الربيع)',
            'LI-IQ-KIRKUK-SHWAN' => 'شوان',
            'LI-IQ-KIRKUK-MULTAQA' => 'الملتقى (ملا عبد الله)',
            'LI-IQ-KIRKUK-YAYCHI' => 'يايجي',
            'LI-IQ-KIRKUK-ALTUN_KUPRI' => 'التون كوبري',
        ];
        $rows = DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->whereIn('s.code', array_keys($expected))
            ->get(['s.id', 's.code', 's.name_ar', 's.source_ref', 'd.id as district_id',
                'd.code as district_code', 'g.code as governorate_code']);
        $this->assertCount(5, $rows);
        $this->assertCount(5, $rows->pluck('id')->unique());
        $this->assertCount(5, $rows->pluck('code')->unique());
        foreach ($rows as $row) {
            $this->assertSame($expected[$row->code], $row->name_ar);
            $this->assertSame('01KB0000000000000000000233', $row->district_id);
            $this->assertSame('LI-IQ-KIRKUK-CENTRAL', $row->district_code);
            $this->assertSame('LI-IQ-KIRKUK', $row->governorate_code);
            $this->assertStringContainsString('https://mop.gov.iq/archives/24606', $row->source_ref);
            $this->assertStringContainsString('https://cosit.gov.iq/documents/AAS2024/01.pdf', $row->source_ref);
            $this->assertStringEndsWith('official code unverified', $row->source_ref);
        }
    }

    public function test_tayeb_has_corroborated_parent_and_provenance(): void
    {
        $rows = DB::table('subdistricts as s')
            ->join('districts as d', 'd.id', '=', 's.district_id')
            ->join('governorates as g', 'g.id', '=', 'd.governorate_id')
            ->where('g.country_id', 'IQ')->where('s.code', 'LI-IQ-MAYSAN-TAYEB')
            ->get(['s.id', 's.name_ar', 's.source_ref', 'd.id as district_id',
                'd.code as district_code', 'g.code as governorate_code']);
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertSame('01KB0000000000000000000240', $row->id);
        $this->assertSame('الطيب', $row->name_ar);
        $this->assertSame('01KB0000000000000000000239', $row->district_id);
        $this->assertSame('LI-IQ-MAYSAN-AMARA', $row->district_code);
        $this->assertSame('LI-IQ-MAYSAN', $row->governorate_code);
        $this->assertStringContainsString('https://mop.gov.iq/archives/31734', $row->source_ref);
        $this->assertStringContainsString('34013', $row->source_ref);
        $this->assertStringContainsString('https://www.al-mirbad.com/detail/204637', $row->source_ref);
        $this->assertStringContainsString('parent subject to independent review', $row->source_ref);
    }

    public function test_geographic_indexes_have_expected_btree_column_order(): void
    {
        $indexes = DB::table('pg_indexes')->where('schemaname', 'public')
            ->where('tablename', 'organizations')->whereIn('indexname', [
                'org_geo_type_status_idx', 'org_geo_district_idx', 'org_geo_subdistrict_idx',
            ])->pluck('indexdef', 'indexname');
        $this->assertCount(3, $indexes);
        foreach ([
            'org_geo_type_status_idx' => '(governorate_id, type, status)',
            'org_geo_district_idx' => '(governorate_id, district_id)',
            'org_geo_subdistrict_idx' => '(district_id, subdistrict_id)',
        ] as $name => $columns) {
            $this->assertStringEndsWith('USING btree '.$columns, $indexes[$name]);
        }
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
