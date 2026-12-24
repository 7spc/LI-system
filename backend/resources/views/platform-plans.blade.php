<!doctype html><html lang="ar" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>إدارة الباقات | LI System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/plan-admin.css"></head>
<body><main class="container py-4">
<a href="/platform/dashboard#plans">عودة إلى لوحة الإدارة</a>
<h1>الباقات والأسعار</h1>
<p>تسري تغييراتك على الطلبات الجديدة. يحتفظ كل طلب سابق بالإصدار الذي اختاره صاحبه. للأرشفة غيّر الحالة واحفظ.</p>
@if (session('plan_saved'))
<script src="/identity/plan-published.js" defer></script>
<p role="status" class="alert alert-success">{{ session('plan_saved') }}</p>
@endif
@if (session('plan_error'))
<p role="alert" class="alert alert-danger">{{ session('plan_error') }}</p>
@endif
@foreach (['new'=>['ar'=>'','en'=>'','active'=>true,'revision'=>0,'features'=>[]]] + $plans as $key=>$p)
@php($retry = old('code') === $key)
<details id="{{ $key }}" @if ($retry) open @endif>
<summary><strong>{{ $key==='new' ? '+ إنشاء باقة جديدة' : $p['ar'].' · '.$p['en'] }}</strong>
@if ($key!=='new')
<span>{{ $p['active'] ? 'متاحة' : 'مؤرشفة' }} · إصدار {{ $p['revision'] }} · {{ number_format($p['slots']) }} حجز شهرياً</span>
<small>شهري {{ \App\Domain\Registration\PlanCatalog::prices($p,'monthly') }} | سنوي {{ \App\Domain\Registration\PlanCatalog::prices($p,'yearly') }}</small>
@endif
</summary>
<form method="post" action="/platform/plans">
@csrf
<input type="hidden" name="code" value="{{ $key }}"><input type="hidden" name="revision" value="{{ $retry ? old('revision') : $p['revision'] }}">
<div class="fields">
@foreach (['ar'=>'الاسم العربي','en'=>'الاسم الإنجليزي'] as $k=>$title)
<label>{{ $title }}<input class="form-control" name="{{ $k }}" required maxlength="45" value="{{ $retry ? old($k) : $p[$k] }}"></label>
@endforeach
<label>الحالة<select class="form-select" name="active">
<option value="1">متاحة للتسجيل</option><option value="0" @selected(!($retry ? old('active') : $p['active']))>مؤرشفة</option></select></label>
</div>
<h2>الأسعار والحدود</h2>
<p>السعر الفارغ غير محدد، والصفر مجاني. السعر السنوي للعام كاملاً. يُطبّق الخصم على الأسعار المدخلة بالعملتين.</p>
<div class="fields">
@foreach (\App\Domain\Registration\PlanCatalog::MONEY + \App\Domain\Registration\PlanCatalog::NUMBERS as $k=>$title)
<label>{{ $title }}<input class="form-control" name="{{ $k }}" type="number"
 min="{{ in_array($k,['slots','priority']) ? 1 : 0 }}" step="{{ str_ends_with($k,'usd') ? '0.01' : '1' }}"
 @required(isset(\App\Domain\Registration\PlanCatalog::NUMBERS[$k]))
 value="{{ $retry ? old($k) : ($p[$k] ?? (isset(\App\Domain\Registration\PlanCatalog::NUMBERS[$k]) ? (in_array($k,['slots','priority']) ? 1 : 0) : '')) }}"></label>
@endforeach
</div>
<h2>المزايا المخطط لها</h2>
<p>تظهر العناصر المحددة في التسجيل ضمن «قيد التطوير». اختيارها لا يفعّل خدمة غير مبنية. يسري هذا أيضاً على حجوزات التطبيق والفروع وترتيب البحث.</p>
<div class="fields">
@foreach (\App\Domain\Registration\PlanCatalog::FLAGS as $flag=>$title)
<label class="switch"><input type="checkbox" name="features[]" value="{{ $flag }}" @checked(in_array($flag,$retry ? (array) old('features',[]) : $p['features'],true))> {{ $title }}</label>
@endforeach
</div>
<label class="d-block mt-3">مزايا إضافية مخطط لها، اكتب كل ميزة بسطر
<textarea class="form-control" name="extra" maxlength="500" rows="3">{{ $retry ? old('extra') : ($p['extra'] ?? '') }}</textarea></label>
<button class="btn btn-success mt-4">حفظ التغييرات</button>
</form></details>
@endforeach
</main></body></html>
