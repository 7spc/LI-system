<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lis\{PriceBook, WorkspaceAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

final class ReceptionCommands
{
    public function __construct(
        private readonly HandlesPatientForm $patients,
        private readonly HandlesIntakes $intakes,
        private readonly HandlesBookings $bookings,
    ) {}

    public function dispatch(Request $request, $db, $organization, $actor, $manager, $desk, $labels,
        $people, $roles, $sections, $url): Response
    {
        $session=$request->session();
        if (!WorkspaceAccess::fresh($session)) {
            return redirect($url,303)->with('lis_warning','انتهت مهلة التعديل. أعد تسجيل الدخول قبل الحفظ.');
        }
        $form = $request->post();
        unset($form['_token']);
        $actions=array_intersect(array_keys($form),['booking_action','open_visit','intake_action','patient_action','member','item']);
        abort_unless(count($actions)===1,422);
        $action=reset($actions);
        abort_unless(is_string($form[$action]),422);
        $prices = $db->table('laboratory_workspace.demo_prices')->where('organization_id',$organization);
        $registry=$db->table('laboratory_workspace.patient_registry')->where('organization_id',$organization);
        $slot='patient_'.$organization.'_'.$actor->id;
        $intakes=$db->table('laboratory_workspace.intakes')->where('organization_id',$organization);
        if ($action==='booking_action') {
            abort_unless($desk,403);
            return $this->bookings->bookingDesk($db,$organization,$actor->id,$manager,$url,$form,$registry,$prices);
        }
        if ($action==='open_visit') {
            abort_unless($desk,403);
            abort_unless(count($form)===1 && !Validator::make($form,['open_visit'=>'required|ulid'])->fails(),422);
            $ref=(clone $intakes)->where('id',$form['open_visit'])->value('patient');
            abort_unless($ref,404);
            return redirect($url.'#patients',303)->with($slot,$ref);
        }
        if ($action==='intake_action')
            return $this->intakes->intakeWrite($db,$organization,$actor->id,$desk,$labels,$form,$url,$prices,$registry,$slot);
        if ($action==='patient_action') {
            abort_unless($desk,403);
            return $this->patients->patientForm($registry,$organization,$form,$actor,$url,$slot);
        }
        if ($action==='member') return WorkspaceAccess::assign($db,$organization,$actor,$manager,$people,$roles,$sections,$form,$url);
        return PriceBook::save($prices,$organization,$actor,$manager,$url,$form,$sections);
    }
}
