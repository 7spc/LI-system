<!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>المخزن والمالية · LI System</title>
<link rel="stylesheet" href="/identity/operations.css"><script defer src="/identity/operations.js"></script><link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head>
<body class="shell38">
@include('shell38',['dashboard38'=>false])
@php
$token=fn()=>(string)Illuminate\Support\Str::ulid();
$money=fn($n)=>number_format($n);
$current=substr($today,0,7);
$due=array_sum(array_column($suppliers,'due'));
@endphp
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span><a href="{{ $url }}">عودة للمختبر ←</a></header>
<main>
@if(session('warning24'))<p role="alert">{{ session('warning24') }}</p>@endif
@if(session('saved24'))<p role="status">{{ session('saved24') }}</p>@endif
<section class="hero">
<div><small>لوحة المدير / نسخة محلية</small><h1>المخزن والمالية</h1><p>بالدينار العراقي · توقيت بغداد</p></div>
<div class="period31">
@foreach(['date'=>'يوم','month'=>'شهر','number'=>'سنة'] as $type=>$caption)
<form method="get" action="{{ $url }}"><label>{{ $caption }} التقرير<input type="{{ $type }}" name="stock" value="{{ $type==='number'?substr($month,0,4):($type==='month'?substr($month.'-01',0,7):substr($month.'-01-01',0,10)) }}" @if($type==='number') min="2000" max="2099" @endif required></label><button>عرض</button></form>
@endforeach
</div>
</section>
<nav><a href="{{ $url }}?stock=insights-now">الإحصائيات ↗</a><a href="#finance">المالية</a><a href="#alerts">التنبيهات · {{ count($warnings) }}</a><a href="#recipes">الصرف التلقائي</a><a href="#consumption">استهلاك التحاليل</a><a href="#stock">المخزون</a><a href="#suppliers">المجهّزون</a><a href="#buy">المشتريات</a><a href="#lots">الدفعات</a><a href="#expenses">المصاريف</a><a href="#history">الحركات</a></nav>
<div class="dash26"><a href="#lots">دفعات المخزن</a><a href="#suppliers">المستحقات · {{ $money($due) }}</a><button type="button" aria-pressed="false" data-en="Compact view">عرض مضغوط</button></div>
<section id="finance">
<div class="heading"><h2>ملخص الفترة · <bdi>{{ $month }}</bdi></h2><button type="button" id="print">طباعة التقرير</button></div>
<div class="metrics">
@foreach(['صافي فواتير التحاليل'=>$sales,'المقبوض من المرضى'=>$receipts,'النتيجة التشغيلية التقديرية'=>$profit,'صافي حركة النقد'=>$net] as $label=>$n)
<div class="{{ $n<0?'negative':'' }}"><small>{{ $label }}</small><strong dir="ltr">{{ $money($n) }}</strong></div>
@endforeach
</div>
<div class="pair">
<article><h3>الأرباح والخسائر</h3>
@foreach(['صافي المبيعات'=>$sales,'كلفة المواد المصروفة'=>$usage,'التالف المسجل'=>$loss,'المصروفات التشغيلية'=>$expenses,'النتيجة التقديرية'=>$profit] as $label=>$n)
<p class="line">{{ $label }}<bdi>{{ $money($n) }}</bdi></p>
@endforeach
</article>
<article><h3>المشتريات والسيولة</h3>
@foreach(['قيمة المشتريات'=>$purchases,'مدفوعات المجهّزين'=>$paid,'المقبوضات'=>$receipts,'المصاريف المدفوعة'=>$expenses,'صافي النقد'=>$net] as $label=>$n)
<p class="line">{{ $label }}<bdi>{{ $money($n) }}</bdi></p>
@endforeach
</article></div>
<p>تُحتسب كلفة المواد عند الصرف أو تسجيل التلف. تتضمن المقبوضات والمدفوعات تسديد الديون السابقة. لا يشمل التقدير الضرائب أو الإهلاك.</p>
<h3>الأرصدة الحالية · {{ $today }}</h3>
<div class="metrics">
@foreach(['قيمة المخزون المتاح'=>$inventory,'منتهي الصلاحية بانتظار التسجيل كتالف'=>$expired,'ديون المرضى'=>$debts,'مستحقات المجهّزين'=>$due] as $label=>$n)
<div><small>{{ $label }}</small><strong>{{ $money($n) }}</strong></div>
@endforeach
</div></section>
@if($month!==$current)<p role="alert">التصفية حسب الفترة لا تغيّر أرصدة اليوم. كل حركة جديدة تُسجّل بتاريخ اليوم.</p>@endif
<section id="alerts"><h2>تنبيهات اليوم</h2>
@forelse($warnings as [$title,$state,$detail])
<div class="line"><b>{{ $title }}</b><em>{{ $state }}</em><bdi>{{ $detail }}</bdi></div>
@empty
<p>لا توجد تنبيهات نقص أو انتهاء خلال 30 يوماً.</p>
@endforelse
</section>
<section id="recipes">
<h2>الصرف التلقائي لكل تحليل</h2>
<p>حدّد الكميات بوحدات المخزن. يتم الخصم عند أول إرسال للمراجعة فقط. اترك الكميات فارغة لإيقاف الصرف التلقائي. الصرف اليدوي المرتبط بنفس الطلب والتحليل يمنع الخصم التلقائي.</p>
@if($items)
@foreach($catalog as $test)
@php($recipe=$recipes[$test[0]]??[])
<details><summary><bdi>{{ $test[0] }}</bdi> · {{ $test[1] }} · {{ empty($recipe['required'])?'يدوي':'تلقائي · '.count($recipe['required']).' أصناف' }}</summary>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="kind" value="recipe"><input type="hidden" name="token" value="{{ $token() }}">
<input type="hidden" name="assay" value="{{ $test[0] }}"><input type="hidden" name="version" value="{{ $recipe['version']??'new' }}">
@foreach($items as $iid=>$material)
<label>{{ $material['name'] }} · {{ $material['unit'] }}
<input type="number" name="required[{{ $iid }}]" min="0" max="100000" placeholder="0" value="{{ $recipe['required'][$iid]??'' }}"></label>
@endforeach
<button>حفظ إعداد التحليل</button></form></details>
@endforeach
@else
<p>أضف أصناف المخزن أولاً.</p>
@endif
</section>
<section id="consumption">
<h2>هامش المواد المباشرة · {{ $month }}</h2>
<p>لطلبات الفترة ذات الصرف المرتبط فقط. يوزّع الخصم بنسبة سعر التحليل ويشمل الصرف المرتبط حتى اليوم، دون المصاريف العامة.</p>
@forelse($margins as $code=>$m)
<div class="line"><bdi>{{ $code }}</bdi><span>صافي البيع {{ $money($m['sales']) }}</span><span>الكلفة {{ $money($m['cost']) }}</span><strong>الهامش {{ $money($m['sales']-$m['cost']) }} د.ع · {{ $m['sales']?number_format(100*(1-$m['cost']/$m['sales']),1).'%':'—' }}</strong></div>
@empty
<p>لا توجد طلبات بكلفة مرتبطة في الفترة.</p>
@endforelse
<div class="heading"><h2>استهلاك التحاليل</h2><b>{{ $month }}</b></div>
<p>الكلفة حسب تاريخ الصرف. اختر فترة الزيارة للبحث عن الطلب. تُسجّل الحركة الجديدة اليوم.</p>
<div class="metrics">
@foreach($usageByAssay as $assay=>$entry)
<div><small>{{ $assay }} · {{ count($entry['orders']) }} طلب</small><strong>{{ $money($entry['cost']) }} د.ع</strong></div>
@endforeach
<div><small>صرف عام غير مرتبط بتحليل</small><strong>{{ $money($usage-array_sum(array_column($usageByAssay,'cost'))) }} د.ع</strong></div>
</div>
@if($targets && $items)
<p>أدخل كل المواد مرة واحدة لكل تحليل في الطلب. لا تكرّر المواد المصروفة يدوياً. يبدأ الخصم من أقرب دفعة صالحة للانتهاء ثم الدفعات بلا تاريخ.</p>
<form method="post" action="{{ $home }}" id="consume30">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="consume">
<label>التحليل ورقم الطلب<select name="target" required><option value="">اختر الطلب</option>
@foreach($targets as $key=>$title)
<option value="{{ $key }}">{{ $title }}</option>
@endforeach
</select></label>
<div data-materials><div class="material30">
<label>الصنف والرصيد المتاح<select name="materials[0][item]" required><option value="">اختر المادة</option>
@foreach($items as $iid=>$material)
<option value="{{ $iid }}" @disabled(!$material['available'])>{{ $material['name'] }} · {{ $material['available'] }} {{ $material['unit'] }}</option>
@endforeach
</select></label>
<label>الكمية<input type="number" name="materials[0][qty]" min="1" max="100000" required></label>
<button type="button" data-drop>حذف</button></div></div>
<button type="button" data-more>＋ مادة أخرى</button><button type="submit">تأكيد الصرف للطلب</button>
</form>
@else
<p>{{ !$items?'عرّف الأصناف أولاً.':'لا توجد تحاليل متبقية للصرف ضمن طلبات هذه الفترة.' }}</p>
@endif
</section>
<section id="stock"><h2>دليل الأصناف</h2>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="item">
<label>اسم الصنف<input name="name" maxlength="80" required></label><label>وحدة القياس<input name="unit" maxlength="25" required placeholder="علبة، قطعة…"></label>
<label>حد التنبيه<input type="number" name="threshold" min="0" max="1000000" required></label><button>إضافة صنف</button></form>
@foreach($items as $item)
<div class="line"><b>{{ $item['name'] }}</b><span>الموجود {{ $item['total'] }}</span><span>المتاح {{ $item['available'] }} {{ $item['unit'] }}</span><span>الحد {{ $item['threshold'] }}</span></div>
@endforeach</section>
<section id="suppliers"><h2>المجهّزون</h2>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="supplier">
<label>اسم المجهّز<input name="name" maxlength="80" required></label><label>الهاتف<input type="tel" name="phone" maxlength="24"></label><button>إضافة مجهّز</button></form>
@foreach($suppliers as $supplier)
<div class="line"><b>{{ $supplier['name'] }}</b><bdi>{{ $supplier['phone']??'—' }}</bdi><span>المستحق {{ $money($supplier['due']) }}</span></div>
@endforeach</section>
<section id="buy"><h2>فاتورة شراء</h2>
@if($items && $suppliers)
<form id="invoice" method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="buy">
<label>المجهّز<select required name="supplier"><option value="">اختر المجهّز</option>@foreach($suppliers as $id=>$supplier)<option value="{{ $id }}">{{ $supplier['name'] }}</option>@endforeach</select></label>
<label>رقم الفاتورة<input name="invoice" maxlength="60" required></label>
<div id="rows"><div class="row">
<label>الصنف<select name="lines[0][item]" required><option value="">اختر الصنف</option>@foreach($items as $id=>$item)<option value="{{ $id }}">{{ $item['name'] }} · {{ $item['unit'] }}</option>@endforeach</select></label>
<label>رمز الدفعة<input name="lines[0][batch]" required maxlength="50"></label>
<label>العدد<input type="number" class="qty" name="lines[0][qty]" min="1" max="100000" required></label>
<label>سعر الوحدة<input type="number" class="cost" name="lines[0][cost]" min="1" max="100000000" required></label>
<label>الصلاحية إن وجدت<input type="date" name="lines[0][expiry]" min="{{ $today }}"></label>
<button type="button" class="remove" aria-label="حذف سطر">×</button>
</div></div>
<button type="button" class="light" id="add">＋ سطر جديد</button>
<label>المدفوع الآن<input type="number" name="paid" value="0" required min="0"></label><output aria-live="polite"></output><button>تسجيل الشراء</button>
</form>
@else
<p>سجّل صنفاً ومجهّزاً أولاً حتى تفتح فاتورة شراء.</p>
@endif
<h3>الفواتير والتسديدات</h3>
@foreach(array_reverse($bills,true) as $id=>$bill)
<details><summary>{{ $suppliers[$bill['supplier']]['name'] }} · {{ $bill['invoice'] }} · {{ $bill['date'] }} · المتبقي {{ $money($bill['due']) }}</summary>
@foreach($bill['lines'] as $line)
<p>{{ $items[$line['item']]['name'] }} · {{ $line['batch'] }} · {{ $line['qty'] }} × {{ $money($line['cost']) }}</p>
@endforeach
<p>الإجمالي {{ $money($bill['total']) }} · المسدّد {{ $money($bill['total']-$bill['due']) }}</p>
@if($bill['due'])
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="pay">
<input type="hidden" name="bill" value="{{ $id }}"><input type="hidden" name="expected" value="{{ $bill['due'] }}">
<label>قيمة الدفعة<input name="amount" type="number" min="1" max="{{ $bill['due'] }}" required></label><button>تسديد للمجهّز</button>
</form>
@endif
</details>
@endforeach
</section>
<section id="lots"><div class="heading"><h2>دفعات المخزن</h2><input id="search" type="search" aria-label="بحث في الدفعات" placeholder="الصنف أو الدفعة أو الفاتورة"></div>
<p>الصرف يدوي من الدفعة المحددة. سجّل التالف بصورة مستقلة.</p>
@foreach($lots as $id=>$lot)
@if($lot['remaining'])
@php($out=!empty($lot['expiry']) && $lot['expiry']<$today)
<details><summary>{{ $items[$lot['item']]['name'] }} · {{ $lot['batch'] }} · فاتورة {{ $bills[$lot['bill']]['invoice'] }} · الرصيد {{ $lot['remaining'] }} · {{ $lot['expiry']??'بلا تاريخ انتهاء' }} @if($out)<em>منتهية</em>@endif</summary>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="lot" value="{{ $id }}"><input type="hidden" name="expected" value="{{ $lot['remaining'] }}">
<label>الكمية<input type="number" name="qty" min="1" max="{{ $lot['remaining'] }}" required></label><label>السبب أو القسم<input name="note" maxlength="150" required></label>
@if(!$out)<button name="kind" value="issue">صرف من المخزون</button>@endif
<button name="kind" value="loss" class="danger">تسجيل تالف</button>
</form></details>
@endif
@endforeach
</section>
<section id="expenses"><h2>المصاريف التشغيلية</h2>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="expense">
<label>التصنيف<select name="category">@foreach($categories as $key=>$title)<option value="{{ $key }}">{{ $title }}</option>@endforeach</select></label>
<label>الوصف<input name="note" maxlength="150" required></label><label>المبلغ المدفوع<input type="number" name="amount" min="1" required></label><button>حفظ المصروف</button></form>
<h3>المصاريف حسب التصنيف · {{ $month }}</h3>
@foreach($costs as $category=>$amount)<div class="line">{{ $category }}<b>{{ $money($amount) }}</b></div>@endforeach
</section>
<section id="history"><h2>سجل الحركات · {{ $month }}</h2>
@forelse(array_reverse($history) as [$date,$verb,$detail,$amount,$user,$movement])
<div class="line"><bdi>{{ $date }}</bdi><b>{{ $verb }}</b><span>{{ $detail }}</span><strong>{{ $money($amount) }}</strong><small>الموظف {{ substr($user,-10) }}</small></div>
@if(isset($undo[$movement]))
<details><summary>إلغاء أو تصحيح الحركة</summary>
<p>يُسجّل العكس بتاريخ اليوم مع إبقاء الأصل. للتصحيح سجّل المبلغ الصحيح بعد العكس.</p>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="kind" value="reverse"><input type="hidden" name="source" value="{{ $movement }}"><input type="hidden" name="token" value="{{ $token() }}">
<label>سبب العكس<input name="reason" required minlength="3" maxlength="150"></label>
<button class="danger">عكس {{ $money($amount) }} د.ع</button></form></details>
@endif
@empty
<p>لا توجد حركات لهذه الفترة.</p>
@endforelse
</section>
</main></body></html>
