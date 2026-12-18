<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use stdClass;

final class LaboratoryTerm
{
    public static function enforced(): bool
    {
        // Disabling the UI or the pilot flags must not restore expired access.
        return config('database.connections.pgsql.database') === 'li_browser_pilot_test';
    }

    /** Call after permission evaluation, under the bound organization lock. */
    public static function requireAccess(Connection $db, User $actor, int $denied = 403): ?stdClass
    {
        if (! self::enforced()) {
            return null;
        }
        abort_unless(app()->environment('testing') && $db->transactionLevel() > 0
            && $db->getDatabaseName() === 'li_browser_pilot_test', 503);
        try {
            $term = $db->selectOne('SELECT * FROM laboratory_workspace.term_for_member(?)', [$actor->id], false);
        } catch (QueryException) {
            abort(503, 'Subscription check unavailable.');
        }
        abort_unless($term?->available === true, $denied, 'Laboratory unavailable.');

        return $term;
    }
}
