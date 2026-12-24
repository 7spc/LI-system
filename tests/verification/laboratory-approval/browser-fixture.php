<?php

declare(strict_types=1);

use App\Domain\Registration\LaboratoryApproval;
use App\Domain\Registration\LaboratoryIntake;
use App\Domain\Registration\ManagerSetupIssuer;
use App\Domain\Registration\SyntheticInitialEmailDelivery;
use App\Domain\Registration\SyntheticLaboratoryIntake;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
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
if ($mode === 'seed' || $mode === 'start') {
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
    $db->table('platform_audit.reader_grants')->insert([
        'actor_id' => $user->id,
        'actor_version' => $db->table('users')->where('id', $user->id)->value('security_version'),
        'login_epoch' => $db->table('web_login_mode_state')->where('id', 1)->value('epoch'),
    ]);
    if ($mode === 'start') {
        echo json_encode(['issuer' => $issuer, 'reviewer' => $user->email, 'password' => $password, 'totp' => $secret], JSON_THROW_ON_ERROR);

        return;
    }
    $applicant = 'applicant-'.strtolower($ref()).'@example.test';
    $request = app(SyntheticLaboratoryIntake::class)->submit($db, $applicant, $gov, $district, $sub);
    $fragment = captureConfirmation($db, $request['case'], $applicant);
    echo json_encode([
        'case' => $request['case'], 'issuer' => $issuer, 'fragment' => $fragment,
        'reviewer' => $user->email, 'password' => $password, 'totp' => $secret, 'applicant' => $applicant,
    ], JSON_THROW_ON_ERROR);

    return;
}

