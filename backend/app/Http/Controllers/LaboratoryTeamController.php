<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeam;
use App\Domain\Iam\LaboratoryTeamPolicy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LaboratoryTeamController
{
    public function __construct(private readonly LaboratoryTeam $team) {}

    public function index(Request $request, string $organization): Response
    {
        abort_unless(LaboratoryTeamPolicy::enabled($request), 404);
        abort_if(array_diff(array_keys($request->all()), ['members', 'invitations']) !== [], 422);
        $data = $request->validate(['members' => 'sometimes|required|string|max:640', 'invitations' => 'sometimes|required|ulid']);

        $result = $this->team->read($request, $organization, $data['members'] ?? null, $data['invitations'] ?? null);
        $response = response()->json($result);
        $term = $request->attributes->get('laboratory.term');
        if ($term instanceof \stdClass) {
            $response->header('X-LI-Term-End', (string) $term->ends)
                ->header('X-LI-Term-Soon', $term->warning ? '1' : '0');
        }

        return $response;
    }

    public function invite(Request $request, string $organization): Response
    {
        $this->fields($request, ['email', 'revision']);
        $data = $request->validate(['email' => 'required|string|email|max:76', 'revision' => 'required|integer|min:0|max:2147483647']);
        $email = strtolower($data['email']);
        abort_unless(preg_match('/\A[a-z0-9][a-z0-9._+\-]{0,62}@example\.test\z/', $email) === 1
            && preg_match('/\Areviewer-[0-7][0-9a-hjkmnp-tv-z]{25}@example\.test\z/', $email) !== 1, 422);

        return response()->json(['id' => $this->team->invite($request, $organization, $email, (int) $data['revision'])], 201);
    }

    public function cancel(Request $request, string $organization, string $invitation): Response
    {
        $this->fields($request, ['version']);
        $this->team->cancel($request, $organization, $invitation, $this->version($request));

        return response()->noContent();
    }

    public function change(Request $request, string $organization, string $membership): Response
    {
        $reports = $request->input('action') === 'reports';
        $this->fields($request, $reports ? ['action', 'version', 'team', 'invitations', 'deputy'] : ['action', 'version']);
        $data = $request->validate(['action' => 'required|string|in:pause,resume,reports']);
        if ($reports) {
            if ($request->has('deputy')) {
                abort_unless(is_bool($request->input('deputy')), 422);
            }
            abort_unless(is_bool($request->input('team')) && is_bool($request->input('invitations')), 422);
        }
        $this->team->change($request, $organization, $membership, $this->version($request),
            $data['action'], $request->only(['team', 'invitations', 'deputy']));

        return response()->noContent();
    }

    private function fields(Request $request, array $keys): void
    {
        abort_unless(LaboratoryTeamPolicy::enabled($request), 404);
        abort_unless($request->isJson() && $request->query() === [] && $request->input('confirm') === true
            && array_diff(array_keys($request->all()), [...$keys, 'confirm']) === [], 422);
    }

    private function version(Request $request): int
    {
        return (int) $request->validate(['version' => 'required|integer|min:1|max:2147483646'])['version'];
    }
}
