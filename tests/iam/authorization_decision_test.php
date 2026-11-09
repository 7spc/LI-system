<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/Domain/Iam/AuthorizationDecision.php';

use App\Domain\Iam\AuthorizationDecision;

$actor = [
    'authenticated' => true, 'user_active' => true, 'membership_active' => true,
    'organization_active' => true, 'tenant_id' => 'lab-a',
    'authorized_branches' => ['branch-a'], 'enabled_modules' => ['laboratory'],
    'permissions' => ['staff.invite', 'clinical.results.approve'],
    'clinical_qualified' => false, 'clinical_relationship_verified' => false,
];
$resource = ['tenant_id' => 'lab-a', 'branch_id' => 'branch-a', 'module' => 'laboratory', 'clinical_state_allows' => true];
$cases = [
    ['own-tenant permission', $actor, $resource, 'staff.invite', true],
    ['deny cross tenant', $actor, [...$resource, 'tenant_id' => 'lab-b'], 'staff.invite', false],
    ['deny wrong branch', $actor, [...$resource, 'branch_id' => 'branch-b'], 'staff.invite', false],
    ['deny disabled module', $actor, [...$resource, 'module' => 'pharmacy'], 'staff.invite', false],
    ['deny absent permission', $actor, $resource, 'staff.remove', false],
    ['deny admin clinical approval', $actor, $resource, 'clinical.results.approve', false],
    ['deny suspended membership', [...$actor, 'membership_active' => false], $resource, 'staff.invite', false],
    ['deny unauthenticated', [...$actor, 'authenticated' => false], $resource, 'staff.invite', false],
    ['deny platform privilege from tenant role', $actor, [], 'platform.organizations.create', false],
    ['allow stepped-up platform privilege', [...$actor, 'platform_super_admin' => true, 'mfa_step_up' => true], [], 'platform.organizations.create', true],
    ['deny platform privilege without step-up', [...$actor, 'platform_super_admin' => true], [], 'platform.organizations.create', false],
    ['allow qualified clinical grant', [...$actor, 'clinical_qualified' => true, 'clinical_relationship_verified' => true], $resource, 'clinical.results.approve', true],
    ['deny invalid clinical state', [...$actor, 'clinical_qualified' => true, 'clinical_relationship_verified' => true], [...$resource, 'clinical_state_allows' => false], 'clinical.results.approve', false],
];
foreach ($cases as [$label, $a, $r, $permission, $expected]) {
    if (AuthorizationDecision::allows($a, $r, $permission) !== $expected) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
echo "All " . count($cases) . " prototype policy tests passed.\n";
