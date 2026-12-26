@props(['delete', 'status' => null, 'statuses' => null, 'noun' => 'records'])
{{-- Appears when rows are ticked. Checkboxes use class "bulk-check" and form="bulkForm". --}}
<form id="bulkForm" method="POST" action="{{ $delete }}" class="hidden mb-3 relative z-10 items-center gap-3 rounded-xl border border-indigo-500/30 bg-indigo-500/10 px-4 py-2.5" data-bulk-bar>
    @csrf
    <span class="text-sm text-indigo-200"><strong data-bulk-count>0</strong> selected</span>
    @if($status && $statuses)
        <div class="flex items-center gap-2 ml-4">
            <select name="status" class="bg-gray-900/70 border border-gray-700 text-white text-sm rounded-lg px-3 py-1.5 focus:outline-none">
                @foreach($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
            <button type="submit" formaction="{{ $status }}" data-bulk-status class="px-3 py-1.5 text-sm rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white transition-colors">Set status</button>
        </div>
    @endif
    <button type="button" data-bulk-delete data-noun="{{ $noun }}" class="ml-auto px-3 py-1.5 text-sm rounded-lg bg-rose-600 hover:bg-rose-500 text-white transition-colors">Delete selected</button>
    <button type="button" data-bulk-clear class="px-3 py-1.5 text-sm rounded-lg border border-gray-600 text-gray-300 hover:border-gray-500 transition-colors">Clear</button>
</form>
<script>
(function () {
    const bar = document.getElementById('bulkForm');
    if (!bar) return;
    const checks = () => [...document.querySelectorAll('.bulk-check')];
    const getAll = () => document.querySelector('.bulk-all');
    function sync() {
        const sel = checks().filter(c => c.checked).length;
        bar.classList.toggle('hidden', sel === 0); bar.classList.toggle('flex', sel > 0);
        bar.querySelector('[data-bulk-count]').textContent = sel;
        const all = getAll();
        if (all) { all.checked = sel > 0 && sel === checks().length; all.indeterminate = sel > 0 && sel < checks().length; }
    }
    document.addEventListener('change', e => {
        if (e.target.classList && e.target.classList.contains('bulk-check')) sync();
        if (e.target.classList && e.target.classList.contains('bulk-all')) { checks().forEach(c => c.checked = e.target.checked); sync(); }
    });
    bar.querySelector('[data-bulk-clear]').addEventListener('click', () => { checks().forEach(c => c.checked = false); sync(); });
    bar.querySelector('[data-bulk-delete]').addEventListener('click', function () {
        const n = checks().filter(c => c.checked).length;
        bar.action = @json($delete);
        bar.dataset.confirm = 'Delete ' + n + ' selected ' + (n === 1 ? this.dataset.noun.replace(/s$/, '') : this.dataset.noun) + '? This cannot be undone.';
        bar.dataset.confirmTitle = 'Delete selected';
        bar.dataset.confirmLabel = 'Delete';
        delete bar.dataset.confirmed;
        bar.requestSubmit();
    });
    const st = bar.querySelector('[data-bulk-status]');
    if (st) st.addEventListener('click', () => { delete bar.dataset.confirm; });
})();
</script>
