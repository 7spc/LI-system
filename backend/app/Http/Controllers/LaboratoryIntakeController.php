<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Registration\LaboratoryIntake;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class LaboratoryIntakeController
{
    public function form(Request $request): Response
    {
        abort_unless(LaboratoryIntake::enabled($request), 404);

        return response()->view('laboratory-apply', ['invalid' => false, 'submitted' => false])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function submit(Request $request, LaboratoryIntake $intake): Response
    {
        $accepted = $intake->enqueue($request);

        return response()->view('laboratory-apply', [
            'submitted' => $accepted === true, 'invalid' => $accepted === false, 'full' => $accepted === null,
        ], $accepted === null ? 429 : ($accepted ? 202 : 422))->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
