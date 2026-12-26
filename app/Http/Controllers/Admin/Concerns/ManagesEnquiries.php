<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Shared list helpers for the enquiry / lead tables: date + status filters,
 * single status change, bulk delete and bulk status change.
 */
trait ManagesEnquiries
{
    protected function applyDateAndStatusFilters(Builder $query, Request $request, string $table): void
    {
        if ($from = $request->input('from')) {
            $query->whereDate("$table.created_at", '>=', $from);
        }
        if ($to = $request->input('to')) {
            $query->whereDate("$table.created_at", '<=', $to);
        }
        if ($status = $request->input('status')) {
            $query->where("$table.status", $status);
        }
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    protected function changeStatus(string $model, $id, Request $request)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys($model::$statuses))]]);
        $model::findOrFail($id)->update(['status' => $data['status']]);

        return back()->with('success', 'Status updated to ' . $model::$statuses[$data['status']] . '.');
    }

    protected function bulkDelete(string $model, Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
        if (!$ids) {
            return back()->with('error', 'Select at least one row first.');
        }
        $count = $model::whereIn('id', $ids)->delete();

        return back()->with('success', $count . ' ' . ($count === 1 ? 'record' : 'records') . ' deleted.');
    }

    protected function bulkChangeStatus(string $model, Request $request)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys($model::$statuses))]]);
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
        if (!$ids) {
            return back()->with('error', 'Select at least one row first.');
        }
        $count = $model::whereIn('id', $ids)->update(['status' => $data['status']]);

        return back()->with('success', $count . ' marked as ' . $model::$statuses[$data['status']] . '.');
    }
}
