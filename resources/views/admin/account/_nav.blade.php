<div>
  <div class="flex items-center gap-5 mb-6">
    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center font-semibold text-2xl text-white shadow-lg ring-2 ring-gray-700">
      {{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 1)) }}
    </div>
    <div>
      <h1 class="text-2xl font-semibold text-white tracking-tight">{{ auth()->user()->name }}</h1>
      <p class="text-sm text-gray-400">{{ auth()->user()->email }} · Member since {{ optional(auth()->user()->created_at)->format('M Y') }}</p>
    </div>
  </div>
  <div class="flex gap-1 border-b border-gray-700/60">
    @foreach([['admin/profile','Profile & Security','/admin/profile'],['admin/login-sessions','Login Sessions','/admin/login-sessions']] as [$pat,$label,$u])
      <a href="{{ url($u) }}" class="px-4 py-2.5 text-sm font-medium -mb-px border-b-2 transition-colors {{ request()->is($pat) ? 'border-indigo-400 text-white' : 'border-transparent text-gray-400 hover:text-gray-200' }}">{{ $label }}</a>
    @endforeach
  </div>
</div>

@if($errors->any())
  <div class="bg-rose-500/10 border border-rose-500/30 text-rose-400 p-4 rounded-xl text-sm">
    <p class="font-medium mb-1">Please fix the following:</p>
    <ul class="list-disc list-inside space-y-0.5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
  </div>
@endif
