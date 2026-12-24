<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeamPolicy;
use App\Domain\Iam\OrganizationPermissionGate;
use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\TenantAccess;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class LisDemoController
{
    private const ITEMS = [
        1=>['CBC','صورة الدم الكاملة','أمراض الدم'],
        2=>['HbA1c','السكر التراكمي','الكيمياء'],
        3=>['GLU','سكر الدم','الكيمياء'],
        4=>['TSH','الهرمون المنبه للغدة الدرقية','الهرمونات'],
        5=>['FT4','الثيروكسين الحر','الهرمونات'],
        6=>['CRP','البروتين المتفاعل C','المناعة'],
        7=>['ALT','إنزيم ناقلة أمين الألانين','الكيمياء'],
        8=>['AST','إنزيم ناقلة أمين الأسبارتات','الكيمياء'],
        9=>['CREA','الكرياتينين','الكيمياء'],
        10=>['Ferritin','الفيريتين','المناعة'],
        11=>['Vit D','فيتامين د','الكيمياء'],
        12=>['ESR','سرعة ترسيب الدم','أمراض الدم'],
    ];

    public function __invoke(Request $request, string $organization, TenantAccess $access): Response
    {
        abort_unless(LaboratoryTeamPolicy::enabled($request)
            && config('database.connections.pgsql.database') === 'li_browser_pilot_test',404);
        $actor = $request->user();
        $session = $request->session();
        abort_unless($actor instanceof User && $session->get('mfa_verified') === true
            && $session->get('web_login_realm') === WebLoginRealm::ORGANIZATION,403);
        $write = $request->isMethod('post');
        abort_if($request->query() || $request->allFiles() || $request->isJson(),422);
        $url = route('laboratory.lis-demo',['organization'=>$organization]);
        return $access->run($actor,$organization,'organization.read',
            function (Connection $db, $term) use ($actor,$request,$session,$organization,$write,$url): Response {
                abort_unless($term && $db->getDatabaseName()==='li_browser_pilot_test',403);
                LaboratoryTeamPolicy::checkSession($request,$db,$organization);
                abort_unless($session->get('web_login_epoch')===WebLoginRealm::currentEpoch()
                    && WebLoginRealm::allows($actor,WebLoginRealm::ORGANIZATION)
                    && LaboratoryTeamPolicy::manager($db,$actor,$organization,new OrganizationPermissionGate($db)),403);
                $name = $db->table('organizations')->where('id',$organization)->where('type','laboratory')->value('display_name');
                abort_unless($name !== null,403);
                $entries = $db->table('laboratory_workspace.demo_entries')->where('organization_id',$organization);
                $prices = $db->table('laboratory_workspace.demo_prices')->where('organization_id',$organization);
                if ($write) {
                    $age = time()-(int)$session->get('step_up_at',0);
                    if ($age<0 || $age>config('foundation.step_up_seconds')) {
                        return redirect($url,303)->with('lis_warning','انتهت مهلة التعديل. أعد تسجيل الدخول قبل الحفظ.');
                    }
                    $form = $request->post();
                    unset($form['_token']);
                    $register = array_key_exists('scenario',$form);
                    $rules = $register ? ['scenario'=>'required|integer|between:1,60'] : [
                        'item'=>['required','integer',Rule::in(array_keys(self::ITEMS))],
                        'revision'=>'required|integer|between:0,2147483646',
                        'price'=>'required|integer|between:0,99999999',
                        'minutes'=>'required|integer|between:1,43200',
                        'enabled'=>'required|in:0,1',
                    ];
                    abort_if(array_diff_key($form,$rules) || Validator::make($form,$rules)->fails(),422);
                    if ($register) {
                        $n = (int)$form['scenario'];
                        $saved = $entries->insertOrIgnore(['organization_id'=>$organization,'scenario'=>$n]);
                        Audit::record($saved?'laboratory.demo.added':'laboratory.demo.duplicate',$actor->id,$organization);
                        $code = sprintf('DEMO-%03d',$n);
                        return redirect($url.'#registry',303)->with($saved?'lis_success':'lis_warning',
                            $saved ? "تم تسجيل $code." : "الملف $code مسجّل مسبقاً. لم ننشئ نسخة ثانية.");
                    }
                    $item = (int)$form['item'];
                    $rev = (int)$form['revision'];
                    if ((int)(clone $prices)->where('item',$item)->max('revision') !== $rev ||
                        !$prices->insertOrIgnore(['organization_id'=>$organization,'item'=>$item,
                            'revision'=>$rev+1,'price'=>(int)$form['price'],'minutes'=>(int)$form['minutes'],
                            'enabled'=>$form['enabled']==='1'])) {
                        return redirect($url.'#catalog',303)->with('lis_warning','تغير الإصدار. راجع آخر سعر قبل الحفظ.');
                    }
                    Audit::record('laboratory.demo.price_saved',$actor->id,$organization);
                    return redirect($url.'#catalog',303)->with('lis_success','تم حفظ إصدار جديد لتحليل '.self::ITEMS[$item][0]);
                }
                $rows = $entries->orderByDesc('created_at')->get();
                $history = $db->query()->fromSub($prices->selectRaw('*, row_number() over (partition by item order by revision desc) as pos'),'versions')
                    ->where('pos','<=',5)->orderBy('item')->orderByDesc('revision')->get()->groupBy('item');
                $items = self::ITEMS;
                $active = $history->filter(fn ($group)=>$group->first()->enabled)->count();
                Audit::record('laboratory.demo.viewed',$actor->id,$organization);
                return response()->view('lis-demo',compact('organization','url','name','rows','history','items','active'))
                    ->header('Cache-Control','private, no-store');
            });
    }
}
