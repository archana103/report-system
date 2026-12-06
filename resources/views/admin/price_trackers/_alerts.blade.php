@if(session('error'))
    <div class="bg-rose-500/10 border border-rose-500/30 text-rose-400 p-4 rounded-xl text-sm">{{ session('error') }}</div>
@endif
@if(session('warnings'))
    <div class="bg-amber-500/10 border border-amber-500/30 text-amber-300 p-4 rounded-xl text-sm space-y-1">
        <p class="font-semibold">Saved, but please check:</p>
        @foreach(session('warnings') as $w)<p>{{ $w }}</p>@endforeach
    </div>
@endif
@if($errors->any())
    <div class="bg-rose-500/10 border border-rose-500/30 text-rose-400 p-4 rounded-xl text-sm space-y-1">
        <p class="font-semibold">Nothing was saved. Please fix the following:</p>
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
@endif
