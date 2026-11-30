<?php

namespace App\Traits;

use App\Imports\PerRowImport;
use App\Imports\ValidatedImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Facades\Excel;

trait Importable
{
    // T358 R2: per-row import (check only or import). The result summary is returned as an array; the failed rows are saved to
    // storage/app/temp/imports/{uuid}.json (no table) and only the uuid is kept in the session (the previous file of this session is deleted).
    // Validation errors on the file are thrown as a normal 422 (JSON for AJAX).
    protected function runRowImport(Request $request, PerRowImport $import, string $sessionKey, string $headingNeedle = 'first_name'): array
    {
        $request->validate(
            ['file' => 'required|file|mimes:xlsx,xls|max:5120'],
            [
                'file.required' => 'Please select a file to import.',
                'file.mimes'    => 'Only .xlsx or .xls files are allowed.',
                'file.max'      => 'File must be smaller than 5 MB.',
            ]
        );

        set_time_limit(0); // hundreds of rows, each in its own transaction

        try {
            // heading row: 1 for the template / failed-rows file, lower down for a re-used export (school header block above)
            $import->setHeadingRow(PerRowImport::detectHeadingRow($request->file('file')->getRealPath(), $headingNeedle));
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            report($e);
            return ['fatal' => 'File could not be read. Please use the sample template and save it as .xlsx.'];
        }

        if ($import->getFatal()) {
            return ['fatal' => $import->getFatal()];
        }

        // keep the failed rows for the "Download failed rows" button
        $dir = storage_path('app/temp/imports');
        File::ensureDirectoryExists($dir);
        $old = session($sessionKey);
        if ($old && File::exists($dir . '/' . $old . '.json')) {
            File::delete($dir . '/' . $old . '.json');
        }
        $uuid = null;
        if ($import->getFailedRows()) {
            $uuid = (string) \Illuminate\Support\Str::uuid();
            File::put($dir . '/' . $uuid . '.json', json_encode($import->getFailedRows()));
        }
        session([$sessionKey => $uuid]);

        return [
            'fatal'     => null,
            'check'     => $import->isCheckOnly(),
            'checked'   => $import->getChecked(),
            'imported'  => $import->getImportedCount(),
            'failed'    => $import->getFailedCount(),
            'ok'        => $import->isCheckOnly() ? ($import->getChecked() - $import->getFailedCount()) : 0,
            'blocked'   => $import->isBlocked(), // T358 R4: all-or-nothing stopped the import, nothing saved
            'rows'      => $import->getResults(),
        ];
    }

    /** Failed rows of the last import of this session (null when there are none). */
    protected function loadFailedRows(string $sessionKey): ?array
    {
        $uuid = session($sessionKey);
        $path = $uuid ? storage_path('app/temp/imports/' . $uuid . '.json') : null;
        if (!$path || !File::exists($path)) {
            return null;
        }
        return json_decode(File::get($path), true);
    }

    protected function runImport(Request $request, ValidatedImport $import, string $label)
    {
        $request->validate(
            ['file' => 'required|file|mimes:xlsx,xls|max:5120'],
            [
                'file.required' => 'Please select a file to import.',
                'file.mimes'    => 'Only .xlsx or .xls files are allowed.',
                'file.max'      => 'File must be smaller than 5 MB.',
            ]
        );

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            report($e);
            return back()->with('import_errors', ['File could not be processed. Please use the sample template.']);
        }

        if ($import->getErrors()) {
            return back()->with('import_errors', $import->getErrors());
        }

        return back()->with('toastr-success', $import->getImportedCount() . " {$label} imported successfully.");
    }
}