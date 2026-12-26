@props(['action', 'message' => 'This action cannot be undone.', 'title' => 'Delete'])
{{-- Delete button: opens the shared confirm modal in the admin layout, then submits a DELETE form. --}}
<form method="POST" action="{{ $action }}" class="inline" data-confirm="{{ $message }}" data-confirm-title="{{ $title }}">
    @csrf
    @method('DELETE')
    <button type="submit" title="Delete" class="flex items-center justify-center w-8 h-8 rounded bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 hover:text-rose-300 transition-colors border border-rose-500/20 shadow-sm">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
    </button>
</form>
