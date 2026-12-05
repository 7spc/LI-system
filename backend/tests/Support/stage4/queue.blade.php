<div data-stage4-verification>
    <p>عرض اختباري لطلبات المختبرات، بدون تفعيل.</p>
    @forelse ($applications as $application)
        <article aria-label="طلب مختبر">
            <h3>{{ $application->lab_name }}</h3>
            <p>{{ $application->subdistrict }}، {{ $application->district }}، {{ $application->governorate }}</p>
            <p>{{ $application->state === 'duplicate_review' ? 'معلّق للمراجعة اليدوية' : 'بانتظار المراجعة' }}</p>
            <a href="/_verification/diyala-lab-pilot/review/{{ $application->id }}">مراجعة الطلب</a>
        </article>
    @empty
        <p>ماكو طلبات بانتظار المراجعة.</p>
    @endforelse
</div>