function captureConfirmation($db, string $case, string $applicant): string
{
    $box = new ArrayTransport;
    if (app(SyntheticInitialEmailDelivery::class)->deliver($db, $case, $box) !== 'captured') {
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
    return $fragment;
}

// Never grant the Laravel request role the issuer's or delivery worker's rights.
if ($mode === 'probe-audit') {
    $db->unprepared(file_get_contents(__DIR__.'/check-audit.sql'));
    // Two real connections verify that a committed read and a concurrent
    // revocation cannot slip past each other. Discard this probe's receipt.
    $grant = $db->table('platform_audit.reader_grants')->whereNull('revoked_at')->sole();
    config(['database.connections.audit_lock_probe' => $db->getConfig()]);
    $writer = DB::connection('audit_lock_probe');
    $db->beginTransaction();
    try {
        $db->statement('SET LOCAL ROLE li_app');
        $db->selectOne(
            "SELECT count(*) FROM platform_audit.read_page(?,?,?,'all',NULL,7,statement_timestamp(),NULL,NULL,?)",
            [$grant->actor_id, $grant->actor_version, $grant->login_epoch, $ref()]
        );
        try {
            $writer->selectOne('SELECT actor_id FROM platform_audit.reader_grants WHERE actor_id=? FOR UPDATE NOWAIT', [$grant->actor_id]);
            throw new RuntimeException('Reader failed to fence grant revocation.');
        } catch (QueryException $conflict) {
            if ((string) $conflict->getCode() !== '55P03') {
                throw $conflict;
            }
        }
    } finally {
        $db->rollBack();
        DB::disconnect('audit_lock_probe');
    }
    // One tied timestamp spans three pages. Unlisted events must stay invisible.
    $at = now()->startOfSecond();
    $db->table('audit_events')->insert(array_map(static fn (int $i): array => [
        'id' => $ref(), 'event' => $i === 42 ? 'unlisted.sentinel' : 'laboratory.directory.viewed',
        'created_at' => $at,
    ], range(1, 42)));
    echo json_encode(['probed' => true], JSON_THROW_ON_ERROR);

    return;
}

if ($mode === 'revoke-audit') {
    $count = $db->table('platform_audit.reader_grants')->whereNull('revoked_at')
        ->update(['revoked_at' => DB::raw('clock_timestamp()')]);
    echo json_encode(['revoked' => $count], JSON_THROW_ON_ERROR);

    return;
}

if ($mode === 'progress') {
    $updates = [];
    $rows = $db->select(<<<'SQL'
SELECT w.application_id AS id, w.request_id, j.reason, a.application_id AS approved,
 r.application_id AS active, EXISTS (SELECT 1 FROM lab_registration.initial_email_challenges ch
 WHERE ch.application_id=w.application_id AND ch.confirmed_at IS NOT NULL) AS confirmed,
 (SELECT ceil(extract(epoch FROM s.ends_at-clock_timestamp())/86400)
 FROM lab_registration.subscription_state(r.organization_id) s WHERE r.organization_id IS NOT NULL) AS days
FROM lab_registration.web_intakes w
LEFT JOIN lab_registration.application_rejections j ON j.application_id=w.application_id
LEFT JOIN lab_registration.current_reviewed_approvals a ON a.application_id=w.application_id
LEFT JOIN lab_registration.manager_activation_receipts r ON r.application_id=a.application_id
 AND r.approval_revision=a.approval_revision
WHERE w.application_id IS NOT NULL LIMIT 25
SQL);
    foreach ($rows as $row) {
        $state = $row->confirmed ? 'قيد التدقيق' : 'بانتظار تأكيد البريد';
        if ($row->approved) {
            $state = 'تمت الموافقة، افتح رابط إعداد المدير';
        }
        if ($row->active) {
            $state = 'حساب مفعّل';
            if ($row->days !== null && $row->days <= 7) {
                $state .= $row->days <= 0 ? ' · انتهى الاشتراك' : ' · متبقي على انتهاء الاشتراك '.$row->days.' يوم';
            }
        }
        if ($row->reason) {
            $state = 'مرفوض · '.(['incomplete'=>'بيانات ناقصة','duplicate'=>'طلب مكرر',
                'licence'=>'الإجازة','authority'=>'التخويل'][$row->reason] ?? 'راجع الإدارة');
        }
        $updates[$row->id] = ['status'=>$state];
        if ($row->reason === 'incomplete') {
            $key = hash_hmac('sha256', 'correction:'.$row->request_id, config('app.key'));
            $db->statement("INSERT INTO lab_registration.corrections(original,proof,valid_until)
                VALUES (?,?,clock_timestamp()+interval '7 days') ON CONFLICT DO NOTHING",
                [$row->request_id, hash('sha256', $key)]);
            $record = $db->table('lab_registration.corrections')->where('original',$row->request_id)->first();
            if ($record->replacement) {
                $updates[$row->id]['status'] = 'أُعيد التقديم بطلب جديد';
            } elseif (now()->lt($record->valid_until)) {
                $updates[$row->id]['edit'] = $key;
            } else {
                $updates[$row->id]['status'] = 'انتهت مهلة التصحيح';
            }
        }
    }
    echo json_encode((object) $updates, JSON_THROW_ON_ERROR);
    return;
}

if ($mode === 'collect') {
    $request = $db->transaction(function () use ($db): ?array {
        $pending = $db->table('lab_registration.web_intakes')->whereNull('application_id')
            ->orderBy('submitted_at')->orderBy('request_id')->lock('for update skip locked')->first();
        if ($pending === null) {
            return null;
        }
        $sealed = json_decode(Crypt::decryptString($pending->sealed_contact), true, 8, JSON_THROW_ON_ERROR);
        if (! is_array($sealed) || ($sealed[0] ?? null) !== 'web-intake:v1' || ($sealed[1] ?? null) !== $pending->request_id
            || ($sealed[2] ?? null) !== $pending->laboratory_name || ! LaboratoryIntake::validName($sealed[2])
            || ! LaboratoryIntake::validAddress($sealed[3] ?? null)
            || ! hash_equals($pending->email_tag, LaboratoryIntake::tag($sealed[3]))) {
            throw new RuntimeException('Invalid intake envelope.');
        }
        $place = $db->table('governorates as g')->join('districts as d', 'd.governorate_id', '=', 'g.id')
            ->join('subdistricts as s', 's.district_id', '=', 'd.id')->where('g.country_id', 'ZZ')
            ->sole(['g.id as governorate', 'd.id as district', 's.id as subdistrict']);
        if ($pending->sealed_profile !== null) {
            $profile = \App\Domain\Registration\LaboratoryProfile::open($pending->sealed_profile, $pending->request_id);
            // Never promote a statistical suggestion to a legal ID. ZZ remains the local pilot sentinel.
            $exact = $db->table('governorates as g')->join('districts as d', 'd.governorate_id', '=', 'g.id')
                ->join('subdistricts as s', 's.district_id', '=', 'd.id')->where('g.country_id', 'IQ')
                ->where('g.name_ar', $profile['governorate'])->where('d.name_ar', $profile['district'])
                ->where('s.name_ar', $profile['subdistrict'])
                ->limit(2)->get(['g.id as governorate', 'd.id as district', 's.id as subdistrict']);
            $mapped = $exact->count() === 1
                && \App\Domain\Geography\RegistrationDirectory::basis($profile) === 'catalog';
            if ($mapped) {
                $place = $exact->first();
            }
        }
        $result = app(SyntheticLaboratoryIntake::class)->submit(
            $db, $sealed[3], $place->governorate, $place->district, $place->subdistrict, $sealed[2],
        );
        if (isset($profile)) {
            $db->table('lab_registration.declared_locations')->insert([
                'application_id'=>$result['case'], 'province'=>$profile['governorate'],
                'district'=>$profile['district'], 'verified_match'=>$mapped,
            ]);
        }
        $db->table('lab_registration.web_intakes')->where('request_id', $pending->request_id)
            ->update(['application_id' => $result['case']]);

        return ['case' => $result['case'], 'applicant' => $sealed[3], 'name' => $sealed[2]];
    });
    if ($request !== null) {
        $request['fragment'] = captureConfirmation($db, $request['case'], $request['applicant']);
    }
    echo json_encode(['message' => $request], JSON_THROW_ON_ERROR);

    return;
}
// Operator CLI only. Capture the existing outbox worker's array transport, never a live provider.
if ($mode === 'team' && \App\Domain\Iam\LaboratoryTeamPolicy::isolated()) {
    $box = \Illuminate\Support\Facades\Mail::mailer()->getSymfonyTransport();
    if (! $box instanceof ArrayTransport) {
        throw new RuntimeException('Only disposable array mail is allowed.');
    }
    $pending = $db->table('organization_invitations as i')
        ->join('organizations as o', 'o.id', '=', 'i.organization_id')
        ->join('users as u', 'u.id', '=', 'i.invited_by_user_id')
        ->where('o.type', 'laboratory')->where('o.status', 'active')->where('u.status', 'active')
        ->whereColumn('u.security_version', 'i.inviter_security_version')
        ->where('i.role_key', 'staff')->whereNull('i.consumed_at')->whereNull('i.revoked_at')
        ->where('i.expires_at', '>', now());
    $row = (clone $pending)->join('notification_outbox as n', 'n.id', '=', 'i.id')
        ->whereColumn('n.organization_id', 'i.organization_id')->whereNull('n.sent_at')->whereNull('n.discarded_at')
        ->whereNull('n.delivery_started_at')->where('n.attempts', '<', 5)->where('n.available_at', '<=', now())
        ->orderBy('n.id')->first(['i.organization_id']);
    $mail = null;
    if ($row && app(\App\Services\InvitationDelivery::class)->deliverOne($row->organization_id) === 'sent') {
        $message = $box->messages()->sole()->getOriginalMessage();
        $email = $message->getTo()[0]->getAddress();
        $url = trim(explode("\n", (string) $message->getTextBody(), 2)[1]);
        $fragment = parse_url($url, PHP_URL_FRAGMENT);
        if (! LaboratoryIntake::validAddress($email) || parse_url($url, PHP_URL_PATH) !== '/invitation'
            || ! is_string($fragment) || ! preg_match('/^organization_id=([0-7][0-9A-HJKMNP-TV-Z]{25})&token=([a-f0-9]{64})$/Di', $fragment, $parts)
            || $parts[1] !== $row->organization_id) {
            throw new RuntimeException('Unexpected staff invitation.');
        }
        $current = (clone $pending)->where('i.organization_id', $row->organization_id)
            ->where('i.token_hash', hash('sha256', $parts[2]))->where('i.recipient_hash', hash('sha256', $email))
            ->first(['i.id', 'o.display_name']);
        if ($current) {
            $mail = ['id' => $current->id, 'name' => $current->display_name, 'email' => $email, 'fragment' => $fragment];
        }
    }
    echo json_encode(['mail' => $mail, 'live' => $pending->orderByDesc('i.id')->limit(100)->pluck('i.id')], JSON_THROW_ON_ERROR);

    return;
}

$case = $argv[2] ?? '';
if (preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $case) !== 1) {
    throw new RuntimeException('Unknown fixture reference.');
}
if ($mode === 'ticket') {
    $rejection = $db->table('lab_registration.application_rejections')->where('application_id', $case)->value('reason');
    if ($rejection !== null) {
        echo json_encode(['rejected' => LaboratoryApproval::REASONS[$rejection]], JSON_THROW_ON_ERROR);

        return;
    }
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
