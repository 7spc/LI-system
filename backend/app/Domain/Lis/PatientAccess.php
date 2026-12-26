<?php
declare(strict_types=1);

namespace App\Domain\Lis;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, Hash, RateLimiter, Validator};
use Illuminate\Support\Str;

final class PatientAccess
{
    public static function binding(Request $request): ?string
    {
        $binding=$request->header('X-LI-Binding');
        if ($request->header('X-LI-Native')==='1') {
            abort_unless(is_string($binding) && preg_match('/^[0-9a-f]{64}$/D',$binding),403);
        } else {
            abort_unless($binding===null,403);
        }
        $session=$request->session();
        if ($session->has('app25')) abort_unless($session->get('app26_device')===$binding,403);
        return $binding;
    }

    public static function authenticate($db,$session,$form,$binding,$now,$bind,$accounts,$back)
    {
        $op=$form['action']??'';
        $create=$op==='signup';
        $rules=['action'=>'required|in:signup,login','phone'=>['required','string','regex:/^07[0-9]{9}$/D'],
            'password'=>'required|string|min:10|max:64'];
        if ($create) $rules+=['name'=>'required|string|min:3|max:100','birth'=>'required|date_format:Y-m-d|after:1899-12-31|before_or_equal:'.$now->toDateString(),'agree'=>'accepted'];
        if (is_string($form['phone']??null)) $form['phone']=strtr($form['phone'],array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'),range(0,9)));
        if (Validator::make($form,$rules)->fails() || strlen($form['password'])>72) return $back('تحقق من الاسم والميلاد ورقم الهاتف وكلمة المرور والموافقة.');
        $key=hash_hmac('sha256','portal25|'.$form['phone'],app('encrypter')->getKey());
        $db->selectOne("SELECT set_config('li.login_key',?,true)",[$key],false);
        $db->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))',[$key],false);
        $limit='patient-login:'.$key;
        if (RateLimiter::tooManyAttempts($limit,6)) return $back('محاولات كثيرة. انتظر دقيقة ثم حاول مجدداً.');
        $account=$accounts->where('login_key',$key)->first();
        if ($create && !$account) {
            $who=(string)Str::ulid();
            $bind($who);
            $profile=['full_name'=>trim($form['name']),'birth'=>$form['birth'],'mobile'=>$form['phone']];
            $accounts->insert(['login_key'=>$key,'id'=>$who,'secret'=>Hash::make($form['password']),
                'profile'=>Crypt::encryptString(json_encode($profile,JSON_THROW_ON_ERROR))]);
        } elseif (!$create && $account && Hash::check($form['password'],$account->secret)) $who=$account->id;
        else {
            RateLimiter::hit($limit,60);
            return $back('تعذّر الدخول أو إنشاء الحساب. راجع بياناتك.');
        }
        RateLimiter::clear($limit);
        $session->regenerate(true);
        $session->put('app25',$who);
        $session->put('app26_device',$binding);
        return $back('أهلاً بك في تطبيق المريض.');
    }
}
