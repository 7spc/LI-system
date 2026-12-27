<div class="part29">
@foreach(['label'=>['المؤشر',70],'unit'=>['الوحدة',40],'range'=>['المجال المرجعي',100]] as $key29=>$caption29)
<label>{{ $caption29[0] }}<input dir="auto" name="panel[{{ $pos }}][{{ $key29 }}]" maxlength="{{ $caption29[1] }}" value="{{ $part29[$key29]??'' }}" @required($key29==='label')></label>
@endforeach
<button type="button" data-up aria-label="تحريك للأعلى">↑</button>
<button type="button" data-down aria-label="تحريك للأسفل">↓</button>
<button data-ui39 type="button" data-delete>حذف</button>
</div>
