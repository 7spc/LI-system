<?php

declare(strict_types=1);

use App\Domain\Registration\InitialEmailIssuance;
use App\Domain\Registration\SyntheticInitialEmailDelivery;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$backend = dirname(__DIR__, 3).'/backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
if (! $app->environment('testing') || $db->getDatabaseName() !== 'li_test'
    || $db->selectOne('SELECT current_user AS name')->name !== 'fixture_admin'
    || $db->getConfig('host') !== '127.0.0.1') {
    throw new LogicException('Use only the disposable registration fixture.');
}
$id = static fn () => (string) Str::ulid();
$case = $id();
$gov = $id();
$district = $id();
$subdistrict = $id();
$geo = ['name_ar' => 'منطقة اختبار', 'name_en' => 'Synthetic fixture', 'source_ref' => 'test-only'];
$db->table('countries')->insertOrIgnore(['id' => 'ZZ'] + $geo);
$db->table('governorates')->insert(['id' => $gov, 'code' => $gov, 'country_id' => 'ZZ'] + $geo);
$db->table('districts')->insert(['id' => $district, 'code' => $district, 'governorate_id' => $gov] + $geo);
$db->table('subdistricts')->insert(['id' => $subdistrict, 'code' => $subdistrict, 'district_id' => $district] + $geo);
$input = trim(stream_get_contents(STDIN));
$manager = $input === '' ? null : json_decode($input, true, 8, JSON_THROW_ON_ERROR);
$db->table('lab_registration.approval_cases')->insert([
    'application_id' => $case,
    'target_organization_id' => $id(),
    'existing_manager_id' => $manager === null ? null : strtoupper($manager['id']),
    'first_organization_id' => $manager['first'] ?? null,
]);
$issuer = $app->make(InitialEmailIssuance::class);
$mailbox = new ArrayTransport;
if (! $issuer->reserveSyntheticRecipient($db, $case, (strtolower($case).'@example.test'), $gov, $district, $subdistrict)
    || $issuer->issue($db, $case) === null
    || $app->make(SyntheticInitialEmailDelivery::class)->deliver($db, $case, $mailbox) !== 'captured') {
    throw new LogicException('Could not capture the synthetic message.');
}
$body = $mailbox->messages()->sole()->getOriginalMessage()->getTextBody();
$fragment = parse_url(trim(explode("\n", $body, 2)[1]), PHP_URL_FRAGMENT);
if (! is_string($fragment)) {
    throw new LogicException('Synthetic message has no fragment.');
}
echo json_encode(['case' => $case, 'fragment' => $fragment], JSON_THROW_ON_ERROR);
