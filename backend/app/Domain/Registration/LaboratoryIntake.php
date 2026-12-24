<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\LaboratoryWorkspaceDirectory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LaboratoryIntake
{
    public static function enabled(Request $request): bool
    {
        return app()->environment('testing') && config('laboratory_manager_setup.intake_enabled') === true
            && config('database.connections.pgsql.database') === 'li_browser_pilot_test'
            && config('laboratory_confirmation.enabled') === true
            && config('laboratory_manager_setup.enabled') === true
            && config('laboratory_manager_setup.activation_enabled') === true
            && config('session.driver') === 'database'
            && LaboratoryApproval::evidenceEnabled() && LaboratoryWorkspaceDirectory::enabled()
            && $request->server('REMOTE_ADDR') === '127.0.0.1' && $request->getHost() === '127.0.0.1'
            && ! $request->headers->has('Forwarded') && ! $request->headers->has('X-Forwarded-For')
            && ! $request->headers->has('X-Forwarded-Host');
    }

    public static function validName(mixed $name): bool
    {
        return is_string($name) && mb_strlen($name) >= 3 && mb_strlen($name) <= 80
            && trim($name) === $name && preg_match('/\A\p{L}[\p{L}\p{M}\p{N} .()\-]+\z/u', $name) === 1;
    }

    public static function validAddress(mixed $email): bool
    {
        return is_string($email) && preg_match('/\A[a-z0-9][a-z0-9._+\-]{0,62}@example\.test\z/', $email) === 1
            && preg_match('/\Areviewer-[0-7][0-9a-hjkmnp-tv-z]{25}@example\.test\z/', $email) !== 1
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function tag(string $email): string
    {
        return hash_hmac('sha256', "web-intake:v1\0".$email, (string) config('app.key'));
    }

    /** The web role can submit but cannot read other requests or issue proofs. */
    public function enqueue(Request $request): ?bool
    {
        abort_unless(self::enabled($request), 404);
        $name = $request->post('laboratory_name');
        $email = $request->post('email');
        $email = is_string($email) ? strtolower(trim($email)) : '';
        $id = strtoupper((string) Str::ulid());
        $tier = $request->post('tier');
        if (!is_string($tier)) {
            return false;
        }
        $plan = PlanCatalog::all()[$tier] ?? null;
        abort_unless($plan !== null, 409);
        $revision = $request->post('plan_revision');
        abort_unless(is_string($revision) && $revision === (string) $plan['revision'], 409);
        if (! self::validName($name) || ! self::validAddress($email)
            || ($profile = LaboratoryProfile::seal($request, $id, $email, $plan)) === null) {
            return false;
        }
        $sealed = Crypt::encryptString(json_encode(['web-intake:v1', $id, $name, $email], JSON_THROW_ON_ERROR));
        try {
            if ($correction = $request->post('correction')) {
                $result = DB::selectFromWriteConnection('SELECT lab_registration.correct_intake(?,?,?,?,?,?,?,?,?,?) AS ok',
                    [hash('sha256',$correction), $id, $name, self::tag($email), $sealed, $profile, $tier,
                        $request->post('term'), $plan['slots'], $plan['revision']])[0];
                return (bool) $result->ok;
            }
            DB::insert('INSERT INTO lab_registration.web_intakes
                (request_id, laboratory_name, email_tag, sealed_contact, sealed_profile, requested_tier, requested_term, requested_slots, plan_revision)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING',
                [$id, $name, self::tag($email), $sealed, $profile, $request->post('tier'), $request->post('term'),
                    $plan['slots'], $plan['revision']]);
        } catch (QueryException $error) {
            abort_if($error->getCode() === 'P2502', 409);
            if ($error->getCode() === 'P2501') {
                return null;
            }
            abort(503, 'Registration is temporarily unavailable.');
        }

        return true;
    }
}
