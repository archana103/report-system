{{-- Import from Word (shared). Reads a .docx in the browser and fills the form it sits in, for review.
     @include('admin.partials.word-import', [
         'profile'   => 'report' | 'blog' | 'blog-create' | 'blog-detail' | 'press' | 'press-create' | 'press-detail',
         'saveLabel' => text of the page's save button,
         'slugType'  => 'report' | 'blog' | 'press'   (which table the slug check looks in),
         'recordId'  => id of the record being edited (so its own slug is not reported as taken),
         'coverImage'=> image URL for Open Graph / Twitter when there is one,
         'reportSelect' => true on Add Report Detail (selects the report whose name matches),
     ])
     Field maps for each profile are at the top of public/js/admin/word-import.js. --}}
<div class="bg-gray-900/40 border border-gray-700/60 rounded-2xl p-6 mb-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h3 class="text-lg font-medium text-white">Import from Word</h3>
            <p class="text-sm text-gray-400 mt-1 max-w-3xl">Upload the Word file (.docx). The content, figures, tables, FAQs and SEO fields are filled in for you to check. Nothing is saved until you click {{ $saveLabel }}.</p>
        </div>
        <details class="text-xs text-gray-400 max-w-md">
            <summary class="cursor-pointer text-blue-400 hover:text-blue-300 select-none">How the Word file is read</summary>
            <ul class="mt-2 space-y-1 list-disc pl-4">
                <li><b class="text-gray-300">Heading 1</b> = title. Files with several items ("Blog 1: …", "Press Release 2: …") let you pick one.</li>
                <li>Lines such as <b class="text-gray-300">SEO title:</b>, <b class="text-gray-300">Meta description:</b>, <b class="text-gray-300">Focus keyword:</b>, <b class="text-gray-300">Secondary keywords:</b> and <b class="text-gray-300">URL slug:</b> under the heading are used as written; missing ones are generated.</li>
                <li>An italic line under the title = short description. A line like <i>Home / Reports / Category / Report</i> above the title = breadcrumb.</li>
                <li>The rest = page content, with figures and tables. Placeholders like [City] are flagged.</li>
                <li>A <b class="text-gray-300">Frequently Asked Questions</b> heading: bold questions ending in "?" with the answer under each.</li>
                <li>A <b class="text-gray-300">Table of Contents</b> heading is used as the table of contents; otherwise one is built from the headings.</li>
                <li>The caption under a figure ("Figure 1. …") becomes its alt text.</li>
            </ul>
        </details>
    </div>

    <label id="wiDrop" for="wiFile" class="mt-4 flex flex-col sm:flex-row items-center justify-center gap-3 border-2 border-dashed border-gray-700 hover:border-blue-500/70 rounded-xl px-6 py-6 cursor-pointer transition-colors text-center">
        <svg class="w-8 h-8 text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 13h6m-6 4h6M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z"/></svg>
        <span class="text-sm text-gray-300"><span class="text-blue-400 font-medium">Choose a Word file</span> or drop it here <span class="text-gray-500">(.docx)</span></span>
        <input type="file" id="wiFile" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" class="sr-only">
    </label>
    <p id="wiStatus" class="text-sm mt-3 text-gray-500" role="status" aria-live="polite"></p>
    <div id="wiReview"></div>
</div>

<script>
    window.WORD_IMPORT = {
        uploadUrl: @json(route('admin.report_details.upload_image')),
        profile: @json($profile),
        slugType: @json($slugType ?? 'report'),
        checkSlugUrl: @json(route('admin.word_import.check_slug')),
        csrf: @json(csrf_token()),
        siteUrl: @json(rtrim(url('/'), '/')),
        recordId: @json($recordId ?? null),
        currentSlug: @json($currentSlug ?? null),
        coverImage: @json($coverImage ?? null),
        defaultImage: @json(rtrim((string) env('AWS_URL'), '/') . '/assets/images/default-report.png'),
        reportSelect: @json($reportSelect ?? false),
        saveLabel: @json($saveLabel),
    };
</script>
<script src="{{ asset('js/vendor/mammoth.browser.min.js') }}" defer></script>
<script src="{{ asset('js/admin/word-import.js') }}?v={{ filemtime(public_path('js/admin/word-import.js')) }}" defer></script>
