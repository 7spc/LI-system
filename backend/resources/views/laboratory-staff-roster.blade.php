<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>فريق المختبر | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
</head>
<body><main class="container py-4">
<a href="{{ route('laboratory.workspace', ['organization' => $organization], false) }}">العودة إلى مساحة المختبر</a>
<h1 class="my-3">فريق المختبر</h1>
<p class="text-break">{{ $laboratory->display_name }}</p>
<p>عضويات الموظفين الفعّالة. هذه الصفحة للعرض فقط.</p>
@if ($members === [])
<p>ماكو موظفين فعّالين في هذه الصفحة.</p>
@else
<ul class="list-group mb-3">
@foreach ($members as $member)
<li class="list-group-item text-break"><bdi dir="ltr">{{ $member->email }}</bdi></li>
@endforeach
</ul>
@endif
@if ($next !== null)
<a href="{{ route('laboratory.workspace.staff', ['organization' => $organization, 'after' => $next], false) }}">الصفحة التالية</a>
@endif
@if ($after !== null)
<p><a href="{{ route('laboratory.workspace.staff', ['organization' => $organization], false) }}">الصفحة الأولى</a></p>
@endif
</main></body></html>
