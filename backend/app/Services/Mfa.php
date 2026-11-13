<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

final class Mfa
{
    public function verify(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active' || (int) $locked->security_version !== (int) $user->security_version || ! $locked->mfa_confirmed_at || ! $locked->mfa_secret) {
                return false;
            }
            if (preg_match('/^[0-9]{6}$/D', $code)) {
                $step = (new Google2FA)->verifyKeyNewer(Crypt::decryptString($locked->mfa_secret), $code, (int) $locked->mfa_last_step, 1);
                if ($step === false) {
                    return false;
                }
                $locked->mfa_last_step = $step;
            } else {
                $codes = $locked->recovery_codes ?? [];
                $hash = hash('sha256', $code);
                $found = null;
                foreach ($codes as $i => $stored) {
                    if (hash_equals($stored, $hash)) {
                        $found = $i;
                        break;
                    }
                }
                if ($found === null) {
                    return false;
                }
                unset($codes[$found]);
                $locked->recovery_codes = array_values($codes);
                Audit::record('identity.mfa_recovery_used', $locked->id);
            }
            $locked->save();
            Audit::record('identity.mfa_verified', $locked->id);

            return true;
        });
    }
}
