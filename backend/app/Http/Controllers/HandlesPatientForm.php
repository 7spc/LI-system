<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Support\Facades\Validator;

final class HandlesPatientForm
{
    public function patientForm($registry,$organization,$form,$actor,$url,$slot)
    {
        $back=fn(string $message)=>redirect($url.'#patients',303)->with('lis_warning',$message);
        $create=$form['patient_action']==='register';
        $rules=['patient_action'=>'required|in:register,find',
            'birth'=>'required|date_format:Y-m-d|after:1899-12-31|before_or_equal:'.now('Asia/Baghdad')->toDateString(),
            'mobile'=>['required','string','regex:/^07[0-9]{9}$/D']];
        $rules+=['full_name'=>['required','string','min:3','max:120',"regex:/^[\\p{L}\\p{M} .’'-]+$/u"]];
        if ($create) {
            $rules+=['consent_by'=>'required|in:self,guardian','notice'=>'required|in:2026-12-26.23','accepted'=>'required|accepted'];
        }
        if (is_string($form['mobile']??null)) {
            $phone=strtr($form['mobile'],array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'),range(0,9)));
            $form['mobile']=preg_replace('/^(?:[+]964|00964)7/','07',preg_replace('/[ -]/','',$phone));
        }
        if (array_diff_key($form,$rules) || Validator::make($form,$rules)->fails())
            return $back('راجع الاسم وتاريخ الميلاد ورقم الهاتف والموافقة المطلوبة للتسجيل.');
        $id=\App\Domain\Lis\Registry::find($registry,$organization,$form);
        if ($id && $create) return $back('يوجد تطابق في الاسم والهاتف والميلاد. ابحث وتحقق من الهوية قبل المتابعة. لا تدمج ملفين مختلفين.');
        if (!$create && !$id) {
            Audit::record('laboratory.patient.miss',$actor->id,$organization);
            return $back('لا يوجد ملف مطابق في هذا المختبر.');
        }
        if ($create) {
            $id=\App\Domain\Lis\Registry::create($registry,$organization,$form,$actor->id,$form['consent_by'],$form['notice']);
        }
        return redirect($url.'#patients',303)->with($slot,$id);
    }
}
