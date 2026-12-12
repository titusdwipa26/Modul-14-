<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RealRashid\SweetAlert\Facades\Alert;
use App\Exports\EmployeesExport;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;


class EmployeeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
{
    $pageTitle = 'Employee List';

    return view('employee.index', compact('pageTitle'));
}

public function getData(Request $request)
{
    $employees = Employee::with('position');

    if ($request->ajax()) {
        return datatables()->of($employees)
            ->addIndexColumn()
            ->addColumn('actions', function($employee) {
                return view('employee.actions', compact('employee'));
            })
            ->toJson();
    }
}


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $pageTitle = 'Create Employee';

        // ELOQUENT
        $positions = Position::all();

        return view('employee.create', compact('pageTitle', 'positions'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $messages = [
            'required' => ':Attribute harus diisi.',
            'email' => 'Isi :attribute dengan format yang benar',
            'numeric' => 'Isi :attribute dengan angka',
            'mimes' => 'File :attribute harus berformat PDF',
            'max' => 'Ukuran file :attribute maksimal 2 MB',
        ];

        $validator = Validator::make($request->all(), [
            'firstName' => 'required',
            'lastName' => 'required',
            'email' => 'required|email',
            'age' => 'required|numeric',
            'cv' => 'nullable|file|mimes:pdf|max:2048',
        ], $messages);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // Get File
        $file = $request->file('cv');

        if ($file != null) {
            $originalFilename = $file->getClientOriginalName();
            $encryptedFilename = $file->hashName();

            // Store File di disk local: storage/app/private/files
            $file->store('files');
        }

        // ELOQUENT
        $employee = New Employee;
        $employee->firstname = $request->firstName;
        $employee->lastname = $request->lastName;
        $employee->email = $request->email;
        $employee->age = $request->age;
        $employee->position_id = $request->position;

        if ($file != null) {
            $employee->original_filename = $originalFilename;
            $employee->encrypted_filename = $encryptedFilename;
        }

        $employee->save();
        
        Alert::success('Added Successfully', 'Employee Data Added Successfully.');

        return redirect()->route('employees.index');
    }


    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $pageTitle = 'Employee Detail';

        // ELOQUENT
        $employee = Employee::find($id);

        return view('employee.show', compact('pageTitle', 'employee'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $pageTitle = 'Edit Employee';

        // QUERY BUILDER
        $positions = DB::table('positions')->get();
        $employee = DB::table('employees')
            ->where('id', $id)
            ->first();

        return view('employee.edit', compact('pageTitle', 'positions', 'employee'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $messages = [
            'required' => ':Attribute harus diisi.',
            'email' => 'Isi :attribute dengan format yang benar',
            'numeric' => 'Isi :attribute dengan angka',
            'mimes' => 'File :attribute harus berformat PDF',
            'max' => 'Ukuran file :attribute maksimal 2 MB',
            
        ];

        $validator = Validator::make($request->all(), [
            'firstName' => 'required',
            'lastName' => 'required',
            'email' => 'required|email',
            'age' => 'required|numeric',
            'cv' => 'nullable|file|mimes:pdf|max:2048',
        ], $messages);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // 
        // Ambil data karyawan lama untuk mengecek file CV sebelumnya
        $employee = DB::table('employees')->where('id', $id)->first();

        $updateData = [
            'firstname' => $request->firstName,
            'lastname' => $request->lastName,
            'email' => $request->email,
            'age' => $request->age,
            'position_id' => $request->position,
        ];

        // Cek apakah ada file CV baru yang diunggah
        $file = $request->file('cv');

        if ($file != null) {
            // Hapus file CV lama dari storage jika ada
            if ($employee->encrypted_filename) {
                Storage::delete('files/' . $employee->encrypted_filename);
            }

            // Simpan file CV baru
            $originalFilename = $file->getClientOriginalName();
            $encryptedFilename = $file->hashName();

            $file->store('files');

            $updateData['original_filename'] = $originalFilename;
            $updateData['encrypted_filename'] = $encryptedFilename;
        }

        // UPDATE QUERY BUILDER
        DB::table('employees')
            ->where('id', $id)
            ->update($updateData);

        $employee->save();
        
        Alert::success('Updated Successfully', 'Employee Data Updated Successfully.');

        return redirect()->route('employees.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        // Ambil data karyawan sebelum dihapus untuk menghapus file CV-nya
        $employee = DB::table('employees')->where('id', $id)->first();

        if ($employee && $employee->encrypted_filename) {
            Storage::delete('files/' . $employee->encrypted_filename);
        }

        // QUERY BUILDER
        DB::table('employees')
            ->where('id', $id)
            ->delete();

       

        //Alert::success('Deleted Successfully', 'Employee Data Deleted Successfully.');
        Alert::toast('Employee deleted', 'success');
        return redirect()->route('employees.index');
    }

      

    public function downloadFile($employeeId)
    {
        $employee = Employee::findOrFail($employeeId);

        if ($employee->encrypted_filename == null) {
            abort(404);
        }

        $encryptedFilename = 'files/'.$employee->encrypted_filename;
        $downloadFilename = Str::lower($employee->firstname.'_'.$employee->lastname.'_cv.pdf');

        if (Storage::exists($encryptedFilename)) {
            return Storage::download($encryptedFilename, $downloadFilename);
        }

        abort(404);
    }

    public function exportExcel()
    {
    return Excel::download(new EmployeesExport, 'employees.xlsx');
    }

    public function exportPdf()
{
    $employees = Employee::all();
    $pdf = Pdf::loadView('employee.export_pdf', compact('employees'));
    return $pdf->stream('employees.pdf');
}


}   