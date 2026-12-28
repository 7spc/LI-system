@php($portal = $intake ? \App\Domain\Registration\PortalPublication::current() : [])
<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#072e36"><meta name="description" content="تسجيل المختبرات وإدارة الفريق والاشتراك في LI System">
<title>LI System | بوابة المختبرات</title>
<link rel="stylesheet" href="/identity/portal.css">
@include('design39',['surface39'=>'portal'])
</head><body>
<a class="skip" href="#main" data-en="Skip to content">تخطّ إلى المحتوى</a>
<header><div class="frame top">
<a class="logo" href="#main" dir="ltr">@if(!empty($portal['logo']))<img width="43" height="43" alt="{{ $portal['mark'] ?? 'LI' }}" src="{{ $portal['logo'] }}">@else<i>{{ $portal['mark'] ?? 'LI' }}</i>@endif System</a>
<nav id="links"><a href="#services" data-en="Services">الخدمات</a><a href="#plans" data-en="Plans">الباقات</a><a href="#patient" data-en="Patient app">تطبيق المريض</a><a href="#help" data-en="Support">الدعم</a></nav>
<button id="language" type="button">English</button>
<a class="login" href="/identity?lab=1" data-en="Lab sign in">دخول المختبر</a>
<button id="menu" aria-expanded="false" aria-controls="links" aria-label="القائمة / Menu">☰</button>
</div></header>
<main id="main">
<section class="hero"><div class="frame split">
<div class="intro"><small class="eyebrow" data-en="LABORATORY PORTAL  /  LOCAL PREVIEW">بوابة المختبرات · تجربة محلية</small>
<h1>@if(!empty($portal['headline']))<span data-en="{{ $portal['english'] ?? $portal['headline'] }}">{{ $portal['headline'] }}</span>@else<span data-en="Your laboratory,">مختبرك وفريقك</span><em data-en="one shared space.">في مكان واحد.</em>@endif</h1>
@if(!empty($portal['contact']))<p dir="auto">{{ $portal['contact'] }}</p>@endif
<p data-en="Choose a plan, submit your application and invite your team after approval. Manage roles and subscriptions from your workspace.">اختَر باقتك وقدّم طلب تسجيل مختبرك. بعد الموافقة، ادعُ فريقك ونظّم صلاحيات الموظفين وتابع الاشتراك من لوحة واحدة.</p>
<div class="actions">
@if ($intake)
<a class="btn" href="/registration/laboratory" data-en="Register a laboratory">تسجيل مختبر جديد</a>
@else
<span data-en="Registration is closed">التسجيل مغلق حالياً</span>
@endif
<a class="textlink" href="#plans" data-en="Compare plans">قارن الباقات</a></div>
</div>
<div class="science" dir="ltr">
<div class="orbit"></div><div class="orbit inner"></div>
<svg id="strand" viewBox="0 0 560 500" aria-hidden="true">
<defs>
<radialGradient id="mint" cx="32%" cy="23%" r="77%"><stop stop-color="#ffffff"/><stop offset=".27" stop-color="#8ef5df"/><stop offset=".72" stop-color="#16baa7"/><stop offset="1" stop-color="#087d81"/></radialGradient>
<radialGradient id="gold" cx="32%" cy="23%" r="78%"><stop stop-color="#fffce9"/><stop offset=".34" stop-color="#f5ffd1"/><stop offset=".78" stop-color="#b6db76"/><stop offset="1" stop-color="#719b60"/></radialGradient>
<linearGradient id="bridge"><stop stop-color="#5dd7c9"/><stop offset=".53" stop-color="#edf9ec"/><stop offset="1" stop-color="#c2df93"/></linearGradient>
</defs><g id="helix" transform="translate(280 250) rotate(34)"></g></svg>
<span class="stamp">LI &nbsp; / &nbsp; LABORATORY SYSTEM</span>
<button id="motion" aria-label="إيقاف الحركة / Pause motion" aria-pressed="false">Ⅱ</button>
<div class="glass" dir="auto"><b data-en="From request to activation">من الطلب إلى التفعيل</b><div class="track"><i>1</i><u></u><i>2</i><u></u><i>3</i></div></div>
</div></div></section>
<section class="frame space reveal" id="services">
<small class="eyebrow" data-en="01   /   SERVICES">01 · الخدمات</small>
<h2 data-en="Choose your workspace">اختَر مساحة عملك</h2>
<div class="cards">
<article class="ready"><svg viewBox="0 0 48 48" aria-hidden="true"><path d="M16 5h16M20 5v14L7 38q-2 5 4 5h26q6 0 4-5L28 19V5M15 27q6-3 10 0t9 0"/><circle cx="21" cy="35" r="1.8"/></svg>
<small data-en="Available locally">متاح محلياً</small><h3 data-en="Laboratories">المختبرات</h3>
<p data-en="Manage employees, access permissions and subscriptions after activation.">أدِر الموظفين وصلاحياتهم وتابع اشتراك مختبرك بعد التفعيل.</p><a class="textlink" href="/identity?lab=1" data-en="Open workspace">الدخول إلى مساحة المختبر</a></article>
<article><svg viewBox="0 0 48 48" aria-hidden="true"><path d="M12 6H7v13a10 10 0 0 0 20 0V6h-5M17 29v3a10 10 0 0 0 20 0v-7"/><circle cx="37" cy="20" r="5"/></svg>
<small data-en="Coming soon">قريباً</small><h3 data-en="Doctors and clinics">الأطباء والعيادات</h3>
<p data-en="A planned workspace for appointments and laboratory referrals.">مساحة مخصّصة لتنظيم المواعيد ومتابعة طلبات التحاليل مع المختبرات.</p></article>
<article><svg viewBox="0 0 48 48" aria-hidden="true"><path d="M9 25 25 9a10 10 0 0 1 14 14L23 39A10 10 0 0 1 9 25ZM16 18l14 14M28 13l-5 5"/></svg>
<small data-en="Coming soon">قريباً</small><h3 data-en="Pharmacies">الصيدليات</h3>
<p data-en="A future portal for prescriptions and stock management.">بوابة قيد التطوير لإدارة الوصفات ومتابعة المخزون الدوائي.</p></article>
</div>
<div class="process"><div><b>01</b><strong data-en="Apply">قدّم الطلب</strong><p data-en="Enter owner and lab details, then choose your plan.">أدخل بيانات المالك والمختبر وحدّد الباقة والمدة.</p></div>
<div><b>02</b><strong data-en="Verify your email">أكّد بريدك</strong><p data-en="Refresh the local inbox and confirm your application to start review.">حدّث صندوق التجربة وافتح رسالة التأكيد حتى يبدأ التدقيق.</p></div>
<div><b>03</b><strong data-en="Activate your account">فعّل حسابك</strong><p data-en="After approval, set your password and link your authenticator.">بعد الموافقة، عيّن كلمة المرور واربط تطبيق المصادقة.</p></div></div>
</section>
<section id="plans" class="tint"><div class="frame space reveal">
<small class="eyebrow" data-en="02   /   SUBSCRIPTIONS">02 · الاشتراكات</small>
<div class="sectionbar"><h2 data-en="Compare laboratory plans">قارن باقات المختبر</h2>
<div class="switch"><button data-term="monthly" aria-pressed="true" data-en="Monthly">شهري</button><button data-term="yearly" aria-pressed="false" data-en="Annual">سنوي</button></div></div>
@if(!empty($portal['coupon']) && $portal['until'] >= now('Asia/Baghdad')->toDateString())
<p>رمز التسجيل <bdi>{{ $portal['coupon'] }}</bdi> لخصم إضافي {{ $portal['percent'] }}٪ حتى {{ $portal['until'] }}</p>
@endif
<p data-en="The booking allowance renews each month, including on annual plans. Walk-ins are excluded. Use the local patient app for trial bookings only.">حصة حجوزات التطبيق تتجدد شهرياً حتى مع الاشتراك السنوي، ولا تشمل المراجعين حضورياً. الحجز عبر التطبيق متاح للتجربة المحلية فقط.</p>
@if ($intake)
<div class="plans">
@foreach (\App\Domain\Registration\PlanCatalog::all() as $key=>$pkg)
<article class="offer" data-key="{{ $key }}" data-ar="{{ $pkg['ar'] }}" data-english="{{ $pkg['en'] }}" data-slots="{{ $pkg['slots'] }}" data-staff="{{ $pkg['staff'] }}" data-deputies="{{ $pkg['deputies'] }}" data-branches="{{ $pkg['branches'] }}" data-priority="{{ $pkg['priority'] }}" data-flags="{{ implode(',', $pkg['features']) }}" data-extra="{{ $pkg['extra'] ?? '' }}" data-monthly="{{ \App\Domain\Registration\PlanCatalog::prices($pkg,'monthly') }}" data-yearly="{{ \App\Domain\Registration\PlanCatalog::prices($pkg,'yearly') }}">
<h3 data-en="{{ $pkg['en'] }}">{{ $pkg['ar'] }}</h3>
<bdi class="amount">{{ number_format($pkg['slots']) }}</bdi><small data-en="app bookings / month">حجز تطبيق شهرياً</small>
<hr><div><b>{{ $pkg['staff'] }}</b> <span data-en="staff accounts">حساب موظف</span></div>
<div><b>{{ $pkg['deputies'] }}</b> <span data-en="deputies within staff">نائب ضمن الموظفين</span></div>
<strong class="price">{{ \App\Domain\Registration\PlanCatalog::prices($pkg,'monthly') }}</strong>
<a class="choose" href="/registration/laboratory?tier={{ $key }}" data-en="Choose plan">اختيار الباقة</a>
</article>
@endforeach
</div>
<details class="compare" open><summary data-en="Compare all features">مقارنة جميع المزايا</summary>
<p data-en="Staff and deputy limits apply locally. Features marked * are planned and are not yet operational.">حدود الموظفين والنواب مطبّقة في التجربة. المزايا المعلّمة بنجمة * مخطّط لها ولم تُفعّل بعد.</p>
<div class="scroll" tabindex="0" role="region" aria-label="مقارنة الباقات / Comparison"><table id="matrix"></table></div>
</details>
@else
<p data-en="Plan selection is currently closed.">اختيار الباقات مغلق حالياً.</p>
@endif
</div></section>
<section class="frame space reveal" id="patient">
<div class="phone-wrap split"><div>
<small class="eyebrow" data-en="03   /   PATIENT APP">03 · تطبيق المريض</small>
<h2 data-en="Your next visit, on your phone">زيارتك القادمة من موبايلك</h2>
<p data-en="Search, book and view issued reports in the local mobile web app. Synthetic data only.">ابحث عن مختبر واحجز موعدك وتابع تقريرك من تطبيق الويب المحلي. استخدم بيانات وهمية فقط.</p>
<div class="actions">
<a class="store" href="/patient" data-en="Open patient app">فتح تطبيق المريض ↗</a>
@foreach (['Google Play'=>($portal['android'] ?? config('patient_app.stores.Google Play')), 'App Store'=>($portal['ios'] ?? config('patient_app.stores.App Store'))] as $store => $link)
@if (is_string($link) && str_starts_with($link, 'https://'))
<a class="store" href="{{ $link }}" rel="noopener noreferrer">{{ $store }}</a>
@else
<span class="store">{{ $store }} · <bdi data-en="Coming soon">قريباً</bdi></span>
@endif
@endforeach
</div></div>
<div class="phone">
<div class="notch"></div><strong dir="ltr">LI+ <span>Patient</span></strong>
<div id="screen" aria-live="polite"></div>
<div class="tabs"><button data-page="0" aria-pressed="true" data-en="Labs">مختبرات</button><button data-page="1" aria-pressed="false" data-en="Visits">زياراتي</button><button data-page="2" aria-pressed="false" data-en="Results">نتائجي</button></div>
</div></div></section>
<section class="frame help reveal" id="help"><div>
<small class="eyebrow" data-en="04   /   HELP">04 · المساعدة</small>
<h2 data-en="Common questions">الأسئلة الشائعة</h2>
<details><summary data-en="How can I confirm my request?">شلون أؤكد الطلب؟</summary><p data-en="Open OPEN-INBOX.cmd, refresh messages and use the confirmation link for the correct request.">افتح OPEN-INBOX.cmd، حدّث الرسائل، وطابق اسم المختبر والبريد قبل الضغط على رابط التأكيد.</p></details>
<details><summary data-en="What happens if a plan changes?">إذا تغيّرت الباقة، شنو يصير بطلبي؟</summary><p data-en="Submitted applications keep their original terms. If the selected plan changes before submission, review and select it again.">الطلب المُرسل يحتفظ بشروطه. إذا تغيّرت باقتك قبل الإرسال، راجع السعر والمزايا واختَرها من جديد.</p></details>
<details><summary data-en="When can I sign in?">متى أقدر أسجّل الدخول؟</summary><p data-en="Once approved, use the setup message to create a password and activate two-factor authentication.">بعد موافقة الإدارة، افتح رسالة الإعداد لإنشاء كلمة المرور وتفعيل المصادقة الثنائية.</p></details>
<details><summary data-en="Does stopping Docker erase my data?">إطفاء Docker يمسح البيانات؟</summary><p data-en="The local Docker volume survives normal stops. Deleting that volume or resetting Docker can erase it.">تبقى بيانات هذه النسخة عند الإيقاف الاعتيادي. حذف وحدة التخزين أو إعادة ضبط Docker قد يمسحها.</p></details>
</div>
@if ($intake)
<form id="support" action="/portal/support" method="post">
@csrf
<h3 data-en="Contact support">تواصل مع الدعم</h3>
<p data-en="Messages go to the local administrator only. Do not enter real health details or credentials.">تصل الرسالة إلى إدارة المنصة المحلية فقط. لا تكتب بيانات مرضى أو كلمات مرور.</p>
<label><span data-en="Test email">البريد التجريبي</span><input type="email" name="email" dir="ltr" placeholder="lab@example.test" pattern="[^@]+@example\.test" maxlength="76" required></label>
<label><span data-en="Topic">الموضوع</span><select name="topic"><option value="registration" data-en="Registration">تسجيل المختبر</option><option value="plans" data-en="Plans">الباقات</option><option value="access" data-en="Sign in">تسجيل الدخول</option><option value="other" data-en="Other">أخرى</option></select></label>
<label><span data-en="Message">الرسالة</span><textarea name="message" rows="3" minlength="10" maxlength="800" required></textarea></label>
<button class="btn" data-en="Send message">إرسال الرسالة</button><p role="status" id="feedback"></p>
</form>
@endif
</section>
</main>
<footer><div class="frame top"><a class="logo" dir="ltr" href="#main">@if(!empty($portal['logo']))<img width="43" height="43" alt="{{ $portal['mark'] ?? 'LI' }}" src="{{ $portal['logo'] }}">@else<i>{{ $portal['mark'] ?? 'LI' }}</i>@endif System</a><button data-dialog="privacy" data-en="Privacy">الخصوصية</button><button data-dialog="terms" data-en="Terms of use">شروط الاستخدام</button><a href="#help" data-en="Support">الدعم</a></div></footer>
<dialog id="privacy"><h2 data-en="Local privacy notice">خصوصية التجربة المحلية</h2>
<p data-en="Use fictional data only. The local database holds lab and owner details, test attachments, contact messages, accounts and activity records for review and access management.">استخدم معلومات وهمية فقط. تخزّن قاعدة البيانات المحلية بيانات المختبر والمالك والمرفقات التجريبية ورسائل الدعم والحسابات وسجلات النشاط لأغراض المراجعة وإدارة الدخول.</p>
<p data-en="Authorised administrators can review applications and support messages. The database, local inbox and keys remain in the Docker volume after shutdown. Protect access to your computer and Docker. Sessions use cookies. No external mail is sent.">يستطيع المسؤول المخوّل مراجعة الطلبات ورسائل الدعم. تبقى القاعدة وصندوق التجربة والمفاتيح في وحدة Docker بعد الإطفاء. احمِ الوصول إلى الحاسبة وDocker. تُستخدم ملفات تعريف الارتباط للجلسات ولا تُرسل رسائل بريد خارجية.</p>
<p data-en="For a correction or deletion request, contact the local administrator through Support.">لطلب تصحيح البيانات أو حذفها، راسل المسؤول المحلي من قسم الدعم.</p>
<form method="dialog"><button class="btn" data-en="Close">إغلاق</button></form></dialog>
<dialog id="terms"><h2 data-en="Local terms of use">شروط استخدام التجربة</h2>
<p data-en="This local preview is for testing registration, permissions and subscriptions. Do not use real documents, patient data or clinical decisions. Keep verification links private.">هذه نسخة محلية لاختبار التسجيل والصلاحيات والاشتراكات. لا تستخدم وثائق حقيقية أو بيانات مرضى ولا تعتمدها لاتخاذ قرارات طبية. حافظ على سرية روابط التحقق.</p>
<p data-en="Submitting a request does not activate a subscription. Activation follows approval and account setup. No payment is collected. Features marked as planned are unavailable.">إرسال الطلب لا يفعّل الاشتراك. يبدأ التفعيل بعد الموافقة وإكمال إعداد الحساب. لا تُحصّل مدفوعات، والخدمات المعلّمة بأنها قيد التطوير غير متاحة حالياً.</p>
<form method="dialog"><button class="btn" data-en="Close">إغلاق</button></form></dialog>
<script src="/identity/portal.js"></script></body></html>
