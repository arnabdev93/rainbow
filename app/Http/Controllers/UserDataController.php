<?php

namespace App\Http\Controllers;

use App\Models\CrmSetting;
use App\Models\ImportJob;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\User;
use App\Services\LeadLogService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "My Data" = third-party records imported from the web CRM.
 * They are stored in the leads table with record_type = 'my_data' and tracked by an ImportJob
 * (import_jobs.record_type = 'my_data', leads.import_job_id), so they get status updates,
 * follow-ups, site visits, notes and documents exactly like a lead, but never show in My Leads.
 */
class UserDataController extends Controller
{
    public const SOURCE_NAME = 'Third-Party';

    // manager_email / agent_email are optional: records can be imported unassigned and assigned later
    private const COLUMNS = ['name', 'phone', 'email', 'manager_email', 'agent_email'];

    private const REQUIRED_COLUMNS = ['name', 'phone'];

    public function index(): View
    {
        $jobs = ImportJob::with('uploader')
            ->where('record_type', Lead::TYPE_MY_DATA)
            ->latest()->limit(15)->get();
        $preview = session('user_data_preview');
        $columns = self::COLUMNS;

        return view('user-data.index', compact('jobs', 'preview', 'columns'));
    }

    public function downloadTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(self::COLUMNS, null, 'A1');
        $sheet->fromArray([
            'Tariq Al-Maktoum', '+971509988776', 'tariq@example.com', '', '',
        ], null, 'A2');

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

        $user = $request->user();
        $managersByEmail = User::managers()->get()->keyBy(fn ($u) => strtolower($u->email));
        $agentsByEmail = User::agents()->active()->get()->keyBy(fn ($u) => strtolower($u->email));

        // Same CRM setting as leads: skip / block => ignore duplicates, anything else => import and flag
        $duplicateRule = CrmSetting::getValue('duplicate_phone_rule', 'flag');
        $skipDuplicates = in_array($duplicateRule, ['skip', 'block'], true);
        $seenPhones = [];

        $validRows = [];
        $invalidRows = [];

        foreach (array_slice($rows, 1) as $index => $rawRow) {
            $rowNum = $index + 2;
            if (count(array_filter($rawRow, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $data = [];
            foreach ($headers as $i => $col) {
                if (in_array($col, self::COLUMNS, true)) {
                    $data[$col] = trim((string) ($rawRow[$i] ?? ''));
                }
            }

            $errors = [];
            $name = $data['name'] ?? '';
            // Same format as leads.phone (+971...), so duplicate checks match across record types
            $phone = PhoneNormalizer::normalize($data['phone'] ?? '');

            if ($name === '') {
                $errors[] = 'Missing name';
            }
            if ($phone === '' || strlen(PhoneNormalizer::digitsOnly($phone)) < 8) {
                $errors[] = 'Invalid phone number';
            } elseif ($skipDuplicates) {
                // A My Data record is ignored if the phone already exists as a lead OR as My Data
                if (isset($seenPhones[$phone]) || Lead::where('phone', $phone)->exists()) {
                    $errors[] = 'Duplicate phone (skipped by rule)';
                }
            }

            $managerEmail = strtolower($data['manager_email'] ?? '');
            $agentEmail = strtolower($data['agent_email'] ?? '');
            $manager = $managerEmail !== '' ? ($managersByEmail[$managerEmail] ?? null) : null;
            $agent = $agentEmail !== '' ? ($agentsByEmail[$agentEmail] ?? null) : null;

            if ($managerEmail !== '' && ! $manager) {
                $errors[] = 'Manager email not found';
            }
            if ($agentEmail !== '' && ! $agent) {
                $errors[] = 'Active agent email not found';
            }
            if ($agent && $user->isManager() && (int) $agent->manager_id !== (int) $user->id) {
                $errors[] = 'Agent is not in your team';
            }

            if ($errors) {
                $invalidRows[] = [
                    'row' => $rowNum,
                    'name' => $name,
                    'phone' => $data['phone'] ?? '',
                    'reason' => implode('; ', $errors),
                ];

                continue;
            }

            $seenPhones[$phone] = true;

            $validRows[] = [
                'row' => $rowNum,
                'client_name' => $name,
                'phone' => $phone,
                'email' => ($data['email'] ?? '') !== '' ? $data['email'] : null,
                'manager_id' => $user->isManager() ? $user->id : ($agent?->manager_id ?? $manager?->id),
                'agent_id' => $agent?->id,
            ];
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
        $source = LeadSource::firstOrCreate(
            ['name' => self::SOURCE_NAME],
            ['sort_order' => 99, 'is_active' => true, 'auto_assign_enabled' => false]
        );
        $status = LeadStatus::defaultStatus();

        $successCount = 0;

        $job = DB::transaction(function () use ($preview, $user, $source, $status, &$successCount) {
            $job = ImportJob::create([
                'file_name' => $preview['file_name'],
                'record_type' => Lead::TYPE_MY_DATA,
                'uploaded_by' => $user->id,
                'total_rows' => $preview['total_rows'],
                'success_rows' => 0,
                'failed_rows' => count($preview['invalid_rows']),
                'error_report' => $preview['invalid_rows'],
            ]);

            foreach ($preview['valid_rows'] as $row) {
                $lead = Lead::create([
                    'lead_code' => Lead::generateCode(),
                    'record_type' => Lead::TYPE_MY_DATA,
                    'import_job_id' => $job->id,
                    'client_name' => $row['client_name'],
                    'phone' => $row['phone'],
                    'email' => $row['email'],
                    'lead_source_id' => $source->id,
                    'source_name' => $source->name,
                    'manager_id' => $row['manager_id'],
                    'agent_id' => $row['agent_id'],
                    'lead_status_id' => $status->id,
                    'assigned_at' => $row['agent_id'] ? now() : null,
                    // Only matters when the CRM duplicate rule is "flag": phone already exists as a lead or My Data
                    'is_duplicate_flagged' => Lead::where('phone', $row['phone'])->exists(),
                    'created_by' => $user->id,
                ]);

                LeadLogService::record(
                    lead: $lead,
                    actionType: 'my_data_imported',
                    oldValue: null,
                    newValue: $status->name,
                    note: "Created via My Data import ({$preview['file_name']})",
                    actor: $user,
                    alsoAudit: false
                );

                $successCount++;
            }

            $job->update(['success_rows' => $successCount]);

            return $job;
        });

        session()->forget('user_data_preview');

        return redirect()->route('user-data.index')
            ->with('success', "Imported {$successCount} rows from {$job->file_name}. Failed rows: {$job->failed_rows}.");
    }

    public function downloadErrors(ImportJob $importJob): StreamedResponse
    {
        abort_unless($importJob->record_type === Lead::TYPE_MY_DATA, 404);

        return response()->streamDownload(function () use ($importJob) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', 'Name', 'Phone', 'Error Reason']);
            foreach ($importJob->error_report ?? [] as $err) {
                fputcsv($out, [$err['row'] ?? '', $err['name'] ?? '', $err['phone'] ?? '', $err['reason'] ?? '']);
            }
            fclose($out);
        }, "my_data_import_errors_{$importJob->id}.csv", ['Content-Type' => 'text/csv']);
    }
}
