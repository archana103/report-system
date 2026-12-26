@props(['href'])
<a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 bg-gradient-to-r from-teal-500 to-emerald-600 hover:from-teal-400 hover:to-emerald-500 text-white text-sm font-medium py-2.5 px-5 rounded-xl shadow-lg transition-all whitespace-nowrap']) }}>
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
    {{ $slot }}
</a>
