<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>كشف راتب {{ $pay['month'] }}</title>
@if($pdf)<style>{!! file_get_contents(public_path('identity/slip.css')) !!}</style>
@else<link rel="stylesheet" href="/identity/slip.css">@endif
</head><body>
@if(!$pdf)<nav>تعذّر التنزيل المباشر. اختر طباعة ثم حفظ بصيغة PDF من المتصفح. <a href="{{ $home }}#pay">رجوع</a></nav>@endif
<header><strong dir="ltr">LI + SYSTEM</strong><h2>{{ $name }}</h2>الموارد البشرية · نسخة تجريبية خاصة</header>
<h1>كشف راتب · {{ $pay['month'] }}</h1>
<h2>{{ $pay['employee'] }}</h2><p>{{ $pay['job'] }}</p>
<table><thead><tr><th>البند</th><th>المبلغ بالدينار العراقي</th></tr></thead><tbody>
@foreach(['الراتب الأساسي'=>$pay['base'],'المكافآت'=>$pay['bonus'],'الاستقطاعات'=>-$pay['deduct'],'صافي الراتب'=>$pay['net']] as $label=>$amount)
<tr><td>{{ $label }}</td><td dir="ltr">{{ number_format($amount) }}</td></tr>
@endforeach
</tbody></table>
<footer>تاريخ تأكيد الصرف بتوقيت بغداد · <bdi>{{ $pay['decided'] }}</bdi><br>مرجع الكشف · <bdi>{{ $ref }}</bdi><p>بيانات محلية تجريبية. هذا الكشف لا يثبت تحويلاً مصرفياً.</p></footer>
</body></html>
