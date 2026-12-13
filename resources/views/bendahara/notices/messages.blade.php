@if(session('success'))
    <div role="status" class="rounded-xl border border-green-200 bg-green-50 p-4 text-green-800">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div role="alert" dusk="notice-errors" class="rounded-xl border border-red-200 bg-red-50 p-4 text-red-800">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
