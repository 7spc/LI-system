<?php

declare(strict_types=1);

namespace App\Security;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Trusted owner-connection primitive for revoking an existing OIDC identity
 * link. Not exposed over HTTP, console commands, or native bearer routes.
 *
 * The caller must independently authenticate/authorize the operator and
 * approve the unlink. A local User object is NOT proof of operator identity.
 * The owner connection is provisioned only to reviewed offline tooling.
 */
final class OidcSubjectLinkRevocation
{
    public function revoke(string $linkId, User $operator): bool
    {
        if (!preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $linkId)) {
            throw new DomainException('Invalid OIDC identity link');
        }

        $owner = DB::connection('owner');

        return $owner->transaction(static function () use ($owner, $linkId, $operator): bool {
            // Never permit a tenant administrator to exercise this owner-only
            // administrative primitive. A checked local role is necessary, but
            // not sufficient, proof of the external operator's authorization.
            $actor = $owner->table('users')
                ->where('id', $operator->id)
                ->sharedLock()
                ->first(['id', 'status', 'security_version']);
            if ($actor === null || $actor->status !== 'active'
                || (int) $actor->security_version !== (int) $operator->security_version
                || !$owner->table('platform_role_assignments')
                    ->where('user_id', $actor->id)
                    ->where('role_key', 'super_admin')
                    ->whereNull('revoked_at')
                    ->exists()) {
                throw new DomainException('OIDC link revocation not authorized');
            }

            // Identity lock order is actor -> linked user -> link. Always lock
            // the user before the link so authorized tenant transactions
            // (which lock the user) serialize with revocation.
            $existing = $owner->table('oidc_subject_links')
                ->where('id', $linkId)
                ->first(['id', 'user_id']);
            if ($existing === null) {
                throw new DomainException('Invalid OIDC identity link');
            }

            $user = $owner->table('users')
                ->where('id', $existing->user_id)
                ->lockForUpdate()
                ->first(['id']);
            $link = $owner->table('oidc_subject_links')
                ->where('id', $linkId)
                ->lockForUpdate()
                ->first(['id', 'user_id', 'revoked_at']);
            if ($user === null || $link === null || $link->user_id !== $user->id) {
                throw new DomainException('Invalid OIDC identity link');
            }
            if ($link->revoked_at !== null) {
                return false;
            }

            // Invalidate browser sessions and stale native identity snapshots.
            // Keep the link write and audit record in the SAME transaction.
            $owner->table('users')->where('id', $user->id)->update([
                'security_version' => DB::raw('security_version + 1'),
                'updated_at' => now(),
            ]);
            $owner->table('oidc_subject_links')->where('id', $linkId)->update([
                'revoked_at' => now(),
                'updated_at' => now(),
            ]);
            $owner->table('audit_events')->insert([
                'id' => (string) Str::ulid(),
                'actor_id' => $actor->id,
                'organization_id' => null,
                'event' => 'oidc.subject_unlinked',
                'target_id' => $user->id,
                'created_at' => now(),
            ]);

            return true;
        });
    }
}
