<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Spreadsheet-safe CSV downloads, streamed row by row. */
class Csv
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM, so Excel shows names like "Zoë" correctly.
            fwrite($out, "\xEF\xBB\xBF");
            // An explicit (empty) escape character: RFC 4180 quoting, and no PHP 8.4 deprecation mid-stream.
            fputcsv($out, $headings, escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Visitors write these values: one starting like a formula (`=`, `+`, `-`, `@`, tab, CR,
     * also after leading spaces) is prefixed with an apostrophe so spreadsheet apps show it
     * as text instead of running it. A plain phone number (`+61 412 345 678`) is left alone.
     */
    public static function cell(mixed $value): string
    {
        $value = match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'Yes' : 'No',
            default => (string) $value,
        };

        if (preg_match('/^\+[\d ()-]+$/', $value)) {
            return $value;
        }

        return preg_match('/^\s*[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
