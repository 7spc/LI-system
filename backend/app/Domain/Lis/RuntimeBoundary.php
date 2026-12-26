<?php
declare(strict_types=1);

namespace App\Domain\Lis;

use App\Domain\Iam\LaboratoryTeamPolicy;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;

final class RuntimeBoundary
{
    private const DATABASE = 'li_browser_pilot_test';

    public static function accepts(Connection $db): bool
    {
        return app()->environment('testing')
            && $db->getDriverName() === 'pgsql'
            && $db->getDatabaseName() === self::DATABASE
            && $db->getConfig('username') === 'li_app';
    }

    public static function requireLocal(Request $request): void
    {
        abort_unless(LaboratoryTeamPolicy::enabled($request)
            && self::accepts(app('db')->connection()),404);
    }
}
