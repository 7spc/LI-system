<?php

declare(strict_types=1);

namespace App\Domain\Lis;

use App\Services\Audit;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class WorkspaceAccess
{
    public static function departments(): array
    {
        $groups=$map=[];
        foreach(Catalogue::ITEMS as $i=>[$code,$title,$group]) {
            $groups[$group]??='D'.$i;
            $map[$code]=$groups[$group];
        }
        return [$groups,$map];
    }

    public static function duty($db,string $org,?string $member): string
    {
        if (!$member) return 'none';
        $role=$db->table('laboratory_workspace.demo_roles')->where('organization_id',$org)
            ->where('member',$member)->orderByDesc('revision')->value('duty')??'none';
        if (!str_starts_with($role,'result:')) return $role;
        $section=substr($role,7);
        $enabled=$db->table('laboratory_workspace.sections')->where('organization_id',$org)
            ->where('section',$section)->orderByDesc('revision')->value('enabled');
        // Built-in departments have no row until the first edit.
        if ($enabled===null) $enabled=in_array($section,self::departments()[0],true);
        return $enabled?$role:'none';
    }

    public static function allowed(bool $manager, ?string $duty): bool
    {
        return $manager || in_array($duty,['desk','labels','reviewer','quality','archive','hr'],true)
            || str_starts_with((string)$duty,'result:');
    }

    public static function fresh($session): bool
    {
        $age=time()-(int)$session->get('step_up_at',0);
        return $age>=0 && $age<=(int)config('foundation.step_up_seconds');
    }

    public static function resolve($db,$organization,$actor,$manager): array
    {
        $staff=app(\App\Domain\Iam\LaboratoryTeamReader::class)->eligible($db,$organization)->where('m.status','active');
        $roles=$manager?$db->table('laboratory_workspace.demo_roles')->where('organization_id',$organization)
            ->orderByDesc('revision')->get()->unique('member')->keyBy('member'):collect();
        $member=(clone $staff)->where('m.user_id',$actor->id)->value('m.id');
        $duty=self::duty($db,$organization,$member);
        $desk=$manager || $duty==='desk';
        $labels=$manager || $duty==='labels';
        $technician=$duty==='reviewer' || str_starts_with($duty,'result:');
        abort_unless(self::allowed($manager,$duty),403);
        $people=$manager ? $staff->get(['m.id','u.email']) : collect();
        return [$roles,$duty,$desk,$labels,$technician,$people];
    }

    public static function assign($db,$organization,$actor,$manager,$people,$roles,$sections,$form,$url)
    {
        abort_unless($manager,403);
        abort_if(array_diff_key($form,array_flip(['member','revision','duty'])) ||
            Validator::make($form,['member'=>'required|ulid','revision'=>'required|integer|min:0','duty'=>['required',Rule::in(array_merge(['none','desk','labels','reviewer','quality','archive','hr'],$sections->where('enabled',true)->keys()->map(fn($id)=>'result:'.$id)->all()))]])->fails(),422);
        $target=$form['member'];
        abort_unless($people->contains('id',$target),403);
        $rev=(int)($roles->get($target)->revision ?? 0);
        abort_unless($rev===(int)$form['revision'],409);
        $db->table('laboratory_workspace.demo_roles')->insert(['organization_id'=>$organization,'member'=>$target,
            'duty'=>$form['duty'],'revision'=>$rev+1,'granted_by'=>$actor->id]);
        Audit::record('laboratory.demo.role.'.$form['duty'],$actor->id,$organization,$target);
        return redirect($url.'#roles',303)->with('lis_success','تم تحديث صلاحية الموظف.');
    }
}
