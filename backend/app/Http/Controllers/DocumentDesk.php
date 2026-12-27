<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lis\WorkspaceAccess;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class DocumentDesk
{
    private const FORMATS=['application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg'];

    public function handle($db,$org,$actor,$manager,Request $request,$url)
    {
        $home=$url.'?docs=1';
        $name=$db->table('organizations')->where('type','laboratory')->where('id',$org)->value('display_name');
        abort_unless($name!==null,403);
        $categories=['تراخيص','عقود','موظفون','أجهزة','جودة','مراسلات','أخرى'];
        $verbs=['create'=>'إيداع','revise'=>'إصدار جديد','attach'=>'إرفاق','archive'=>'أرشفة','restore'=>'استعادة'];
        $events=$db->table('laboratory_workspace.document_events')->where('organization_id',$org);
        $docs=[];
        $now=now('Asia/Baghdad');
        $today=$now->toDateString();
        $soon=$now->copy()->addDays(30)->toDateString();
        foreach ((clone $events)->orderBy('document_id')->orderBy('revision')
            ->select('document_id','token','revision','kind','payload','actor','created_at')->cursor() as $row) {
            $id=$row->document_id;
            $meta=json_decode(Crypt::decryptString($row->payload),true,8,JSON_THROW_ON_ERROR);
            abort_unless($meta['org']===$org && $meta['token']===$row->token && $meta['document']===$id,409);
            if ($row->kind==='create') {
                if (!$manager && $meta['scope']==='private') continue;
                $docs[$id]=['scope'=>$meta['scope'],'version'=>0,'history'=>[]];
            }
            if (!isset($docs[$id])) continue;
            if (in_array($row->kind,['create','revise'],true)) {
                foreach (['title','category','expiry'] as $field) $docs[$id][$field]=$meta[$field]??null;
                $docs[$id]['version']++;
                $docs[$id]['current']=$row->token;
            }
            $docs[$id]['archived']=$row->kind==='archive';
            $docs[$id]['rev']=$row->revision;
            $docs[$id]['history'][$row->token]=$meta+['actor'=>substr($row->actor,-10),'kind'=>$row->kind,
                'date'=>\Illuminate\Support\Carbon::parse($row->created_at)->tz('Asia/Baghdad')->format('Y-m-d H:i'),
                'version'=>$docs[$id]['version']];
        }
        if ($request->isMethod('post')) {
            $fail=fn($text)=>redirect($home,303)->with('docError',$text);
            $form=$request->post();
            unset($form['_token']);
            $op=$form['op']??'';
            abort_unless(is_string($op) && ($op==='download'||isset($verbs[$op])),422);
            $upload=in_array($op,['create','revise','attach'],true);
            $rules=['op'=>'required|string','token'=>'required|ulid'];
            if ($op!=='create') $rules['document']='required|ulid';
            if ($op!=='download') $rules['note']='required|string|max:300';
            if ($op==='create') $rules['scope']='required|string|in:shared,private';
            elseif ($op!=='download') $rules['rev']='required|integer|min:1';
            if (in_array($op,['create','revise'],true)) $rules+=['title'=>'required|string|max:120',
                'category'=>['required','string',Rule::in($categories)],'expiry'=>'nullable|date_format:Y-m-d'];
            if (array_diff_key($form,$rules) || Validator::make($form,$rules)->fails()
                || array_keys($request->allFiles())!==($upload?['file']:[])) return $fail('راجع الحقول والملف المطلوب.');
            $token=$form['token'];
            $id=$form['document']??$token;
            $doc=$docs[$id]??null;
            if ($op!=='create') abort_unless($doc,404);
            if ($op==='download') {
                $entry=$doc['history'][$token]??null;
                abort_unless(isset($entry['ext']),404);
                $cipher=(clone $events)->where('document_id',$id)->where('token',$token)->value('content');
                $bytes=Crypt::decryptString($cipher);
                abort_unless(hash_equals($entry['digest'],hash('sha256',$bytes)),409);
                Audit::record('laboratory.documents.download',$actor,$org,$token);
                return response($bytes,200,['Content-Type'=>'application/octet-stream','X-Content-Type-Options'=>'nosniff',
                    'Cache-Control'=>'private, no-store','Content-Disposition'=>'attachment; filename="LI-'.$token.'.'.$entry['ext'].'"']);
            }
            if (!WorkspaceAccess::fresh($request->session())) return $fail('انتهت مهلة التعديل. أعد تسجيل الدخول.');
            if (!$manager) abort_unless(!in_array($op,['archive','restore'],true) && ($form['scope']??'shared')==='shared',403);
            if ((clone $events)->where('token',$token)->exists()) return $fail('سُجلت الحركة مسبقاً.');
            if ($doc && ((int)$form['rev']!==(int)$doc['rev'] || $doc['archived']!==($op==='restore')))
                return $fail('تغيّرت الوثيقة. افتح أحدث نسخة قبل المتابعة.');
            $meta=$form+['org'=>$org,'document'=>$id];
            $content=null;
            if ($upload) {
                $file=$request->file('file');
                if (!$file instanceof \Illuminate\Http\UploadedFile || !$file->isValid() || !$file->getSize() || $file->getSize()>1572864)
                    return $fail('اختر ملفاً صالحاً لا يتجاوز ١٫٥ ميغابايت.');
                $bytes=file_get_contents($file->getRealPath());
                $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
                $ext=self::FORMATS[$mime]??null;
                $suffix=strtolower($file->getClientOriginalExtension());
                if (!$ext || ($suffix==='jpeg'?'jpg':$suffix)!==$ext ||
                    ($ext==='pdf' ? !str_starts_with($bytes,'%PDF-') : !@getimagesizefromstring($bytes)))
                    return $fail('صيغة الملف أو امتداده غير مطابق. اختر PDF أو PNG أو JPEG.');
                $meta+=['ext'=>$ext,'size'=>strlen($bytes),'digest'=>hash('sha256',$bytes)];
                $content=Crypt::encryptString($bytes);
            }
            $events->insert(['organization_id'=>$org,'document_id'=>$id,'revision'=>($doc['rev']??0)+1,
                'kind'=>$op,'actor'=>$actor,'token'=>$token,'content'=>$content,
                'payload'=>Crypt::encryptString(json_encode($meta,JSON_THROW_ON_ERROR))]);
            Audit::record('laboratory.documents.'.$op,$actor,$org,$token);
            return redirect($home.'#d'.$id,303)->with('docSaved','تم الحفظ · '.$verbs[$op]);
        }
        $counts=['active'=>0,'soon'=>0,'expired'=>0,'archive'=>0];
        foreach ($docs as $id=>$doc) {
            $state=$doc['archived']?'archive':(!$doc['expiry']?'active':($doc['expiry']<$today?'expired':($doc['expiry']<=$soon?'soon':'active')));
            $docs[$id]['state']=$state;
            $counts[$state]++;
        }
        uasort($docs,fn($a,$b)=>[$a['archived'],$a['expiry']??'9999']<=>[$b['archived'],$b['expiry']??'9999']);
        Audit::record('laboratory.documents.view',$actor,$org);
        return response()->view('documents',compact('name','docs','categories','counts','verbs','manager','org','url','home','today'))
            ->header('Cache-Control','private, no-store');
    }
}
