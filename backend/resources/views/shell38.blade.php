@php
$org38=$dashboard38?$organization:request()->route('organization');
$base38=route('laboratory.lis-demo',['organization'=>$org38]);
$team38=route('laboratory.workspace',['organization'=>$org38]);
@endphp
@if(!$dashboard38)
@include('design39',['surface39'=>'lab'])
@include('platform-symbols')
<div id="veil38" hidden></div>
<div id="rail38" aria-label="أقسام المختبر">
<div class="brand38"><b dir="ltr">LI <i>+</i></b><span>SYSTEM</span><button type="button" id="close38" aria-label="إغلاق القائمة">×</button></div>
<div id="links38"><a href="{{ $team38 }}">الرئيسية</a></div>
<a href="{{ route('laboratory.workspace.directory') }}" title="مختبراتي"><svg><use href="#i-labs"/></svg><span>مختبراتي</span></a>
</div>
<div id="bar38">
<button type="button" id="fold38" aria-label="القائمة" aria-controls="rail38"><svg><use href="#i-menu"/></svg></button>
<b>{{ $name }}</b>
<button type="button" class="launch38" aria-label="بحث"><svg><use href="#i-search"/></svg><span>بحث سريع</span><kbd>Ctrl K</kbd></button>
<a class="bell38" href="{{ $base38 }}?hub=1" aria-label="الإشعارات"><svg><use href="#i-bell"/></svg><sup></sup></a>
<button type="button" id="theme38" aria-label="تغيير المظهر"><svg><use href="#i-moon"/></svg></button>
<a href="{{ $team38 }}#account" aria-label="حسابي"><svg><use href="#i-user"/></svg></a>
</div>
@endif
<dialog id="palette38" data-base="{{ $base38 }}" data-team="{{ $team38 }}" data-dashboard="{{ $dashboard38?'yes':'no' }}" aria-label="البحث في المختبر">
<div class="line38"><svg><use href="#i-search"/></svg><input type="search" id="input38" autocomplete="off" maxlength="80" placeholder="ابحث عن قسم أو سجل…" aria-label="بحث"><button type="button" id="exit38" aria-label="إغلاق">×</button></div>
<p id="help38" role="note" data-ui39>اكتب حرفين ثم اضغط Enter للبحث في السجلات المتاحة لك.</p>
<div id="hits38" aria-live="polite"></div>
<button type="button" id="go38" data-ui39>البحث في السجلات ↵</button>
</dialog>
