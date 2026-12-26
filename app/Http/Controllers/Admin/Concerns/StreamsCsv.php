<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait StreamsCsv
{
    /**
     * Stream every row of $query as a CSV download.
     *
     * @param array<string,callable|string> $columns header => attribute name or fn($row)
     */
    protected function streamCsv(string $name, Builder $query, array $columns): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads accents correctly
            fputcsv($out, array_keys($columns));
            $query->orderBy($query->getModel()->getQualifiedKeyName())->chunk(500, function ($rows) use ($out, $columns) {
                foreach ($rows as $row) {
                    fputcsv($out, array_map(function ($c) use ($row) {
                        $v = is_callable($c) ? $c($row) : data_get($row, $c);
                        $v = (string) ($v ?? '');
                        // neutralise spreadsheet formula injection
                        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
                    }, $columns));
                }
            });
            fclose($out);
        }, $name . '-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
