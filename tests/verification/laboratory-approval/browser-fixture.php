<?php

declare(strict_types=1);

use App\Domain\Registration\ManagerSetupIssuer;
use App\Domain\Registration\SyntheticInitialEmailDelivery;
use App\Domain\Registration\SyntheticLaboratoryIntake;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\Mime\Email;

require __DIR__.'/../../../backend/vendor/autoload.php';
$app = require __DIR__.'/../../../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
if (PHP_SAPI !== 'cli' || ! $app->environment('testing') || $db->getDatabaseName() !== 'li_browser_pilot_test'
    || $db->getConfig('host') !== '127.0.0.1' || $db->selectOne('SELECT current_user AS actor')->actor !== 'fixture_admin'
    || config('mail.default') !== 'array') {
    throw new RuntimeException('Browser fixtures require disposable loopback database and array mail.');
}
$ref = static fn (): string => strtoupper((string) Str::ulid());
$mode = $argv[1] ?? '';
if ($mode === 'seed') {
    $db->table('web_login_mode_state')->where('id', 1)->where('mode', 'legacy')
        ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);
    $locale = ['name_ar' => 'مكان اختبار', 'name_en' => 'Synthetic', 'source_ref' => 'test-only'];
    $db->table('countries')->insert(['id' => 'ZZ'] + $locale);
    [$gov, $district, $sub] = [$ref(), $ref(), $ref()];
    $db->table('governorates')->insert(['id' => $gov, 'country_id' => 'ZZ', 'code' => $gov] + $locale);
    $db->table('districts')->insert(['id' => $district, 'governorate_id' => $gov, 'code' => $district] + $locale);
    $db->table('subdistricts')->insert(['id' => $sub, 'district_id' => $district, 'code' => $sub] + $locale);
    $issuer = $ref();
    $key = base64_decode((string) config('laboratory_evidence.matching_key'), true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('Synthetic matching key did not initialize.');
    }
    $db->table('lab_registration.verified_licence_issuers')->insert([
        'id' => $issuer, 'accepting_reviews' => true,
        'matching_key_tag' => hash_hmac('sha256', 'registration.licence.matching-key.v1', $key),
    ]);
    $secret = (new Google2FA)->generateSecretKey(32);
    $user = new User;
    $user->email = 'reviewer-'.strtolower($ref()).'@example.test';
    $password = 'Fixture!Review-'.bin2hex(random_bytes(12));
    $user->password = Hash::make($password);
    $user->status = 'active';
    $user->email_verified_at = now();
    $user->mfa_confirmed_at = now();
    $user->mfa_secret = Crypt::encryptString($secret);
    $user->save();
    $db->table('platform_role_assignments')->insert([
        'id' => $ref(), 'user_id' => $user->id, 'role_key' => 'super_admin', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $applicant = 'applicant-'.strtolower($ref()).'@example.test';
    $request = app(SyntheticLaboratoryIntake::class)->submit($db, $applicant, $gov, $district, $sub);
    $box = new ArrayTransport;
    if (app(SyntheticInitialEmailDelivery::class)->deliver($db, $request['case'], $box) !== 'captured') {
        throw new RuntimeException('Expected an in-memory synthetic envelope.');
    }
    $message = $box->messages()->sole()->getOriginalMessage();
    if (! $message instanceof Email || $message->getTo()[0]->getAddress() !== $applicant) {
        throw new RuntimeException('Synthetic envelope did not match the applicant.');
    }
    $url = trim(explode("\n", (string) $message->getTextBody(), 2)[1]);
    $fragment = parse_url($url, PHP_URL_FRAGMENT);
    if (parse_url($url, PHP_URL_PATH) !== '/registration/email-confirmation' || ! is_string($fragment)) {
        throw new RuntimeException('Synthetic confirmation envelope has the wrong form.');
    }
    echo json_encode([
        'case' => $request['case'], 'issuer' => $issuer, 'fragment' => $fragment,
        'reviewer' => $user->email, 'password' => $password, 'totp' => $secret, 'applicant' => $applicant,
    ], JSON_THROW_ON_ERROR);

    return;
}
$case = $argv[2] ?? '';
if (preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $case) !== 1) {
    throw new RuntimeException('Unknown fixture reference.');
}
if ($mode === 'ticket') {
    $ticket = app(ManagerSetupIssuer::class)->prepare($db, $case, 1);
    $challenge = $db->table('lab_registration.manager_setup_tickets')->where('application_id', $case)->value('recipient_challenge');
    if ($ticket === null || $challenge === null) {
        throw new RuntimeException('The browser did not finish current approval.');
    }
    echo json_encode(['fragment' => http_build_query(['case' => $case, 'challenge' => $challenge, 'proof' => $ticket])], JSON_THROW_ON_ERROR);

    return;
}
if ($mode === 'second') {
    $first = $db->table('lab_registration.manager_activation_receipts')->where('application_id', $case)->sole();
    $old = $db->table('lab_registration.review_evidence')->where('application_id', $case)->where('revision', 1)->sole();
    $approval = $db->table('lab_registration.approval_decisions')->where('application_id', $case)->sole();
    $issuer = $db->table('lab_registration.licence_review_claims')->where('application_id', $case)->value('issuer_id');
    $second = $ref();
    $db->table('lab_registration.approval_cases')->insert([
        'application_id' => $second, 'target_organization_id' => $ref(),
        'existing_manager_id' => strtoupper($first->manager_id), 'first_organization_id' => strtoupper($first->organization_id),
    ]);
    $evidence = [
        'application_id' => $second, 'revision' => 1, 'state' => 'submitted', 'duplicate_state' => 'unchecked',
        'email_verification_ref' => $ref(), 'governorate_id' => $old->governorate_id,
        'district_id' => $old->district_id, 'subdistrict_id' => $old->subdistrict_id,
    ];
    $db->table('lab_registration.review_evidence')->insert($evidence);
    $db->table('lab_registration.review_evidence')->insert(array_replace($evidence, [
        'revision' => 2, 'licence_check_ref' => $ref(), 'authority_check_ref' => $ref(), 'duplicate_check_ref' => $ref(),
        'duplicate_state' => 'clear', 'reviewer_id' => $approval->reviewer_id,
    ]));
    $db->table('lab_registration.licence_review_claims')->insert([
        'application_id' => $second, 'evidence_revision' => 2, 'issuer_id' => $issuer, 'fingerprint' => hash('sha256', random_bytes(32)),
    ]);
    $db->table('lab_registration.approval_decisions')->insert([
        'application_id' => $second, 'revision' => 1, 'evidence_revision' => 2, 'reviewer_id' => $approval->reviewer_id,
        'operation_id' => $ref(), 'event' => 'approved', 'tier' => 'silver', 'term' => 'monthly',
    ]);
    $token = app(ManagerSetupIssuer::class)->prepare($db, $second, 1);
    if ($token === null) {
        throw new RuntimeException('Existing-manager fixture ticket was not prepared.');
    }
    echo json_encode(['case' => $second, 'proof' => $token], JSON_THROW_ON_ERROR);

    return;
}
if ($mode === 'state') {
    $facts = [];
    foreach (['review_evidence' => 'review', 'approval_decisions' => 'approval', 'new_manager_setup_receipts' => 'setup',
        'new_manager_enrollment_drafts' => 'enrolled', 'manager_activation_receipts' => 'active'] as $table => $key) {
        $facts[$key] = $db->table('lab_registration.'.$table)->where('application_id', $case)->count();
    }
    $receipt = $db->table('lab_registration.manager_activation_receipts')->where('application_id', $case)->first();
    if ($receipt !== null) {
        $facts['membership'] = $db->table('organization_memberships')->where('id', $receipt->membership_id)
            ->where('organization_id', $receipt->organization_id)->where('user_id', $receipt->manager_id)->exists();
        $facts['organization'] = $receipt->organization_id;
        $facts['tier'] = $receipt->tier;
        $facts['term'] = $receipt->term;
        $facts['start'] = $receipt->started_at;
    }
    echo json_encode($facts, JSON_THROW_ON_ERROR);

    return;
}
throw new RuntimeException('Unknown browser fixture stage.');
