<!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title data-ui39>المخزن والمالية · LI System</title>
<link rel="stylesheet" href="/identity/operations.css"><script defer src="/identity/operations.js"></script><link rel="stylesheet" href="/identity/dashboard26.css"><script src="/identity/dashboard26.js" defer></script><link rel="stylesheet" href="/identity/shell38.css"><script type="module" src="/identity/shell38.js"></script></head>
<body class="shell38">
@include('shell38',['dashboard38'=>false])
@php
$token=fn()=>(string)Illuminate\Support\Str::ulid();
$money=fn($n)=>number_format($n);
$current=substr($today,0,7);
$due=array_sum(array_column($suppliers,'due'));
@endphp
<header><b dir="ltr">LI <i>+</i> SYSTEM</b><span>{{ $name }}</span><a data-ui39 href="{{ $url }}">عودة للمختبر ←</a></header>
<main>
@if(session('warning24'))<p data-event40 data-ui39 role="alert">{{ session('warning24') }}</p>@endif
@if(session('saved24'))<p data-event40 data-ui39 role="status">{{ session('saved24') }}</p>@endif
<section class="hero">
<div><small data-ui39>لوحة المدير / نسخة محلية</small><h1 data-ui39>المخزن والمالية</h1><p data-ui39>بالدينار العراقي · توقيت بغداد</p></div>
<div class="period31">
@foreach(['date'=>'يوم','month'=>'شهر','number'=>'سنة'] as $type=>$caption)
<form method="get" action="{{ $url }}"><label>{{ $caption }} التقرير<input type="{{ $type }}" name="stock" value="{{ $type==='number'?substr($month,0,4):($type==='month'?substr($month.'-01',0,7):substr($month.'-01-01',0,10)) }}" @if($type==='number') min="2000" max="2099" @endif required></label><button data-ui39>عرض</button></form>
@endforeach
</div>
</section>
<nav><a data-ui39 href="{{ $url }}?stock=insights-now">الإحصائيات ↗</a><a data-ui39 href="#finance">المالية</a><a href="#alerts">التنبيهات · {{ count($warnings) }}</a><a data-ui39 href="#recipes">الصرف التلقائي</a><a data-ui39 href="#consumption">استهلاك التحاليل</a><a data-ui39 href="#stock">المخزون</a><a data-ui39 href="#suppliers">المجهّزون</a><a data-ui39 href="#buy">المشتريات</a><a data-ui39 href="#lots">الدفعات</a><a data-ui39 href="#expenses">المصاريف</a><a data-ui39 href="#history">الحركات</a></nav>
<div class="dash26"><a data-ui39 href="#lots">دفعات المخزن</a><a href="#suppliers">المستحقات · {{ $money($due) }}</a><button data-ui39 type="button" aria-pressed="false" data-en="Compact view">عرض مضغوط</button></div>
<section id="finance">
<div class="heading"><h2 data-ui39>ملخص الفترة · <bdi>{{ $month }}</bdi></h2><button data-ui39 type="button" id="print">طباعة التقرير</button></div>
<div class="metrics">
@foreach(['صافي فواتير التحاليل'=>$sales,'المقبوض من المرضى'=>$receipts,'النتيجة التشغيلية التقديرية'=>$profit,'صافي حركة النقد'=>$net] as $label=>$n)
<div class="{{ $n<0?'negative':'' }}"><small>{{ $label }}</small><strong dir="ltr">{{ $money($n) }}</strong></div>
@endforeach
</div>
<div class="pair">
<article><h3 data-ui39>الأرباح والخسائر</h3>
@foreach(['صافي المبيعات'=>$sales,'كلفة المواد المصروفة'=>$usage,'التالف المسجل'=>$loss,'المصروفات التشغيلية'=>$expenses,'النتيجة التقديرية'=>$profit] as $label=>$n)
<p class="line">{{ $label }}<bdi>{{ $money($n) }}</bdi></p>
@endforeach
</article>
<article><h3 data-ui39>المشتريات والسيولة</h3>
@foreach(['قيمة المشتريات'=>$purchases,'مدفوعات المجهّزين'=>$paid,'المقبوضات'=>$receipts,'المصاريف المدفوعة'=>$expenses,'صافي النقد'=>$net] as $label=>$n)
<p class="line">{{ $label }}<bdi>{{ $money($n) }}</bdi></p>
@endforeach
</article></div>
<p data-ui39>تُحتسب كلفة المواد عند الصرف أو تسجيل التلف. تتضمن المقبوضات والمدفوعات تسديد الديون السابقة. لا يشمل التقدير الضرائب أو الإهلاك.</p>
<h3>الأرصدة الحالية · {{ $today }}</h3>
<div class="metrics">
@foreach(['قيمة المخزون المتاح'=>$inventory,'منتهي الصلاحية بانتظار التسجيل كتالف'=>$expired,'ديون المرضى'=>$debts,'مستحقات المجهّزين'=>$due] as $label=>$n)
<div><small>{{ $label }}</small><strong>{{ $money($n) }}</strong></div>
@endforeach
</div></section>
@if($month!==$current)<p data-ui39 role="alert">التصفية حسب الفترة لا تغيّر أرصدة اليوم. كل حركة جديدة تُسجّل بتاريخ اليوم.</p>@endif
<section id="alerts"><h2 data-ui39>تنبيهات اليوم</h2>
@forelse($warnings as [$title,$state,$detail])
<div class="line"><b>{{ $title }}</b><em>{{ $state }}</em><bdi>{{ $detail }}</bdi></div>
@empty
<p data-ui39>لا توجد تنبيهات نقص أو انتهاء خلال 30 يوماً.</p>
@endforelse
</section>
<section id="recipes">
<h2 data-ui39>الصرف التلقائي لكل تحليل</h2>
<p data-ui39>حدّد الكميات بوحدات المخزن. يتم الخصم عند أول إرسال للمراجعة فقط. اترك الكميات فارغة لإيقاف الصرف التلقائي. الصرف اليدوي المرتبط بنفس الطلب والتحليل يمنع الخصم التلقائي.</p>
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
<button data-ui39>حفظ إعداد التحليل</button></form></details>
@endforeach
@else
<p data-ui39>أضف أصناف المخزن أولاً.</p>
@endif
</section>
<section id="consumption">
<h2>هامش المواد المباشرة · {{ $month }}</h2>
<p data-ui39>لطلبات الفترة ذات الصرف المرتبط فقط. يوزّع الخصم بنسبة سعر التحليل ويشمل الصرف المرتبط حتى اليوم، دون المصاريف العامة.</p>
@forelse($margins as $code=>$m)
<div class="line"><bdi>{{ $code }}</bdi><span>صافي البيع {{ $money($m['sales']) }}</span><span>الكلفة {{ $money($m['cost']) }}</span><strong>الهامش {{ $money($m['sales']-$m['cost']) }} د.ع · {{ $m['sales']?number_format(100*(1-$m['cost']/$m['sales']),1).'%':'—' }}</strong></div>
@empty
<p data-ui39>لا توجد طلبات بكلفة مرتبطة في الفترة.</p>
@endforelse
<div class="heading"><h2 data-ui39>استهلاك التحاليل</h2><b>{{ $month }}</b></div>
<p data-ui39>الكلفة حسب تاريخ الصرف. اختر فترة الزيارة للبحث عن الطلب. تُسجّل الحركة الجديدة اليوم.</p>
<div class="metrics">
@foreach($usageByAssay as $assay=>$entry)
<div><small>{{ $assay }} · {{ count($entry['orders']) }} طلب</small><strong>{{ $money($entry['cost']) }} د.ع</strong></div>
@endforeach
<div><small data-ui39>صرف عام غير مرتبط بتحليل</small><strong>{{ $money($usage-array_sum(array_column($usageByAssay,'cost'))) }} د.ع</strong></div>
</div>
@if($targets && $items)
<p data-ui39>أدخل كل المواد مرة واحدة لكل تحليل في الطلب. لا تكرّر المواد المصروفة يدوياً. يبدأ الخصم من أقرب دفعة صالحة للانتهاء ثم الدفعات بلا تاريخ.</p>
<p data-ui39>إذا توجد وصفة، طابق جميع موادها وكمياتها قبل الصرف.</p>
<form method="post" action="{{ $home }}" id="consume30">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="consume">
<label data-ui39>التحليل ورقم الطلب<select name="target" required><option data-ui39 value="">اختر الطلب</option>
@foreach($targets as $key=>$title)
<option value="{{ $key }}">{{ $title }}</option>
@endforeach
</select></label>
<div data-materials><div class="material30">
<label data-ui39>الصنف والرصيد المتاح<select name="materials[0][item]" required><option data-ui39 value="">اختر المادة</option>
@foreach($items as $iid=>$material)
<option value="{{ $iid }}" @disabled(!$material['available'])>{{ $material['name'] }} · {{ $material['available'] }} {{ $material['unit'] }}</option>
@endforeach
</select></label>
<label data-ui39>الكمية<input type="number" name="materials[0][qty]" min="1" max="100000" required></label>
<button data-ui39 type="button" data-drop>حذف</button></div></div>
<button data-ui39 type="button" data-more>＋ مادة أخرى</button><button data-ui39 type="submit">تأكيد الصرف للطلب</button>
</form>
@else
<p>{{ !$items?'عرّف الأصناف أولاً.':'لا توجد تحاليل متبقية للصرف ضمن طلبات هذه الفترة.' }}</p>
@endif
</section>
<section id="stock"><h2 data-ui39>دليل الأصناف</h2>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="item">
<label data-ui39>اسم الصنف<input name="name" maxlength="80" required></label><label data-ui39>وحدة القياس<input name="unit" maxlength="25" required placeholder="علبة، قطعة…"></label>
<label data-ui39>حد التنبيه<input type="number" name="threshold" min="0" max="1000000" required></label><button data-ui39>إضافة صنف</button></form>
@foreach($items as $item)
<div class="line"><b>{{ $item['name'] }}</b><span>الموجود {{ $item['total'] }}</span><span>المتاح {{ $item['available'] }} {{ $item['unit'] }}</span><span>الحد {{ $item['threshold'] }}</span></div>
@endforeach</section>
<section id="suppliers"><h2 data-ui39>المجهّزون</h2>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="supplier">
<label data-ui39>اسم المجهّز<input name="name" maxlength="80" required></label><label data-ui39>الهاتف<input type="tel" name="phone" maxlength="24"></label><button data-ui39>إضافة مجهّز</button></form>
@foreach($suppliers as $supplier)
<div class="line"><b>{{ $supplier['name'] }}</b><bdi>{{ $supplier['phone']??'—' }}</bdi><span>المستحق {{ $money($supplier['due']) }}</span></div>
@endforeach</section>
<section id="buy"><h2 data-ui39>فاتورة شراء</h2>
@if($items && $suppliers)
<form id="invoice" method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="buy">
<label data-ui39>المجهّز<select required name="supplier"><option data-ui39 value="">اختر المجهّز</option>@foreach($suppliers as $id=>$supplier)<option value="{{ $id }}">{{ $supplier['name'] }}</option>@endforeach</select></label>
<label data-ui39>رقم الفاتورة<input name="invoice" maxlength="60" required></label>
<div id="rows"><div class="row">
<label data-ui39>الصنف<select name="lines[0][item]" required><option data-ui39 value="">اختر الصنف</option>@foreach($items as $id=>$item)<option value="{{ $id }}">{{ $item['name'] }} · {{ $item['unit'] }}</option>@endforeach</select></label>
<label data-ui39>رمز الدفعة<input name="lines[0][batch]" required maxlength="50"></label>
<label data-ui39>العدد<input type="number" class="qty" name="lines[0][qty]" min="1" max="100000" required></label>
<label data-ui39>سعر الوحدة<input type="number" class="cost" name="lines[0][cost]" min="1" max="100000000" required></label>
<label data-ui39>الصلاحية إن وجدت<input type="date" name="lines[0][expiry]" min="{{ $today }}"></label>
<button type="button" class="remove" aria-label="حذف سطر">×</button>
</div></div>
<button data-ui39 type="button" class="light" id="add">＋ سطر جديد</button>
<label data-ui39>المدفوع الآن<input type="number" name="paid" value="0" required min="0"></label><output aria-live="polite"></output><button data-ui39>تسجيل الشراء</button>
</form>
@else
<p data-ui39>سجّل صنفاً ومجهّزاً أولاً حتى تفتح فاتورة شراء.</p>
@endif
<h3 data-ui39>الفواتير والتسديدات</h3>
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
<label data-ui39>قيمة الدفعة<input name="amount" type="number" min="1" max="{{ $bill['due'] }}" required></label><button data-ui39>تسديد للمجهّز</button>
</form>
@endif
</details>
@endforeach
</section>
<section id="lots"><div class="heading"><h2 data-ui39>دفعات المخزن</h2><input id="search" type="search" aria-label="بحث في الدفعات" placeholder="الصنف أو الدفعة أو الفاتورة"></div>
<p data-ui39>الصرف يدوي من الدفعة المحددة. سجّل التالف بصورة مستقلة.</p>
@foreach($lots as $id=>$lot)
@if($lot['remaining'])
@php($out=!empty($lot['expiry']) && $lot['expiry']<$today)
<details><summary>{{ $items[$lot['item']]['name'] }} · {{ $lot['batch'] }} · فاتورة {{ $bills[$lot['bill']]['invoice'] }} · الرصيد {{ $lot['remaining'] }} · {{ $lot['expiry']??'بلا تاريخ انتهاء' }} @if($out)<em data-ui39>منتهية</em>@endif</summary>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="lot" value="{{ $id }}"><input type="hidden" name="expected" value="{{ $lot['remaining'] }}">
<label data-ui39>الكمية<input type="number" name="qty" min="1" max="{{ $lot['remaining'] }}" required></label><label data-ui39>السبب أو القسم<input name="note" maxlength="150" required></label>
@if(!$out)<button data-ui39 name="kind" value="issue">صرف من المخزون</button>@endif
<button data-ui39 name="kind" value="loss" class="danger">تسجيل تالف</button>
</form></details>
@endif
@endforeach
</section>
<section id="expenses"><p data-ui39>اعتماد الراتب يسجّل المصروف تلقائياً. لا تسجّله مرة ثانية.</p><h2 data-ui39>المصاريف التشغيلية</h2>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="token" value="{{ $token() }}"><input type="hidden" name="kind" value="expense">
<label data-ui39>التصنيف<select name="category">@foreach($categories as $key=>$title)<option data-ui39 value="{{ $key }}">{{ $title }}</option>@endforeach</select></label>
<label data-ui39>الوصف<input name="note" maxlength="150" required></label><label data-ui39>المبلغ المدفوع<input type="number" name="amount" min="1" required></label><button data-ui39>حفظ المصروف</button></form>
<h3>المصاريف حسب التصنيف · {{ $month }}</h3>
@foreach($costs as $category=>$amount)<div class="line">{{ $category }}<b>{{ $money($amount) }}</b></div>@endforeach
</section>
<section id="history"><h2>سجل الحركات · {{ $month }}</h2>
@forelse(array_reverse($history) as [$date,$verb,$detail,$amount,$user,$movement])
<div class="line"><bdi>{{ $date }}</bdi><b>{{ $verb }}</b><span>{{ $detail }}</span><strong>{{ $money($amount) }}</strong><small>الموظف {{ substr($user,-10) }}</small></div>
@if(isset($undo[$movement]))
<details><summary data-ui39>إلغاء أو تصحيح الحركة</summary>
<p data-ui39>يُسجّل العكس بتاريخ اليوم مع إبقاء الأصل. للتصحيح سجّل المبلغ الصحيح بعد العكس.</p>
<form method="post" action="{{ $home }}">@csrf
<input type="hidden" name="kind" value="reverse"><input type="hidden" name="source" value="{{ $movement }}"><input type="hidden" name="token" value="{{ $token() }}">
<label data-ui39>سبب العكس<input name="reason" required minlength="3" maxlength="150"></label>
<button class="danger">عكس {{ $money($amount) }} د.ع</button></form></details>
@endif
@empty
<p data-ui39>لا توجد حركات لهذه الفترة.</p>
@endforelse
</section>
</main></body></html>
