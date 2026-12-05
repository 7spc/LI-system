<div data-stage4-verification>
    <p>عرض اختباري لطلبات المختبرات، بدون تفعيل.</p>
    @forelse ($applications as $application)
        <article aria-label="طلب مختبر" data-stage4-ref="{{ $application->id }}">
            <h3>{{ $application->lab_name }}</h3>
            <p>{{ $application->subdistrict }}، {{ $application->district }}، {{ $application->governorate }}</p>
            <p>{{ $application->state === 'duplicate_review' ? 'معلّق للمراجعة اليدوية' : 'بانتظار المراجعة' }}</p>
            @if ($stage4PilotReadOnly ?? false)
                <p>رقم الطلب: <bdi>{{ $application->id }}</bdi></p>
            @else
                <a href="/_verification/diyala-lab-pilot/review/{{ $application->id }}">مراجعة الطلب</a>
            @endif
        </article>
    @empty
        <p>ماكو طلبات بانتظار المراجعة.</p>
    @endforelse
    @if (isset($stage4PilotNextPage))
        <a href="/platform/dashboard?queue_after={{ rawurlencode($stage4PilotNextPage) }}#approvals">الصفحة التالية</a>
    @endif
</div>
