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
