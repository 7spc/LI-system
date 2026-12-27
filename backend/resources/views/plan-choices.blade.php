@php($offer = \App\Domain\Registration\PortalPublication::current())
<div class="plan-grid">
@foreach ($plans as $key=>$pkg)
<label class="choice"><input type="radio" name="tier" value="{{ $key }}" required @checked(request()->query('tier') === $key)
 data-offer="{{ $offer['revision'] }}"
 @if (!empty($offer['coupon']) && $offer['until'] >= now('Asia/Baghdad')->toDateString())
 data-coupon="{{ $offer['coupon'] }}"
 data-dealmonthly="{{ \App\Domain\Registration\PlanCatalog::prices(\App\Domain\Registration\PortalPublication::quote($pkg,$offer),'monthly') }}"
 data-dealyearly="{{ \App\Domain\Registration\PlanCatalog::prices(\App\Domain\Registration\PortalPublication::quote($pkg,$offer),'yearly') }}"
 @endif
 data-revision="{{ $pkg['revision'] }}" data-english="{{ $pkg['en'] }}" data-name="{{ $pkg['ar'] }}" data-slots="{{ $pkg['slots'] }}"
 data-monthly="{{ \App\Domain\Registration\PlanCatalog::prices($pkg,'monthly') }}"
 data-yearly="{{ \App\Domain\Registration\PlanCatalog::prices($pkg,'yearly') }}"
 data-staff="{{ $pkg['staff'] }}" data-deputies="{{ $pkg['deputies'] }}" data-branches="{{ $pkg['branches'] }}" data-priority="{{ $pkg['priority'] }}"
 data-extra="{{ $pkg['extra'] ?? '' }}" data-flags="{{ implode('، ',array_intersect_key(\App\Domain\Registration\PlanCatalog::FLAGS,array_flip($pkg['features']))) }}">
<b>{{ $pkg['ar'] }}</b>
<span data-capacity>{{ number_format($pkg['slots']) }} حجز شهرياً</span></label>
@endforeach
</div>
