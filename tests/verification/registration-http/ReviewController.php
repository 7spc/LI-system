<?php

declare(strict_types=1);

use App\Domain\Iam\WebLoginRealm;
use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RegistrationFixtureReviewController
{
    public function view(Request $request, string $case): mixed
    {
        abort_unless(WebLoginRealm::enabled(), 404);
        $row = DB::selectOne('SELECT * FROM lab_registration.read_fixture_review(?)', [$case], false);
        abort_if($row === null, 404);

        Audit::record('registration.fixture_review_viewed', $request->user()->id, null, $case);

        return response()->view('registration-rehearsal::review', ['case' => $case, 'row' => $row])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function record(Request $request, string $case, Mfa $mfa): mixed
    {
        abort_unless(WebLoginRealm::enabled(), 404);
        $data = $request->validate([
            'revision' => 'required|integer|min:1|max:2',
            'tier' => 'required|in:bronze,silver,gold,platinum,diamond',
            'term' => 'required|in:monthly,yearly',
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'reviewer_id' => 'prohibited',
            'licence_check_ref' => 'prohibited',
            'authority_check_ref' => 'prohibited',
            'duplicate_state' => 'prohibited',
        ]);

        // An earlier recovery-code login grants a session, not this write.
        // Mfa::verify consumes an unused authenticator step under the identity
        // lock; the outer transaction retains that lock through the decision.
        $status = DB::transaction(static function () use ($request, $case, $data, $mfa): string {
            abort_unless($mfa->verify($request->user(), $data['code']), 422, 'Fresh authenticator code required.');
            $row = DB::selectOne('SELECT lab_registration.record_fixture_review(?, ?, ?, ?, ?, ?, ?) AS status', [
                $case, $data['revision'], $request->user()->id, (string) Str::ulid(),
                $request->session()->get('web_login_epoch'), $data['tier'], $data['term'],
            ], false);
            if ($row->status === 'approved_pending_setup' || $row->status === 'held_duplicate') {
                Audit::record('registration.fixture_'.$row->status, $request->user()->id, null, $case);
            }

            return $row->status;
        });

        return response()->json(['status' => $status], match ($status) {
            'approved_pending_setup', 'held_duplicate' => 200,
            'denied' => 403,
            'missing' => 404,
            'missing_evidence', 'stale' => 409,
            default => 500,
        });
    }
}
