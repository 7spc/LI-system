<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ExceptionInterface;

final class EmployeeSlip
{
    public static function download($name,$pay,$ref,$home,bool $english=false)
    {
        $context=compact('name','pay','ref','home','english');
        $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
        try {
            $renderer=new Process([(app()->environment('testing') ? (getenv('LI_TEST_RENDERER') ?: '/usr/bin/weasyprint') : '/usr/bin/weasyprint'),'-','-']);
            $renderer->setInput(view('employee-slip',['pdf'=>true]+$context)->render())->setTimeout(15)->run();
            $bytes=$renderer->getOutput();
            if ($renderer->isSuccessful() && strlen($bytes)<=4194304 && str_starts_with($bytes,'%PDF-'))
                return response($bytes,200,$headers+['Content-Type'=>'application/pdf',
                    'Content-Disposition'=>'attachment; filename="LI-Payslip-'.$pay['month'].'.pdf"']);
        } catch (ExceptionInterface $e) {
            // The native launcher may lack the Docker renderer.
        }
        return response()->view('employee-slip',['pdf'=>false]+$context,200,$headers);
    }
}
