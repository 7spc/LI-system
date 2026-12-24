<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>LI System | بوابة المختبرات</title>
<link rel="stylesheet" href="/identity/portal.css">
</head>
<body>
<header><div class="frame bar"><a href="/" class="logo" dir="ltr"><b>LI+</b> SYSTEM</a>
<nav><a href="#services" data-en="Services">الخدمات</a><a href="#plans" data-en="Plans">الباقات</a><a href="#patient" data-en="Patient app">تطبيق المريض</a></nav>
<button type="button" id="language">English</button>
<a class="action" href="/identity?lab=1" data-en="Lab sign in">دخول المختبر</a></div></header>
<main class="frame">
<section class="hero">
<div><small data-en="LABORATORY PORTAL   /   LOCAL PREVIEW">بوابة المختبرات  /  تجربة محلية</small>
<h1 data-en="Your lab starts here">مختبرك يبدأ من هنا</h1>
<p data-en="Apply for a laboratory account, choose your monthly booking capacity and manage your team after activation.">قدّم طلب فتح مختبر، واختر عدد حجوزات التطبيق المناسب لعملك، وأدِر فريقك بعد التفعيل.</p>
@if ($intake)
<a class="action" href="/registration/laboratory" data-en="Register a laboratory">تسجيل مختبر جديد</a>
@else
<span data-en="Registration is currently closed">التسجيل مغلق حالياً</span>
@endif
<a class="link" href="#plans" data-en="Compare plans">قارن الباقات</a></div>
<aside>
<svg viewBox="0 0 400 230" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round">
<circle cx="200" cy="115" r="108" opacity=".12"/><circle cx="200" cy="115" r="88" opacity=".22"/>
<path d="M28 130h76l13-22 17 45 13-23h15m76 0h30l16-35 19 58 13-23h56" opacity=".65"/>
<path d="M172 43h56m-46 0v55l-39 69q-9 19 12 19h90q21 0 12-19l-39-69V43"/>
<path d="M163 133q19-12 37-2t37 0l20 36q9 19-12 19h-90q-21 0-12-19z" fill="#39d9b2"/>
<path d="M191 157h18m-9-9v18" stroke="#073b48"/><circle cx="201" cy="99" r="4"/><circle cx="188" cy="115" r="2"/></svg>
<strong data-en="One application, three steps">ثلاث خطوات لبدء العمل</strong>
<span data-en="Apply · Verify your email · Complete setup after approval">قدّم الطلب · أكّد بريدك · أكمل الإعداد بعد الموافقة</span></aside>
</section>
<section id="services" class="services">
<article><small data-en="AVAILABLE">متاح</small><h3 data-en="Laboratories">المختبرات</h3><a href="/identity?lab=1" data-en="Open your workspace">الدخول إلى مساحة العمل</a></article>
<article><small data-en="COMING SOON">قريباً</small><h3 data-en="Doctors and clinics">الأطباء والعيادات</h3><span data-en="Clinic accounts and appointments">حسابات العيادات والمواعيد</span></article>
<article><small data-en="COMING SOON">قريباً</small><h3 data-en="Pharmacies">الصيدليات</h3><span data-en="Pharmacy workspace">مساحة عمل الصيدلية</span></article>
</section>
<section id="plans"><small data-en="MONTHLY CAPACITY">السعة الشهرية</small>
<h2 data-en="Choose your laboratory plan">اختر باقة مختبرك</h2>
<p data-en="Each visit booked through the patient app counts once, regardless of test count. Walk-ins are excluded. Capacity resets monthly even with annual billing.">كل زيارة محجوزة من التطبيق تُحسب مرة واحدة مهما كان عدد التحاليل. المراجعات الحضورية خارج الحصة. تتجدد السعة شهرياً حتى بالاشتراك السنوي.</p>
<div class="plans">
@foreach (($intake ? \App\Domain\Registration\PlanCatalog::all() : []) as $key => $pkg)
<article><h3 data-en="{{ $pkg['en'] }}">{{ $pkg['ar'] }}</h3>
<strong>{{ number_format($pkg['slots']) }}</strong><span data-en="app bookings per month">حجز من التطبيق شهرياً</span>
<small>{{ \App\Domain\Registration\PlanCatalog::prices($pkg,'monthly') }} / شهر</small>
@if ($intake)
<a href="/registration/laboratory?tier={{ $key }}" data-en="Choose plan">اختيار الباقة</a>
@endif
</article>
@endforeach
</div></section>
<section id="patient"><h2 data-en="LI for patients">تطبيق المريض</h2>
<p data-en="Booking from the app is coming soon. Download links will appear here once published.">الحجز من التطبيق قيد التطوير. نضيف روابط التحميل هنا عند إصدار التطبيق.</p>
@foreach (config('patient_app.stores') as $store => $link)
@if (is_string($link) && str_starts_with($link, 'https://'))
<a class="action" href="{{ $link }}" rel="noopener noreferrer">{{ $store }}</a>
@else
<span dir="ltr">{{ $store }} · <bdi data-en="Coming soon">قريباً</bdi></span>
@endif
@endforeach</section>
<section><h2 data-en="Common questions">أسئلة شائعة</h2>
<details><summary data-en="When can I sign in?">متى أقدر أسجّل الدخول؟</summary><p data-en="Confirm your email first. Once approved, open the setup message to create your password and activate your account.">أكّد بريدك أولاً. بعد موافقة الإدارة افتح رسالة الإعداد لإنشاء كلمة المرور وتفعيل حسابك.</p></details>
<details><summary data-en="Where do I find my confirmation?">وين ألقى رسالة التأكيد؟</summary><p data-en="Use the local inbox and refresh messages. Only use fictional data and an @example.test address.">من صندوق التجربة المحلي اضغط تحديث الرسائل. استخدم بيانات وهمية وبريداً ينتهي بـ ‎@example.test فقط.</p></details></section>
</main><footer class="frame" dir="ltr">LI+ SYSTEM · Local preview</footer>
<script src="/identity/portal.js"></script></body></html>
