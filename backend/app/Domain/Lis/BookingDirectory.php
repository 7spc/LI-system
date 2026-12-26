<?php

declare(strict_types=1);

namespace App\Domain\Lis;


final class BookingDirectory
{
    public static function forMonth($db,$month)
    {
        return collect($db->select('SELECT * FROM laboratory_workspace.directory25(?::date) ORDER BY priority,title',[$month.'-01'],false))->keyBy('org');
    }

}
