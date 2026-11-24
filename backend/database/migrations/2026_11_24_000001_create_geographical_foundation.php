<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('PostgreSQL is required.');
        }

        DB::unprepared(<<<'SQL'
CREATE TABLE countries (
    id varchar(2) PRIMARY KEY CHECK (id ~ '^[A-Z]{2}$'),
    name_ar varchar(160) NOT NULL,
    name_en varchar(160) NOT NULL,
    source_ref text NOT NULL
);
CREATE TABLE governorates (
    id char(26) PRIMARY KEY,
    country_id varchar(2) NOT NULL REFERENCES countries(id) ON DELETE RESTRICT,
    code varchar(64) NOT NULL,
    name_ar varchar(160) NOT NULL,
    name_en varchar(160) NOT NULL,
    source_ref text NOT NULL,
    UNIQUE (country_id, code)
);
CREATE TABLE districts (
    id char(26) PRIMARY KEY,
    governorate_id char(26) NOT NULL REFERENCES governorates(id) ON DELETE RESTRICT,
    code varchar(64) NOT NULL,
    name_ar varchar(160) NOT NULL,
    name_en varchar(160) NOT NULL,
    source_ref text NOT NULL,
    UNIQUE (governorate_id, code),
    UNIQUE (governorate_id, id)
);
CREATE TABLE subdistricts (
    id char(26) PRIMARY KEY,
    district_id char(26) NOT NULL REFERENCES districts(id) ON DELETE RESTRICT,
    code varchar(64) NOT NULL,
    name_ar varchar(160) NOT NULL,
    name_en varchar(160) NOT NULL,
    source_ref text NOT NULL,
    UNIQUE (district_id, code),
    UNIQUE (district_id, id)
);
ALTER TABLE organizations
    ADD COLUMN governorate_id char(26) REFERENCES governorates(id) ON DELETE RESTRICT,
    ADD COLUMN district_id char(26),
    ADD COLUMN subdistrict_id char(26),
    ADD CONSTRAINT org_geo_district_parent CHECK (district_id IS NULL OR governorate_id IS NOT NULL),
    ADD CONSTRAINT org_geo_subdistrict_parent CHECK (subdistrict_id IS NULL OR district_id IS NOT NULL),
    ADD CONSTRAINT org_geo_district_fk FOREIGN KEY (governorate_id, district_id)
        REFERENCES districts(governorate_id, id) ON DELETE RESTRICT,
    ADD CONSTRAINT org_geo_subdistrict_fk FOREIGN KEY (district_id, subdistrict_id)
        REFERENCES subdistricts(district_id, id) ON DELETE RESTRICT;
CREATE INDEX org_geo_type_status_idx ON organizations (governorate_id, type, status);
CREATE INDEX org_geo_district_idx ON organizations (governorate_id, district_id);
CREATE INDEX org_geo_subdistrict_idx ON organizations (district_id, subdistrict_id);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Geography migration is forward-only; use a reviewed recovery plan.');
    }
};
