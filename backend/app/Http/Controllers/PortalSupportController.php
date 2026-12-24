<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Registration\LaboratoryIntake;
use App\Domain\Registration\PlatformDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PortalSupportController
{
    public function send(Request $request)
    {
        abort_unless(LaboratoryIntake::enabled($request), 404);
        $data = $request->validate([
            'email' => 'required|string|max:76',
            'topic' => 'required|in:registration,plans,access,other',
            'message' => 'required|string|min:10|max:800',
        ]);
        abort_unless(LaboratoryIntake::validAddress(strtolower($data['email'])), 422);
        $id = strtoupper((string) Str::ulid());
        DB::table('lab_registration.portal_support')->insert([
            'id' => $id,
            'payload' => Crypt::encryptString(json_encode(['id'=>$id] + $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ]);

        return response()->json(['reference'=>$id], 201);
    }

    public function inbox(Request $request)
    {
        abort_unless(PlatformDashboard::enabled($request), 404);
        $after = $request->query('after');
        abort_unless($after === null || (is_string($after) && Str::isUlid($after)), 422);
        $user = $request->user();
        $rows = DB::selectFromWriteConnection('SELECT * FROM lab_registration.support_inbox(?,?,?,?)',
            [$user->id, $user->security_version, $request->session()->get('web_login_epoch'), $after]);
        $next = count($rows)>20 ? $rows[19]->id : null;
        $items = [];
        foreach (array_slice($rows,0,20) as $row) {
            $data = json_decode(Crypt::decryptString($row->payload),true,4,JSON_THROW_ON_ERROR);
            abort_unless($row->id === $data['id'],409);
            $items[] = $data + ['received'=>$row->received];
        }

        return response()->view('support-inbox',compact('items','next'));
    }
}
