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
<p>عضويات الموظفين الفعّالة في هذا المختبر.</p>
@if (session('staff_membership_revoked'))
<p role="status">تم إلغاء وصول الموظف إلى هذا المختبر.</p>
@endif
@if (session('staff_invitation_rehearsed'))
<p role="status">تم تسجيل دعوة تجريبية. ما انرسل بريد، وما تنفع للتسجيل.</p>
@endif
@if (\App\Domain\Iam\LaboratoryWorkspaceDirectory::staffInvitationRehearsalEnabled())
<details class="mb-3" @if ($errors->has('email')) open @endif>
<summary>تجربة دعوة موظف</summary>
<form method="POST" action="{{ route('laboratory.workspace.staff.invitations.rehearse', ['organization' => $organization], false) }}">
@csrf
<label for="staff-rehearsal-email" class="form-label">البريد التجريبي للموظف</label>
<input id="staff-rehearsal-email" type="email" name="email" required maxlength="254" class="form-control" dir="ltr" aria-describedby="staff-rehearsal-help">
<p id="staff-rehearsal-help" class="form-text">استخدم عنوان ينتهي بـ example.invalid فقط. تحتاج تحقق حديث بخطوتين، وما ينرسل بريد.</p>
@if ($errors->has('email'))
<p role="alert">أدخل عنوان تجريبي صالح ينتهي بـ example.invalid.</p>
@endif
<button type="submit" class="btn btn-primary">تسجيل دعوة تجريبية</button>
</form>
</details>
@endif
@if ($canRevoke)
<p>لإلغاء الوصول تحتاج تحقق حديث بعامل ثانٍ. الإلغاء يخص هذا المختبر فقط.</p>
@endif
@if ($errors->has('confirm'))
<p role="alert">أكّد إلغاء الوصول قبل المتابعة.</p>
@endif
@if ($members === [])
<p>ماكو موظفين فعّالين في هذه الصفحة.</p>
@else
<ul class="list-group mb-3">
@foreach ($members as $member)
<li class="list-group-item text-break">
<bdi dir="ltr">{{ $member->email }}</bdi>
@if ($canRevoke)
<details class="mt-2">
<summary>إلغاء وصول هذا الموظف</summary>
<form method="POST" action="{{ route('laboratory.workspace.staff.revoke', ['organization' => $organization, 'membership' => $member->membership_id], false) }}">
@csrf
<label class="d-block"><input type="checkbox" name="confirm" value="1" required> أؤكد إلغاء وصول هذا الموظف من هذا المختبر.</label>
<button type="submit" class="btn btn-outline-danger mt-2">إلغاء الوصول</button>
</form>
</details>
@endif
</li>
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
