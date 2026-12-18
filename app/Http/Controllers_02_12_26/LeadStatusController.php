<?php

namespace App\Http\Controllers;

use App\Models\LeadStatus;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeadStatusController extends Controller
{
    public function index(): View
    {
        $statuses = LeadStatus::ordered()->withCount('leads')->get();

        return view('settings.statuses', compact('statuses'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:50', 'unique:lead_statuses,name'],
            'type' => ['required', Rule::in([LeadStatus::TYPE_OPEN, LeadStatus::TYPE_WON, LeadStatus::TYPE_LOST])],
            'color' => ['required', 'string', 'max:30'],
            'dashboard_card' => ['nullable', Rule::in(array_keys(LeadStatus::DASHBOARD_CARDS))],
            'capi_event' => ['nullable', Rule::in(array_keys(LeadStatus::CAPI_EVENTS))],
            'description' => ['nullable', 'string', 'max:200'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $code = strtoupper(Str::slug($validated['name'], '_'));
        $baseCode = $code;
        $i = 1;
        while (LeadStatus::where('code', $code)->exists()) {
            $code = "{$baseCode}_{$i}";
            $i++;
        }

        $isDefault = $request->boolean('is_default');
        if ($isDefault) {
            LeadStatus::where('is_default', true)->update(['is_default' => false]);
        }

        $status = LeadStatus::create([
            'code' => $code,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'color' => $validated['color'],
            'dashboard_card' => $validated['dashboard_card'] ?: null,
            'capi_event' => $validated['capi_event'] ?: null,
            'sort_order' => (int) LeadStatus::max('sort_order') + 1,
            'description' => $validated['description'] ?? null,
            'is_default' => $isDefault,
            'is_system' => false,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        AuditService::record('LeadStatus', $status->id, $status->name, 'created', null, $status->only(['name', 'type', 'color', 'dashboard_card', 'capi_event', 'is_default']));

        return back()->with('success', "Lead status '{$status->name}' created.");
    }

    public function update(Request $request, LeadStatus $leadStatus): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:50', Rule::unique('lead_statuses', 'name')->ignore($leadStatus->id)],
            'type' => ['required', Rule::in([LeadStatus::TYPE_OPEN, LeadStatus::TYPE_WON, LeadStatus::TYPE_LOST])],
            'color' => ['required', 'string', 'max:30'],
            'dashboard_card' => ['nullable', Rule::in(array_keys(LeadStatus::DASHBOARD_CARDS))],
            'capi_event' => ['nullable', Rule::in(array_keys(LeadStatus::CAPI_EVENTS))],
            'description' => ['nullable', 'string', 'max:200'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $old = $leadStatus->only(['name', 'type', 'color', 'dashboard_card', 'capi_event', 'is_default']);

        // CFG-FR-15: System statuses cannot have their type changed
        $newType = $leadStatus->is_system ? $leadStatus->type : $validated['type'];

        $isDefault = $request->boolean('is_default');
        if ($isDefault && ! $leadStatus->is_default) {
            LeadStatus::where('is_default', true)->update(['is_default' => false]);
        }

        $leadStatus->update([
            'name' => $validated['name'],
            'type' => $newType,
            'color' => $validated['color'],
            'dashboard_card' => $validated['dashboard_card'] ?: null,
            'capi_event' => $validated['capi_event'] ?: null,
            'description' => $validated['description'] ?? null,
            'is_default' => $isDefault ?: $leadStatus->is_default,
        ]);

        AuditService::record('LeadStatus', $leadStatus->id, $leadStatus->name, 'updated', $old, $leadStatus->only(['name', 'type', 'color', 'dashboard_card', 'capi_event', 'is_default']));

        return back()->with('success', "Lead status '{$leadStatus->name}' updated.");
    }

    public function toggleActive(LeadStatus $leadStatus): RedirectResponse
    {
        if ($leadStatus->is_system) {
            return back()->withErrors(['status' => "System status '{$leadStatus->name}' cannot be deactivated."]);
        }

        if ($leadStatus->is_default && $leadStatus->is_active) {
            return back()->withErrors(['status' => 'Cannot deactivate the default status. Set another default first.']);
        }

        $old = $leadStatus->is_active;
        $leadStatus->update(['is_active' => ! $old]);

        AuditService::record('LeadStatus', $leadStatus->id, $leadStatus->name, $leadStatus->is_active ? 'activated' : 'deactivated', ['is_active' => $old], ['is_active' => $leadStatus->is_active]);

        return back()->with('success', "Lead status '{$leadStatus->name}' " . ($leadStatus->is_active ? 'activated' : 'deactivated') . '.');
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order' => ['required', 'array'],
            'order.*' => ['integer', 'exists:lead_statuses,id'],
        ]);

        foreach ($validated['order'] as $index => $id) {
            LeadStatus::where('id', $id)->update(['sort_order' => $index + 1]);
        }

        AuditService::record('LeadStatus', null, 'Lead Status Order', 'reordered', null, ['order' => $validated['order']]);

        return response()->json(['ok' => true]);
    }
}
