<?php

namespace App\Http\Controllers\Backend;

use App\Exports\ImportFailedRowsExport;
use App\Exports\StudentsTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\StudentsImport;
use App\Traits\Importable;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class StudentImportController extends Controller
{
    use Importable;

    // session key that holds the uuid of the last failed-rows file
    private const FAILED_KEY = 'student_import_failed';

    /**
     * T358 R2: the import now runs in a modal on the Students list. This URL (sidebar / old links) opens that modal.
     */
    public function index()
    {
        // old: return view('admin.student_import.index'); (old Bulk Import page, view file kept but no longer linked)
        return redirect()->route('students.index', ['import' => 1]);
    }

    /**
     * Download the sample Excel template (Students sheet + Instructions sheet).
     */
    public function downloadTemplate()
    {
        return Excel::download(new StudentsTemplateExport, 'students_import_template.xlsx');
    }

    /**
     * T358 R2: "Check File" (mode=check, nothing saved) or "Import" (mode=import, each valid row in its own transaction).
     * Answers JSON for the modal on the Students list.
     */
    public function store(Request $request)
    {
        // old (whole-file reject, redirect with import_errors):
        // $request->validate(['file' => 'required|file|mimes:xlsx,xls']);
        // $import = new StudentsImport();
        // Excel::import($import, $request->file('file'));
        // if (!empty($import->getErrors())) return back()->with('import_errors', $import->getErrors());
        // return redirect()->route('student_import.index')->with('toastr-success', $import->getImportedCount() . ' students imported successfully.');

        $request->validate(['mode' => 'required|in:check,import']);

        // old: new StudentsImport($request->input('mode') === 'check'); (T358 R4: + all_or_nothing checkbox)
        $import = new StudentsImport($request->input('mode') === 'check', $request->boolean('all_or_nothing'));

        return response()->json($this->runRowImport($request, $import, self::FAILED_KEY));
    }

    /**
     * Failed rows of the last Check / Import (same columns as the template + Errors), to fix and import again.
     * The file id comes from the session only, never from the URL.
     */
    public function failedRows()
    {
        $rows = $this->loadFailedRows(self::FAILED_KEY);
        if (!$rows) {
            return redirect()->route('students.index')->with('toastr-error', 'No failed rows to download.');
        }

        return Excel::download(new ImportFailedRowsExport(StudentsImport::IMPORT_COLUMNS, /* old: COLUMNS */  $rows), 'students_failed_rows.xlsx');
    }
    // End Method
}
