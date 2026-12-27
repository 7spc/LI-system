@if ($team)
@include('laboratory-team')
@else
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>مساحة المختبر | LI-System</title>
<link rel="stylesheet" href="/identity/bootstrap.rtl.min.css">
@include('design39',['surface39'=>'entry'])
</head>
<body><main class="container py-4">
@if (\App\Domain\Iam\LaboratoryWorkspaceDirectory::enabled())
<a href="{{ route('laboratory.workspace.directory', [], false) }}">العودة إلى مختبراتي</a>
@else
<a href="/identity">العودة إلى الحساب</a>
@endif
<h1 class="my-3">مساحة المختبر</h1>
<dl>
<dt>اسم المختبر</dt><dd>{{ $laboratory->display_name }}</dd>
<dt>حالة المختبر</dt><dd>{{ match ($laboratory->status) {
    'active' => 'نشط',
    'pending_activation' => 'بانتظار التفعيل',
    'suspended' => 'موقوف',
    default => 'غير متاح',
} }}</dd>
</dl>
</main></body></html>
@endif
