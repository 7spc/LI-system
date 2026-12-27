<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>طلبات المختبرات | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/platform-dashboard.css">
@include('design39',['surface39'=>'entry'])
</head>
<body class="review-page">
@include('platform-form-header')

<main class="container py-4">
<a href="/platform/dashboard">رجوع إلى لوحة الإدارة</a>
<h1 class="my-3">طلبات المختبرات المؤكّدة</h1>
@if (session('decision'))<p class="alert alert-info" role="status">{{ session('decision') }}</p>@endif
<p> تأكيد البريد لا يعني الموافقة أو تفعيل الاشتراك.</p>
@if ($rows !== [])
<div class="table-responsive">
<table class="table">
<caption>الطلبات المؤكدة التي ما زالت تحتاج إلى مراجعة</caption>
<thead><tr><th scope="col">رقم الطلب</th><th scope="col">الموقع</th><th scope="col">الحالة</th></tr></thead>
<tbody>
@foreach ($rows as $row)
<tr><td>
@if (\App\Domain\Registration\LaboratoryApproval::enabled())
<a href="/platform/laboratory-applications/{{ $row->application_id }}/approval"><bdi dir="ltr">{{ $row->application_id }}</bdi></a>
@else
<bdi dir="ltr">{{ $row->application_id }}</bdi>
@endif
</td>
<td>{{ $row->governorate }} / {{ $row->district }} / {{ $row->subdistrict }}</td>
<td>{{ $row->duplicate_held ? 'موقوف للمطابقة' : 'بانتظار المراجعة' }}</td></tr>
@endforeach
</tbody></table>
</div>
@else
<p>لا توجد طلبات في هذه الصفحة.</p>
@endif
@if ($next !== null)
<form method="post" action="/platform/laboratory-applications">
@csrf
<input type="hidden" name="cursor" value="{{ $next }}">
<button class="btn btn-outline-primary" type="submit">الصفحة التالية</button>
</form>
@endif
</main>
</body></html>
