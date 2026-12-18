<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>مختبراتي | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/identity/platform-dashboard.css">
<link rel="stylesheet" href="/identity/laboratory-team.css">
</head>
<body class="review-page">
@include('platform-symbols')
@include('platform-form-header', ['heading' => 'حساب المختبر'])
<main class="container py-4">
<a href="/identity">العودة إلى الحساب</a>
<h1 class="my-3">مختبراتي</h1>
@if ($laboratories === [])
<p>ماكو مختبر متاح في هذه الصفحة.</p>
@else
<p class="sub">اختر المختبر لعرض صلاحياتك وإدارة عملك فيه.</p>
<ul class="lab-choices">
@foreach ($laboratories as $laboratory)
<li><a href="{{ route('laboratory.workspace', ['organization' => $laboratory->organization_id], false) }}"><svg aria-hidden="true" class="ico"><use href="#i-labs"></use></svg><bdi>{{ $laboratory->display_name }}</bdi><svg aria-hidden="true" class="ico"><use href="#i-arrow"></use></svg></a></li>
@endforeach
</ul>
@endif
@if ($next !== null)
<a href="{{ route('laboratory.workspace.directory', ['after' => $next], false) }}">الصفحة التالية</a>
@endif
@if (request()->query('after') !== null)
<p><a href="{{ route('laboratory.workspace.directory', [], false) }}">الصفحة الأولى</a></p>
@endif
</main></body></html>
