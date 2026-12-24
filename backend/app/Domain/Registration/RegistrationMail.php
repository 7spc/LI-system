<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class RegistrationMail
{
    private static function domain(string $name): bool
    {
        return str_contains($name, '.') && filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && !filter_var($name, FILTER_VALIDATE_IP)
            && !preg_match('/(?:^|\.)(?:test|local|localhost|invalid|example|example\.(?:org|net|com))$/iD', $name);
    }

    private static function mailbox(string $email): bool
    {
        return strlen($email)<=254 && filter_var($email,FILTER_VALIDATE_EMAIL)
            && self::domain(substr(strrchr($email,'@'),1));
    }

    /** Configuration only. No DNS, SMTP, database or secret output. */
    public static function missing(): array
    {
        $origin = (string) config('foundation.frontend_url');
        $smtp = config('mail.mailers.li_resend');
        $domain = strtolower((string) config('mail.resend_domain'));
        $from = (string) config('mail.from.address');
        $secret = $smtp['password'] ?? null;
        $conditions = [
            'MAIL_MAILER'=>config('mail.default')==='li_resend',
            'RESEND_TRANSPORT'=>($smtp['transport'] ?? null)==='smtp'
                && ($smtp['scheme'] ?? null)==='smtps' && ($smtp['port'] ?? null)===465
                && ($smtp['host'] ?? null)==='smtp.resend.com' && ($smtp['username'] ?? null)==='resend',
            'RESEND_API_KEY'=>is_string($secret) && str_starts_with($secret,'re_')
                && strlen($secret)>3 && !preg_match('/[[:space:][:cntrl:]]/', $secret),
            'RESEND_SENDING_DOMAIN'=>self::domain($domain),
            'MAIL_FROM_ADDRESS'=>self::mailbox($from) && str_ends_with(strtolower($from),'@'.$domain),
            'FRONTEND_URL'=>preg_match('~^https://([a-z0-9.-]+)$~iD',$origin,$parts) && self::domain($parts[1]),
            'LI_REVIEWED_CONFIRMATION_ORIGIN'=>config('mail.confirmed_origin')===$origin,
            'APP_DEBUG'=>config('app.debug')===false,
        ];
        return array_keys(array_filter($conditions, static fn ($ok)=>!$ok));
    }

    public static function dispatch(string $case): string
    {
        if (!app()->runningInConsole() || !app()->environment(['staging','production'])
            || config('mail.registration_enabled')!==true || self::missing()
            || !preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D',$case)
            || DB::connection()->transactionLevel()!==0
            || DB::connection()->getDatabaseName()==='li_browser_pilot_test'
            || DB::selectOne('SELECT current_user AS role_name',[],false)->role_name!=='li_notice_worker') {
            return 'blocked';
        }
        $job = DB::selectOne('SELECT * FROM lab_registration.claim_notice(?)',[$case],false);
        if (!$job) {
            return 'skipped';
        }
        $sent = false;
        try {
            $contact = json_decode(Crypt::decrypt($job->recipient,false),true,8,JSON_THROW_ON_ERROR);
            $email = $contact[2] ?? null;
            if (($contact[0] ?? null)!=='initial-intake-recipient:v1' || ($contact[1] ?? null)!==$case
                || !is_string($email) || !self::mailbox($email)) {
                throw new \LogicException('Invalid recipient binding.');
            }
            $origin = config('foundation.frontend_url');
            $body = match (explode(':',$job->event_key,2)[0]) {
                'confirm'=>self::confirmation($job,$case,$email,$origin),
                'approved'=>"تمت الموافقة على طلب تسجيل المختبر. تابع إعداد حساب المدير من القناة المعتمدة.",
                'rejected'=>"لم يُقبل طلب التسجيل بصورته الحالية. راجع قرار الإدارة عبر القناة المعتمدة.",
                'expiring'=>"ينتهي اشتراك المختبر خلال سبعة أيام أو أقل. راجع تفاصيل الاشتراك من حساب المدير.",
                default=>throw new \LogicException('Unknown notice.'),
            };
            $sent = Mail::mailer('li_resend')->raw($body, static function (Message $message) use ($email) {
                $message->to($email)->subject('LI System | إشعار تسجيل المختبر');
            }) !== null;
        } catch (Throwable) {
            // Suppress recipient, proof and transport details. Never retry ambiguous handoffs.
        }
        $result = DB::selectOne('SELECT lab_registration.finish_notice(?,?,?) AS saved',
            [$case,$job->event_key,$sent],false);
        return $sent && $result->saved ? 'accepted' : 'held';
    }

    private static function confirmation(object $job,string $case,string $email,string $origin): string
    {
        $data = json_decode(Crypt::decrypt($job->envelope,false),true,8,JSON_THROW_ON_ERROR);
        $proof = $data[4] ?? null;
        if (($data[0] ?? null)!=='initial-email-delivery:v1' || ($data[1] ?? null)!==$case
            || ($data[2] ?? null)!==$job->challenge || ($data[3] ?? null)!==$email
            || !is_string($proof) || !preg_match('/^[a-f0-9]{64}$/D',$proof)
            || !hash_equals($job->digest,hash('sha256',$proof))) {
            throw new \LogicException('Invalid envelope.');
        }
        return "لتأكيد طلب تسجيل مختبرك افتح الرابط وأكّد الطلب. إذا لم تقدّم طلباً فتجاهل الرسالة.\n".
            $origin.'/registration/email-confirmation#'.http_build_query([
                'case'=>$case,'challenge'=>$job->challenge,'proof'=>$proof,
            ],'','&',PHP_QUERY_RFC3986);
    }
}
