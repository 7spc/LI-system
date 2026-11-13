<?php

declare(strict_types=1);

namespace App\Domain\Iam;

/**
 * Pure authorization boundary prototype. No database or session trust is established here.
 * Callers MUST load verified, fresh server-side actor/resource context.
 */
final class AuthorizationDecision
{
    /**
     * @param  array<string,mixed>  $actor  Verified server-side actor context.
     * @param  array<string,mixed>  $resource  Verified server-side resource context.
     */
    public static function allows(array $actor, array $resource, string $permission): bool
    {
        if (($actor['authenticated'] ?? false) !== true || ($actor['user_active'] ?? false) !== true) {
            return false;
        }

        if (str_starts_with($permission, 'platform.')) {
            return ($actor['platform_super_admin'] ?? false) === true
                && ($actor['mfa_step_up'] ?? false) === true
                && in_array($permission, ['platform.organizations.create', 'platform.organizations.invite_initial_admin'], true);
        }

        if (($actor['membership_active'] ?? false) !== true
            || ($actor['organization_active'] ?? false) !== true
            || ! is_string($actor['tenant_id'] ?? null)
            || $actor['tenant_id'] === ''
            || ! hash_equals((string) $actor['tenant_id'], (string) ($resource['tenant_id'] ?? ''))) {
            return false;
        }

        if (isset($resource['branch_id'])
            && ! in_array($resource['branch_id'], $actor['authorized_branches'] ?? [], true)) {
            return false;
        }

        if (isset($resource['module'])
            && ! in_array($resource['module'], $actor['enabled_modules'] ?? [], true)) {
            return false;
        }

        if (! in_array($permission, $actor['permissions'] ?? [], true)) {
            return false;
        }

        // An administrative permission alone never authorizes clinical PHI or approvals.
        if (str_starts_with($permission, 'clinical.')) {
            return ($actor['clinical_qualified'] ?? false) === true
                && ($actor['clinical_relationship_verified'] ?? false) === true
                && ($resource['clinical_state_allows'] ?? false) === true;
        }

        return true;
    }
}
