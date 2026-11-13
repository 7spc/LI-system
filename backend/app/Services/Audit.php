<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Audit
{
    public static function record(string $event, ?string $actor = null, ?string $organization = null, ?string $target = null): void
    {
        DB::table('audit_events')->insert(['id' => (string) Str::ulid(), 'actor_id' => $actor, 'organization_id' => $organization, 'event' => $event, 'target_id' => $target, 'created_at' => now()]);
    }
}
