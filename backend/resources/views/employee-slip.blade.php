<!doctype html><html lang="{{ $english ? 'en' : 'ar' }}" dir="{{ $english ? 'ltr' : 'rtl' }}"><head><meta charset="utf-8"><title>{{ $english ? 'Payslip' : 'كشف راتب' }} {{ $pay['month'] }}</title>
@if($pdf)<style>{!! file_get_contents(public_path('identity/slip.css')) !!}</style>
@else<link rel="stylesheet" href="/identity/slip.css">@endif
</head><body>
@if(!$pdf)<nav>{{ $english ? 'Download failed. Use Print and save as PDF in your browser.' : 'تعذّر التنزيل المباشر. اختر طباعة ثم حفظ بصيغة PDF من المتصفح.' }} <a href="{{ $home }}#pay">{{ $english ? 'Back' : 'رجوع' }}</a></nav>@endif
<header><strong dir="ltr">LI + SYSTEM</strong><h2>{{ $name }}</h2>{{ $english ? 'HR · Private preview' : 'الموارد البشرية · نسخة تجريبية خاصة' }}</header>
<h1>{{ $english ? 'Payslip' : 'كشف راتب' }} · {{ $pay['month'] }}</h1>
<h2>{{ $pay['employee'] }}</h2><p>{{ $pay['job'] }}</p>
<table><thead><tr><th>{{ $english ? 'Item' : 'البند' }}</th><th>{{ $english ? 'Amount in IQD' : 'المبلغ بالدينار العراقي' }}</th></tr></thead><tbody>
@foreach(['الراتب الأساسي'=>$pay['base'],'المكافآت'=>$pay['bonus'],'الاستقطاعات'=>-$pay['deduct'],'صافي الراتب'=>$pay['net']] as $label=>$amount)
<tr><td>{{ $english ? ['الراتب الأساسي'=>'Base pay','المكافآت'=>'Bonuses','الاستقطاعات'=>'Deductions','صافي الراتب'=>'Net pay'][$label] : $label }}</td><td dir="ltr">{{ number_format($amount) }}</td></tr>
@endforeach
</tbody></table>
<footer>{{ $english ? 'Payment confirmed · Baghdad time' : 'تاريخ تأكيد الصرف بتوقيت بغداد' }} · <bdi>{{ $pay['decided'] }}</bdi><br>{{ $english ? 'Payslip reference' : 'مرجع الكشف' }} · <bdi>{{ $ref }}</bdi><p>{{ $english ? 'Local preview. This slip is not evidence of a bank transfer.' : 'بيانات محلية تجريبية. هذا الكشف لا يثبت تحويلاً مصرفياً.' }}</p></footer>
</body></html>
