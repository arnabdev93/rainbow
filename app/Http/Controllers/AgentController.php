<?php

namespace App\Http\Controllers;

use App\Mail\WelcomeCredentialsMail;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LeadAssignmentService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Mail\UserCredentialsMail;
use Illuminate\Support\Facades\Log;

class AgentController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $query = User::agents()
            ->with('manager')
            ->withCount([
                'assignedLeads as open_leads_count' => fn ($q) => $q->whereHas('status', fn ($s) => $s->where('type', 'open')),
                'followUps as overdue_followups_count' => fn ($q) => $q->where('status', FollowUp::STATUS_OPEN)->where('due_at', '<', now()),
            ]);

        if ($user->isManager()) {
            $query->where('manager_id', $user->id);
        } elseif ($managerId = $request->input('manager_id')) {
            $query->where('manager_id', $managerId);
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('user_code', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $agents = $query->orderByDesc('updated_at')->paginate(15)->withQueryString();
        $managers = User::managers()->active()->orderBy('name')->get();
        $activeAgents = User::agents()->active()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->orderBy('name')
            ->get();

        return view('agents.index', compact('agents', 'managers', 'activeAgents'));
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $managers = $user->isManager()
            ? collect([$user])
            : User::managers()->active()->orderBy('name')->get();

        return view('agents.form', [
            'agent' => new User(['manager_id' => $user->isManager() ? $user->id : null]),
            'managers' => $managers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $phone = PhoneNormalizer::normalize($request->input('phone'));
        $request->merge(['phone' => $phone]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30', 'unique:users,phone'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'manager_id' => ['required', Rule::exists('users', 'id')->where('role', User::ROLE_MANAGER)],
            'panel_access' => ['nullable', 'boolean'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $managerId = $user->isManager() ? $user->id : $validated['manager_id'];
        $plainPassword = Str::password(10, true, true, false);
        $avatarPath = $request->hasFile('avatar') ? $request->file('avatar')->store('avatars', 'public') : null;
        $panelAccess = $request->boolean('panel_access');

        $agent = User::create([
            'user_code' => User::generateCode(User::ROLE_AGENT),
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'role' => User::ROLE_AGENT,
            'panel_access' => $panelAccess,
            'manager_id' => $managerId,
            'panel_access' => true,
            'status' => User::STATUS_ACTIVE,
            'avatar' => $avatarPath,
            'must_change_password' => true,
            'password' => Hash::make($plainPassword),
        ]);

        // Mail::to($agent->email)->send(new WelcomeCredentialsMail($agent, $plainPassword));
        $flash = "Agent {$agent->name} ({$agent->user_code}) created.";
        try {
            Mail::to($agent->email)->send(new UserCredentialsMail($agent, $plainPassword));
            $flash .= ' Credentials emailed.';
        } catch (\Throwable $e) {
            Log::error('Agent credentials mail failed: ' . $e->getMessage());
            $flash .= ' But email could not be sent.';
        }
        AuditService::record('Agent', $agent->id, "{$agent->user_code} ({$agent->name})", 'created', null, [
            'manager_id' => $managerId,'pass' => $plainPassword
        ]);
        return redirect()->route('agents.index')->with('success', $flash);
        // return redirect()->route('agents.index')
        //     ->with('success', "Agent {$agent->name} ({$agent->user_code}) created. Credentials emailed (dev preview password: {$plainPassword}).");
    }

    public function edit(Request $request, User $agent): View
    {
        abort_unless($agent->isAgent(), 404);
        $user = $request->user();
        if ($user->isManager() && $agent->manager_id !== $user->id) {
            abort(403);
        }

        $managers = $user->isManager()
            ? collect([$user])
            : User::managers()->active()->orderBy('name')->get();

        return view('agents.form', compact('agent', 'managers'));
    }

    public function update(Request $request, User $agent): RedirectResponse
    {
        abort_unless($agent->isAgent(), 404);
        $user = $request->user();
        if ($user->isManager() && $agent->manager_id !== $user->id) {
            abort(403);
        }

        $phone = PhoneNormalizer::normalize($request->input('phone'));
        $request->merge(['phone' => $phone]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($agent->id)],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($agent->id)],
            'manager_id' => ['required', Rule::exists('users', 'id')->where('role', User::ROLE_MANAGER)],
            'panel_access' => ['nullable', 'boolean'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $wasPanelEnabled = $agent->panel_access;
        $panelAccess = $request->boolean('panel_access');

        $old = [
            'name' => $agent->name,
            'phone' => $agent->phone,
            'email' => $agent->email,
            'panel_access' => $wasPanelEnabled,
            'manager_id' => $agent->manager_id,
        ];

        $updateData = [
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'panel_access' => $panelAccess,
            'manager_id' => $user->isManager() ? $user->id : $validated['manager_id'],
        ];

        if ($request->hasFile('avatar')) {
            if ($agent->avatar) {
                Storage::disk('public')->delete($agent->avatar);
            }
            $updateData['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        $agent->update($updateData);

        AuditService::record('Agent', $agent->id, "{$agent->user_code} ({$agent->name})", 'updated', $old, $updateData);

        return redirect()->route('agents.index')->with('success', "Agent {$agent->name} updated.");
    }

    public function toggleBlock(Request $request, User $agent, LeadAssignmentService $assignmentService): RedirectResponse
    {
        abort_unless($agent->isAgent(), 404);
        $user = $request->user();
        if ($user->isManager() && $agent->manager_id !== $user->id) {
            abort(403);
        }

        $newStatus = $agent->isBlocked() ? User::STATUS_ACTIVE : User::STATUS_BLOCKED;
        $oldStatus = $agent->status;
        $agent->update(['status' => $newStatus]);

        if ($newStatus === User::STATUS_BLOCKED) {
            DB::table('sessions')->where('user_id', $agent->id)->delete();
            $agent->revokeAllApiTokens();
            $agent->update(['device_push_token' => null]);

            $reassignToId = $request->input('reassign_agent_id');
            if ($reassignToId && (int) $reassignToId !== $agent->id) {
                $targetAgent = User::agents()->active()->find($reassignToId);
                if ($targetAgent) {
                    $openLeads = Lead::where('agent_id', $agent->id)
                        ->whereHas('status', fn ($q) => $q->where('type', 'open'))
                        ->get();
                    foreach ($openLeads as $lead) {
                        $assignmentService->assign($lead, $targetAgent->manager, $targetAgent, $user, "Reassigned because agent {$agent->name} was blocked");
                    }
                }
            }
        }

        AuditService::record(
            'Agent',
            $agent->id,
            "{$agent->user_code} ({$agent->name})",
            $newStatus === User::STATUS_BLOCKED ? 'blocked' : 'unblocked',
            ['status' => $oldStatus],
            ['status' => $newStatus]
        );

        return back()->with('success', "Agent {$agent->name} has been " . ($newStatus === User::STATUS_BLOCKED ? 'blocked' : 'unblocked') . '.');
    }
}
