<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>مختبراتي | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
</head>
<body><main class="container py-4">
<a href="/identity">العودة إلى الحساب</a>
<h1 class="my-3">مختبراتي</h1>
@if ($laboratories === [])
<p>ماكو مختبر متاح في هذه الصفحة.</p>
@else
<ul class="list-group mb-3">
@foreach ($laboratories as $laboratory)
<li class="list-group-item text-break"><a href="{{ route('laboratory.workspace', ['organization' => $laboratory->organization_id], false) }}">{{ $laboratory->display_name }}</a></li>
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
