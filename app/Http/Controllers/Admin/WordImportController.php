<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\PressRelease;
use App\Models\ReportDetail;
use Illuminate\Http\Request;

/** Helpers for the Word import panel on report, blog and press release admin pages. */
class WordImportController extends Controller
{
    /** Is this slug free? type = report | blog | press; id = the record being edited. The forms still validate on save. */
    public function checkSlug(Request $request)
    {
        $slug = trim((string) $request->query('slug', ''));
        [$model, $column, $label] = match ($request->query('type')) {
            'blog' => [Blog::class, 'url', fn ($r) => $r->title],
            'press' => [PressRelease::class, 'url', fn ($r) => $r->title],
            default => [ReportDetail::class, 'slug_url', fn ($r) => $r->title ?: optional($r->reportList)->name],
        };

        $taken = $slug === '' ? null : $model::where($column, $slug)
            ->when($request->filled('id'), fn ($q) => $q->where('id', '!=', (int) $request->query('id')))
            ->first();

        return response()->json([
            'available' => !$taken,
            'id' => $taken?->id,
            'title' => $taken ? $label($taken) : null,
        ]);
    }
}
