@props(['action', 'status' => 'new', 'options'])
@php
  $tones = [
    'new' => 'bg-amber-500/10 text-amber-300 border-amber-500/30',
    'contacted' => 'bg-sky-500/10 text-sky-300 border-sky-500/30',
    'qualified' => 'bg-purple-500/10 text-purple-300 border-purple-500/30',
    'converted' => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30',
    'closed' => 'bg-gray-500/10 text-gray-300 border-gray-500/30',
  ];
  $status = $status ?: 'new';
@endphp
{{-- Inline status changer: picking an option saves immediately --}}
<form method="POST" action="{{ $action }}" class="inline">
    @csrf
    @method('PATCH')
    <select name="status" onchange="this.form.submit()" aria-label="Status"
            class="appearance-none cursor-pointer text-xs font-semibold rounded-full border pl-3 pr-3 py-1 focus:outline-none focus:ring-2 focus:ring-indigo-500/50 {{ $tones[$status] ?? $tones['new'] }}">
        @foreach($options as $key => $label)
            <option value="{{ $key }}" class="bg-gray-900 text-gray-200" {{ $status === $key ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>
</form>
