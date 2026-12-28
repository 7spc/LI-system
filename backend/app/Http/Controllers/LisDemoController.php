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
use App\Domain\Lis\{RuntimeBoundary, WorkspaceAccess, TrainingWorkspace, ReceptionView, PriceBook};
use Symfony\Component\HttpFoundation\Response;

final class LisDemoController
{
    public function __construct(
        private readonly WorkspaceShell $shell,
        private readonly TaskHub $hub,
        private readonly HumanResources $hr,
        private readonly DocumentDesk $documents,
        private readonly QualityDesk $quality,
        private readonly ReceptionCommands $commands,
        private readonly HandlesResults $results,
        private readonly HandlesOperations $finance,
    ) {}

    public function __invoke(Request $request, string $organization, TenantAccess $access): Response
    {
        RuntimeBoundary::requireLocal($request);
        $actor = $request->user();
        $session = $request->session();
        abort_unless($actor instanceof User && $session->get('mfa_verified') === true
            && $session->get('web_login_realm') === WebLoginRealm::ORGANIZATION,403);
        $write = $request->isMethod('post');
        $training= $request->query()===['training'=>'1'];
        $docs=$request->query()===['docs'=>'1'];
        abort_if((!$docs && $request->query()!==['shell'=>'1'] && $request->query()!==['hub'=>'1'] && $request->query()!==['employee'=>'1'] && $request->query()!==['hr'=>'1'] && !$training && $request->query()!==['qc'=>'1'] && $request->query() && $request->query()!==['work'=>'1'] && array_keys($request->query())!==['stock']) || ((!$docs || !$write) && $request->allFiles()) || $request->isJson(),422);
        $url = route('laboratory.lis-demo',['organization'=>$organization]);
        return $access->run($actor,$organization,'organization.read',
            function (Connection $db, $term) use ($actor,$request,$session,$organization,$write,$url,$training): Response {
                abort_unless($term && RuntimeBoundary::accepts($db),403);
                LaboratoryTeamPolicy::checkSession($request,$db,$organization);
                abort_unless($session->get('web_login_epoch')===WebLoginRealm::currentEpoch()
                    && WebLoginRealm::allows($actor,WebLoginRealm::ORGANIZATION)
                    ,403);
                // Read capabilities and module data under the same organisation lock as role changes.
                $lock=$write && $request->query()!==['shell'=>'1']
                    ? 'SELECT pg_advisory_xact_lock(hashtext(?))'
                    : 'SELECT pg_advisory_xact_lock_shared(hashtext(?))';
                $db->selectOne($lock,['demo:'.$organization],false);
                if ($request->query()===['employee'=>'1'])
                    return $this->hr->handle($db,$organization,$actor->id,false,$request,$url,true);
                $manager=LaboratoryTeamPolicy::manager($db,$actor,$organization,new OrganizationPermissionGate($db));
                if ($request->query()===['shell'=>'1'])
                    return $this->shell->read($db,$organization,$actor->id,$manager,$url,$request);
                if ($request->query()===['hub'=>'1'])
                    return $this->hub->handle($db,$organization,$actor->id,$manager,$request,$url);
                if ($request->query('stock')!==null) {
                    abort_unless($manager,403);
                    return $this->finance->operations($db,$organization,$actor->id,$request,$url);
                }
                [$roles,$duty,$desk,$labels,$technician,$people]=WorkspaceAccess::resolve($db,$organization,$actor,$manager);
                if ($request->query()===['hr'=>'1'] || (!$manager && $duty==='hr')) {
                    abort_unless($manager || $duty==='hr',403);
                    abort_unless($request->query()===['hr'=>'1'] || (!$write && !$request->query()),403);
                    return $this->hr->handle($db,$organization,$actor->id,$manager,$request,$url);
                }
                if ($request->query()===['docs'=>'1'] || (!$manager && $duty==='archive')) {
                    abort_unless($manager || $duty==='archive',403);
                    abort_unless($request->query()===['docs'=>'1'] || (!$write && !$request->query()),403);
                    return $this->documents->handle($db,$organization,$actor->id,$manager,$request,$url);
                }
                if ($request->query('qc')==='1' || (!$manager && $duty==='quality')) {
                    abort_unless($manager || $duty==='quality',403);
                    abort_unless($request->query()===['qc'=>'1'] || (!$write && !$request->query()),403);
                    return $this->quality->handle($db,$organization,$actor->id,$manager,$request,$url);
                }
                if ($training) {
                    abort_unless($desk || $labels,403);
                    if (!$write) {
                        $name=$db->table('organizations')->where('id',$organization)->where('type','laboratory')->value('display_name');
                        abort_unless($name!==null,403);
                        $date=fn($value)=>\Illuminate\Support\Carbon::parse($value)->tz('Asia/Baghdad')->format('Y/m/d H:i');
                        $prices=$db->table('laboratory_workspace.demo_prices')->where('organization_id',$organization);
                        Audit::record('laboratory.demo.viewed',$actor->id,$organization);
                        return response()->view('lis-training',TrainingWorkspace::read($db,$organization,$labels)
                            +PriceBook::read($db,$prices)+compact('name','date','desk','manager','labels','organization','url'));
                    }
                    if (!WorkspaceAccess::fresh($session)) return redirect($url,303)->with('lis_warning','أعد تسجيل الدخول قبل الحفظ.');
                    $form=$request->post();
                    unset($form['_token']);
                    $prices = $db->table('laboratory_workspace.demo_prices')->where('organization_id',$organization);
                    return TrainingWorkspace::write($db,$organization,$actor,$manager,$desk,$labels,$form,$url.'?training=1',$prices);
                }
                $name = $db->table('organizations')->where('id',$organization)->where('type','laboratory')->value('display_name');
                abort_unless($name !== null,403);
                $sections=($manager || $technician)?$this->results->sections($db,$organization):collect();
                if ((!$manager && $technician) || $request->query('work')==='1') {
                    abort_unless($manager || $technician,403);
                    return $this->results->workbench($db,$organization,$actor->id,$manager,$duty,$sections,$request,$name,$url);
                }
                if ($write) {
                    return $this->commands->dispatch($request,$db,$organization,$actor,$manager,$desk,$labels,
                        $people,$roles,$sections,$url);
                }
                $prices = $db->table('laboratory_workspace.demo_prices')->where('organization_id',$organization);
                $slot='patient_'.$organization.'_'.$actor->id;
                $intakes=$db->table('laboratory_workspace.intakes')->where('organization_id',$organization);
                $events=$db->table('laboratory_workspace.intake_events')->where('organization_id',$organization);
                $today=now('Asia/Baghdad')->startOfDay()->utc();
                $stamp=$intakes->count().'-'.($desk?$events->count():(clone $events)->where('kind','<>','payment')->count()).'-'.$today->timestamp;
                $appointments=$db->table('laboratory_workspace.bookings')->where('organization_id',$organization);
                if ($desk) $stamp.='-'.(clone $appointments)->count().'-'.(clone $appointments)->max('updated_at');
                if ($request->header('Accept')==='application/vnd.li.queue+json')
                    return response()->json(['stamp'=>$stamp])->header('Cache-Control','private, no-store');
                $patient=null;
                if ($desk && ($id=$session->pull($slot))) {
                    $record=$db->table('laboratory_workspace.patient_registry')->where('organization_id',$organization)->where('id',$id)->first();
                    if ($record) {
                        $patient=\Illuminate\Support\Facades\Crypt::decryptString($record->payload);
                        $patient=json_decode($patient,true,8,JSON_THROW_ON_ERROR);
                        abort_unless($patient['org']===$organization && $patient['id']===$id,409);
                        Audit::record('laboratory.patient.viewed',$actor->id,$organization,$id);
                    }
                }
                $view=ReceptionView::read($db,$organization,$manager,$desk,$appointments,$intakes,$events,$today,$patient)
                    + PriceBook::read($db,$prices);
                if (!$desk) unset($view['history'],$view['open'],$view['items'],$view['defs']);
                $date=fn($value)=>\Illuminate\Support\Carbon::parse($value)->tz('Asia/Baghdad')->format('Y/m/d H:i');
                Audit::record('laboratory.workspace.viewed',$actor->id,$organization);
                return response()->view('lis-demo',$view+compact('organization','url','name','manager','desk','labels','people','roles','date','patient','stamp','sections'))
                    ->header('Cache-Control','private, no-store');
            });
    }
}
