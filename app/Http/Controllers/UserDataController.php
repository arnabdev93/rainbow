<?php

namespace App\Http\Controllers;

use App\Models\CrmSetting;
use App\Models\UserData;
use App\Models\UserDataImport;
use App\Services\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserDataController extends Controller
{

    private const SYSTEM_COLUMNS = ['id', 'uploaded_by', 'is_duplicate_flagged', 'created_at', 'updated_at'];

    private const REQUIRED_COLUMNS = ['name', 'phone'];

    private function importColumns(): array
    {
        return array_values(array_diff(
            Schema::getColumnListing('user_data'),
            self::SYSTEM_COLUMNS
        ));
    }

    public function index(): View
    {
        $jobs = UserDataImport::with('uploader')->latest()->limit(15)->get();
        $preview = session('user_data_preview');
        $columns = $this->importColumns();

        return view('user-data.index', compact('jobs', 'preview', 'columns'));
    }

    public function downloadTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray($this->importColumns(), null, 'A1');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'my_data_import_template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();
        $storedPath = $file->store('imports/tmp');

        $rows = IOFactory::load(Storage::path($storedPath))
            ->getActiveSheet()->toArray(null, true, true, false);
        Storage::delete($storedPath);

        if (count($rows) < 2) {
            return back()->withErrors(['file' => 'The uploaded file has no data rows.']);
        }
        if (count($rows) - 1 > 5000) {
            return back()->withErrors(['file' => 'Maximum 5,000 rows allowed per import.']);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);

        $missing = array_diff(self::REQUIRED_COLUMNS, $headers);
        if ($missing) {
            return back()->withErrors(['file' => 'Missing required column(s): ' . implode(', ', $missing)]);
        }

        $allowed = $this->importColumns();
        $duplicateRule = CrmSetting::getValue('duplicate_phone_rule', 'flag');

        $validRows = [];
        $invalidRows = [];

        foreach (array_slice($rows, 1) as $index => $rawRow) {
            $rowNum = $index + 2;
            if (count(array_filter($rawRow, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $data = [];
            foreach ($headers as $i => $col) {
                if (in_array($col, $allowed, true)) {
                    $val = trim((string) ($rawRow[$i] ?? ''));
                    $data[$col] = $val === '' ? null : $val;
                }
            }

            $errors = [];
            $name = $data['name'] ?? '';
            $phone = PhoneNormalizer::normalize($data['phone'] ?? '');
            $phone = PhoneNormalizer::digitsOnly($phone);

            if ($name === '') {
                $errors[] = 'Missing name';
            }
            if ($phone === '' || strlen($phone) < 8) {
                $errors[] = 'Invalid phone number';
            }
            if ($phone !== '' && $duplicateRule === 'skip' && UserData::where('phone', $phone)->exists()) {
                $errors[] = 'Duplicate phone (skipped by rule)';
            }

            if ($errors) {
                $invalidRows[] = [
                    'row' => $rowNum,
                    'name' => $name,
                    'phone' => $data['phone'] ?? '',
                    'reason' => implode('; ', $errors),
                ];
            } else {
                $data['phone'] = $phone;
                $validRows[] = $data;
            }
        }

        session([
            'user_data_preview' => [
                'file_name' => $originalName,
                'total_rows' => count($validRows) + count($invalidRows),
                'valid_rows' => $validRows,
                'invalid_rows' => $invalidRows,
            ],
        ]);

        return redirect()->route('user-data.index')
            ->with('info', 'File validated. Review the preview below and confirm import.');
    }
    public function cancel(): RedirectResponse
    {
        session()->forget('user_data_preview');

        return redirect()->route('user-data.index')
            ->with('info', 'Import cancelled. You can upload a new file.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $preview = session('user_data_preview');
        if (! $preview) {
            return redirect()->route('user-data.index')
                ->withErrors(['file' => 'No validated import preview found.']);
        }

        $user = $request->user();
        $successCount = 0;

        foreach ($preview['valid_rows'] as $row) {
            UserData::create($row + [
                'is_duplicate_flagged' => UserData::where('phone', $row['phone'])->exists(),
                'uploaded_by' => $user->id,
            ]);
            $successCount++;
        }

        $job = UserDataImport::create([
            'file_name' => $preview['file_name'],
            'uploaded_by' => $user->id,
            'total_rows' => $preview['total_rows'],
            'success_rows' => $successCount,
            'failed_rows' => count($preview['invalid_rows']),
            'error_report' => $preview['invalid_rows'],
        ]);

        session()->forget('user_data_preview');

        return redirect()->route('user-data.index')
            ->with('success', "Imported {$successCount} rows from {$job->file_name}. Failed rows: {$job->failed_rows}.");
    }

    public function downloadErrors(UserDataImport $userDataImport): StreamedResponse
    {
        return response()->streamDownload(function () use ($userDataImport) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', 'Name', 'Phone', 'Error Reason']);
            foreach ($userDataImport->error_report ?? [] as $err) {
                fputcsv($out, [$err['row'] ?? '', $err['name'] ?? '', $err['phone'] ?? '', $err['reason'] ?? '']);
            }
            fclose($out);
        }, "my_data_import_errors_{$userDataImport->id}.csv", ['Content-Type' => 'text/csv']);
    }
}
