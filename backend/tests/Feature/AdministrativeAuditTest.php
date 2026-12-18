<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Registration\AdministrativeAudit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AdministrativeAuditTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_permission_window_honours_shorter_configuration_and_rejects_future_or_stale_mfa(): void
    {
        config(['foundation.step_up_seconds' => 600]);
        self::assertNull(AdministrativeAudit::verifiedUntil(1001, 1000));
        self::assertNull(AdministrativeAudit::verifiedUntil(700, 1000));
        self::assertSame(1001, AdministrativeAudit::verifiedUntil(701, 1000));
        config(['foundation.step_up_seconds' => 60]);
        self::assertNull(AdministrativeAudit::verifiedUntil(940, 1000));
        self::assertSame(1060, AdministrativeAudit::verifiedUntil(1000, 1000));
    }

    public function test_default_deployment_has_no_read_or_grant_surface(): void
    {
        self::assertFalse(config('laboratory_review_queue.audit'));
        $state = DB::selectOne(<<<'SQL'
            SELECT has_schema_privilege(current_user,'platform_audit','USAGE') AS exposed,
                has_any_column_privilege(current_user,'public.audit_events','SELECT,UPDATE') AS reads,
                to_regclass('public.audit_events') IS NOT NULL AS present
            SQL);
        self::assertFalse($state->exposed);
        self::assertFalse($state->reads);
        self::assertTrue($state->present);
        config(['laboratory_review_queue.audit' => true, 'laboratory_review_queue.dashboard' => true]);
        try {
            (new AdministrativeAudit)->read(Request::create('http://127.0.0.1/api/v1/platform/audit', 'POST'));
            self::fail('Audit must remain disabled outside the isolated pilot.');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
    }
}
