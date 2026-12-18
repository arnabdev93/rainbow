<?php

namespace App\Http\Controllers;

use App\Models\CrmSetting;
use App\Models\ImportJob;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\LeadLogService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadImportController extends Controller
{
    public function index(): View
    {
        $jobs = ImportJob::with('uploader')->where('record_type', Lead::TYPE_LEAD)->latest()->limit(15)->get();
        $preview = session('import_preview');

        return view('leads.import', compact('jobs', 'preview'));
    }

    public function downloadTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            'client_name', 'phone', 'email', 'source', 'budget',
            'preferred_location', 'property_type', 'project', 'manager_email', 'agent_email', 'status',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray([
            'Tariq Al-Maktoum', '+971509988776', 'tariq@example.com', 'Meta', '2500000',
            'Dubai Marina', 'Apartment', 'TPD Marina Residences', 'omar.manager@tpdcrm.com', 'khalid.agent@tpdcrm.com', 'NEW',
        ], null, 'A2');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'rainbow_properties_leads_import_template.xlsx', [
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

        $spreadsheet = IOFactory::load(Storage::path($storedPath));
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

        if (count($rows) < 2) {
            Storage::delete($storedPath);

            return back()->withErrors(['file' => 'The uploaded file has no data rows.']);
        }

        if (count($rows) - 1 > 5000) {
            Storage::delete($storedPath);

            return back()->withErrors(['file' => 'Maximum 5,000 rows allowed per import.']);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $sourcesByName = LeadSource::all()->keyBy(fn ($s) => strtolower($s->name));
        $statusesByName = LeadStatus::active()->get()->keyBy(fn ($s) => strtolower($s->name));
        $projectsByName = Project::all()->keyBy(fn ($p) => strtolower($p->name));
        $managersByEmail = User::managers()->get()->keyBy(fn ($u) => strtolower($u->email));
        $agentsByEmail = User::agents()->active()->get()->keyBy(fn ($u) => strtolower($u->email));
        $duplicateRule = CrmSetting::getValue('duplicate_phone_rule', 'flag');

        $validRows = [];
        $invalidRows = [];

        foreach (array_slice($rows, 1) as $index => $rawRow) {
            $rowNum = $index + 2;
            if (count(array_filter($rawRow, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $i => $col) {
                $assoc[$col] = trim((string) ($rawRow[$i] ?? ''));
            }

            $errors = [];
            $clientName = $assoc['client_name'] ?? '';
            $phone = PhoneNormalizer::normalize($assoc['phone'] ?? '');
            $sourceKey = strtolower($assoc['source'] ?? '');
            $statusKey = strtolower($assoc['status'] ?? 'new');

            if ($clientName === '') {
                $errors[] = 'Missing client_name';
            }
            if ($phone === '' || strlen(PhoneNormalizer::digitsOnly($phone)) < 8) {
                $errors[] = 'Invalid phone number';
            }
            if ($sourceKey === '' || ! isset($sourcesByName[$sourceKey])) {
                $errors[] = 'Invalid or unknown source';
            }
            if ($statusKey !== '' && ! isset($statusesByName[$statusKey])) {
                $errors[] = 'Invalid status';
            }

            $managerEmail = strtolower($assoc['manager_email'] ?? '');
            $agentEmail = strtolower($assoc['agent_email'] ?? '');
            $manager = $managerEmail ? ($managersByEmail[$managerEmail] ?? null) : null;
            $agent = $agentEmail ? ($agentsByEmail[$agentEmail] ?? null) : null;

            if ($managerEmail !== '' && ! $manager) {
                $errors[] = 'Manager email not found';
            }
            if ($agentEmail !== '' && ! $agent) {
                $errors[] = 'Active agent email not found';
            }

            if ($phone !== '' && Lead::leadsOnly()->where('phone', $phone)->exists() && $duplicateRule === 'skip') {
                $errors[] = 'Duplicate phone (skipped by rule)';
            }

            if (! empty($errors)) {
                $invalidRows[] = [
                    'row' => $rowNum,
                    'client_name' => $clientName,
                    'phone' => $assoc['phone'] ?? '',
                    'reason' => implode('; ', $errors),
                ];
            } else {
                $validRows[] = [
                    'row' => $rowNum,
                    'client_name' => $clientName,
                    'phone' => $phone,
                    'email' => $assoc['email'] ?: null,
                    'lead_source_id' => $sourcesByName[$sourceKey]->id,
                    'source_name' => $sourcesByName[$sourceKey]->name,
                    'budget' => is_numeric($assoc['budget'] ?? '') ? (float) $assoc['budget'] : null,
                    'budget_text' => ($assoc['budget'] ?? '') !== '' && ! is_numeric($assoc['budget']) ? $assoc['budget'] : null,
                    'preferred_location' => $assoc['preferred_location'] ?: null,
                    'property_type' => $assoc['property_type'] ?: null,
                    'project_id' => isset($projectsByName[strtolower($assoc['project'] ?? '')]) ? $projectsByName[strtolower($assoc['project'])]->id : null,
                    'manager_id' => $request->user()->isManager() ? $request->user()->id : ($agent?->manager_id ?? $manager?->id),
                    'agent_id' => $agent?->id,
                    'lead_status_id' => ($statusesByName[$statusKey] ?? LeadStatus::defaultStatus())->id,
                ];
            }
        }

        Storage::delete($storedPath);

        session([
            'import_preview' => [
                'file_name' => $originalName,
                'total_rows' => count($validRows) + count($invalidRows),
                'valid_rows' => $validRows,
                'invalid_rows' => $invalidRows,
            ],
        ]);

        return redirect()->route('leads.import.index')->with('info', 'File validated. Review the preview below and confirm import.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $preview = session('import_preview');
        if (! $preview) {
            return redirect()->route('leads.import.index')->withErrors(['file' => 'No validated import preview found.']);
        }

        $user = $request->user();
        $successCount = 0;

        // Create the job first so every imported lead can point back to it (leads.import_job_id)
        $job = ImportJob::create([
            'file_name' => $preview['file_name'],
            'record_type' => Lead::TYPE_LEAD,
            'uploaded_by' => $user->id,
            'total_rows' => $preview['total_rows'],
            'success_rows' => 0,
            'failed_rows' => count($preview['invalid_rows']),
            'error_report' => $preview['invalid_rows'],
        ]);

        foreach ($preview['valid_rows'] as $row) {
            $isDuplicate = Lead::leadsOnly()->where('phone', $row['phone'])->exists();

            $lead = Lead::create([
                'lead_code' => Lead::generateCode(),
                'client_name' => $row['client_name'],
                'phone' => $row['phone'],
                'email' => $row['email'],
                'lead_source_id' => $row['lead_source_id'],
                'source_name' => $row['source_name'],
                'budget' => $row['budget'],
                'budget_text' => $row['budget_text'],
                'preferred_location' => $row['preferred_location'],
                'property_type' => $row['property_type'],
                'project_id' => $row['project_id'],
                'manager_id' => $row['manager_id'],
                'agent_id' => $row['agent_id'],
                'lead_status_id' => $row['lead_status_id'],
                'assigned_at' => $row['agent_id'] ? now() : null,
                'is_duplicate_flagged' => $isDuplicate,
                'created_by' => $user->id,
                'record_type' => Lead::TYPE_LEAD,
                'import_job_id' => $job->id,
            ]);

            LeadLogService::record(
                lead: $lead,
                actionType: 'bulk_imported',
                oldValue: null,
                newValue: $lead->status?->name ?? 'NEW',
                note: "Created via bulk import ({$preview['file_name']})",
                actor: $user,
                alsoAudit: false
            );

            $successCount++;
        }

        $job->update(['success_rows' => $successCount]);

        session()->forget('import_preview');

        return redirect()->route('leads.import.index')
            ->with('success', "Imported {$successCount} leads from {$job->file_name}. Failed rows: {$job->failed_rows}.");
    }

    public function downloadErrors(ImportJob $importJob): StreamedResponse
    {
        return response()->streamDownload(function () use ($importJob) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', 'Client Name', 'Phone', 'Error Reason']);
            foreach ($importJob->error_report ?? [] as $err) {
                fputcsv($out, [$err['row'] ?? '', $err['client_name'] ?? '', $err['phone'] ?? '', $err['reason'] ?? '']);
            }
            fclose($out);
        }, "import_errors_{$importJob->id}.csv", ['Content-Type' => 'text/csv']);
    }
}
