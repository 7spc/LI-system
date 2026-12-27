<form method="post" action="{{ $home }}" enctype="multipart/form-data" class="editor">@csrf
<input type="hidden" name="op" value="{{ $action }}"><input type="hidden" name="token" value="{{ $fresh() }}">
@if($action==='create')
@if($manager)
<label data-ui39>صلاحية ثابتة لكل الإصدارات<select name="scope" required><option data-ui39 value="private">للمدير فقط</option><option data-ui39 value="shared">المدير ومسؤول الوثائق</option></select></label>
@else
<input type="hidden" name="scope" value="shared"><p data-ui39>سيظهر الملف للمدير ومسؤولي الوثائق.</p>
@endif
@else
<input type="hidden" name="document" value="{{ $id }}"><input type="hidden" name="rev" value="{{ $doc['rev'] }}">
@endif
@if(in_array($action,['create','revise'],true))
<label data-ui39>عنوان الوثيقة<input name="title" required maxlength="120" value="{{ $doc['title']??'' }}"></label>
<label data-ui39>التصنيف<select name="category" required><option data-ui39 value="">اختر التصنيف</option>
@foreach($categories as $category)<option data-ui39 value="{{ $category }}" @selected(($doc['category']??'')===$category)>{{ $category }}</option>@endforeach
</select></label>
<label data-ui39>تاريخ الانتهاء · اختياري<input type="date" name="expiry" value="{{ $doc['expiry']??'' }}"></label>
@endif
@if(in_array($action,['create','revise','attach'],true))
<label data-ui39 class="drop">اختيار ملف أو إسقاطه هنا<input type="file" required name="file" accept=".pdf,.jpg,.jpeg,.png"><small data-ui39>PDF · PNG · JPEG / ١٫٥ ميغابايت كحد أقصى</small></label>
@endif
<label>{{ $action==='attach'?'عنوان المرفق':'وصف الحركة أو سببها' }}<input name="note" required maxlength="300"></label>
<button data-ui39>{{ $verbs[$action] }}</button>
</form>
