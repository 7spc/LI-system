<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

final class LaboratoryWorkspaceDirectory
{
    private const PAGE_SIZE = 25;

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && WebLoginRealm::enabled()
            && config('laboratory_workspace_directory.enabled') === true;
    }

    public static function staffInvitationRehearsalEnabled(): bool
    {
        return self::enabled() && config('laboratory_workspace_directory.staff_invitation_rehearsal_enabled') === true;
    }

    /** @return array{laboratories: list<stdClass>, next: ?string} */
    public function page(Request $request): array
    {
        abort_unless(self::enabled(), 404);
        $actor = $request->user();
        $epoch = $request->session()->get('web_login_epoch');
        abort_unless($actor instanceof User && is_string($epoch)
            && $request->session()->get('web_login_realm') === WebLoginRealm::ORGANIZATION
            && $request->session()->get('mfa_verified') === true, 403);

        $after = $request->query('after');
        abort_unless($after === null
            || (is_string($after) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $after) === 1), 404);
        try {
            $rows = DB::selectFromWriteConnection(
                'SELECT organization_id, display_name FROM laboratory_workspace.list_for_actor(?, ?, ?, ?) ORDER BY organization_id',
                [$actor->id, (int) $actor->security_version, $epoch, $after],
            );
        } catch (QueryException) {
            abort(503, 'Laboratory directory unavailable.');
        }

        return [
            'laboratories' => array_slice(array_values($rows), 0, self::PAGE_SIZE),
            'next' => count($rows) > self::PAGE_SIZE ? $rows[self::PAGE_SIZE - 1]->organization_id : null,
        ];
    }
}
