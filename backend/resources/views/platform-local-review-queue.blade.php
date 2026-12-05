<div data-stage4-local>
    <p>قائمة محلية تجريبية للقراءة فقط. ما بيها طلبات حقيقية.</p>
    @forelse ($stage4LocalRows as $application)
        <article aria-label="طلب مختبر" data-stage4-ref="{{ $application->id }}">
            <h3>{{ $application->lab_name }}</h3>
            <p>رقم الطلب: <bdi>{{ $application->id }}</bdi></p>
            <p>{{ $stage4LocalPlace->subdistrict }}، {{ $stage4LocalPlace->district }}، {{ $stage4LocalPlace->governorate }}</p>
            <p>{{ $application->state === 'approved_pending_setup' ? 'مقبول بانتظار التفعيل' : 'بانتظار المراجعة' }}</p>
            @if ($application->id === \App\Domain\Registration\LocalPlanChoice::CASE_ID && \App\Domain\Registration\LocalPlanChoice::available(request()))
            <a href="/platform/dashboard/local-review/{{ $application->id }}">{{ $application->state === 'approved_pending_setup' ? 'عرض القرار' : 'اختيار الباقة والمدة' }}</a>
            @endif
        </article>
    @empty
        <p>ماكو طلبات بانتظار المراجعة.</p>
    @endforelse
    @if (isset($stage4LocalNext))
        <form method="post" action="/platform/dashboard/registration-page">
            @csrf
            <input type="hidden" name="queue_after" value="{{ $stage4LocalNext }}">
            <button class="btn btn-outline-secondary" type="submit">الصفحة التالية</button>
        </form>
    @endif
</div>
