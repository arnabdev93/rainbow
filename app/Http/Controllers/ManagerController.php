<?php

namespace App\Http\Controllers;

use App\Mail\WelcomeCredentialsMail;
use App\Models\Lead;
use App\Models\User;
use App\Services\AuditService;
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

class ManagerController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::managers()->withCount(['teamAgents', 'managedLeads']);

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

        $managers = $query->orderByDesc('updated_at')->paginate(15)->withQueryString();
        $activeManagers = User::managers()->active()->orderBy('name')->get();

        return view('managers.index', compact('managers', 'activeManagers'));
    }

    public function create(): View
    {
        return view('managers.form', ['manager' => new User(['panel_access' => false, 'permissions' => []])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $phone = PhoneNormalizer::normalize($request->input('phone'));
        $request->merge(['phone' => $phone]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30', 'unique:users,phone'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'panel_access' => ['nullable', 'boolean'],
            // 'permissions' => ['nullable', 'array'],
            // 'permissions.*' => [Rule::in([User::PERM_MANAGE_AGENTS, User::PERM_MANAGE_MANAGERS])],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $panelAccess = $request->boolean('panel_access');
        // $permissions = $panelAccess ? array_values($validated['permissions'] ?? []) : [];

        if ($panelAccess && empty($permissions)) {
            return back()->withInput()->withErrors(['permissions' => 'Select at least one permission when admin panel access is granted.']);
        }

        $plainPassword = Str::password(10, true, true, false);
        $avatarPath = $request->hasFile('avatar') ? $request->file('avatar')->store('avatars', 'public') : null;

        $manager = User::create([
            'user_code' => User::generateCode(User::ROLE_MANAGER),
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'role' => User::ROLE_MANAGER,
            'panel_access' => $panelAccess,
            // 'permissions' => $permissions,
            'status' => User::STATUS_ACTIVE,
            'avatar' => $avatarPath,
            'must_change_password' => $panelAccess,
            'password' => Hash::make($plainPassword),
        ]);

        AuditService::record('Manager', $manager->id, "{$manager->user_code} ({$manager->name})", 'created', null, [
            'panel_access' => $panelAccess,
            // 'permissions' => $permissions
            // 'pass' => $plainPassword
        ]);

        // if ($panelAccess) {
        //     Mail::to($manager->email)->send(new WelcomeCredentialsMail($manager, $plainPassword));
        //     $flash = "Manager {$manager->name} ({$manager->user_code}) created. Credentials emailed (dev preview password: {$plainPassword}).";
        // } else {
        //     $flash = "Manager {$manager->name} ({$manager->user_code}) created without panel access.";
        // }
        $flash = "Manager {$manager->name} ({$manager->user_code}) created.";
        try {
            Mail::to($manager->email)->send(new UserCredentialsMail($manager, $plainPassword));
            $flash .= ' Credentials emailed.';
        } catch (\Throwable $e) {
            Log::error('Manager credentials mail failed: ' . $e->getMessage());
            $flash .= ' But email could not be sent.';
        }

        return redirect()->route('managers.index')->with('success', $flash);
    }

    public function edit(User $manager): View
    {
        abort_unless($manager->isManager(), 404);

        return view('managers.form', compact('manager'));
    }

    public function update(Request $request, User $manager): RedirectResponse
    {
        abort_unless($manager->isManager(), 404);

        $phone = PhoneNormalizer::normalize($request->input('phone'));
        $request->merge(['phone' => $phone]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($manager->id)],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($manager->id)],
            'panel_access' => ['nullable', 'boolean'],
            // 'permissions' => ['nullable', 'array'],
            // 'permissions.*' => [Rule::in([User::PERM_MANAGE_AGENTS, User::PERM_MANAGE_MANAGERS])],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $wasPanelEnabled = $manager->panel_access;
        $panelAccess = $request->boolean('panel_access');
        // $permissions = $panelAccess ? array_values($validated['permissions'] ?? []) : [];

        // if ($panelAccess && empty($permissions)) {
        //     return back()->withInput()->withErrors(['permissions' => 'Select at least one permission when admin panel access is granted.']);
        // }

        $old = [
            'name' => $manager->name,
            'phone' => $manager->phone,
            'email' => $manager->email,
            'panel_access' => $manager->panel_access,
            // 'permissions' => $manager->permissions,
        ];

        $updateData = [
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'panel_access' => $panelAccess,
            // 'permissions' => $permissions,
        ];

        if ($request->hasFile('avatar')) {
            if ($manager->avatar) {
                Storage::disk('public')->delete($manager->avatar);
            }
            $updateData['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        $flash = "Manager {$manager->name} updated.";

        if (! $wasPanelEnabled && $panelAccess) {
            $plainPassword = Str::password(10, true, true, false);
            $updateData['password'] = Hash::make($plainPassword);
            $updateData['must_change_password'] = true;
            $manager->update($updateData);
            Mail::to($manager->email)->send(new WelcomeCredentialsMail($manager, $plainPassword));
            $flash .= " Panel access enabled and password emailed (dev preview: {$plainPassword}).";
        } else {
            $manager->update($updateData);
            if ($wasPanelEnabled && ! $panelAccess) {
                DB::table('sessions')->where('user_id', $manager->id)->delete();
                $flash .= ' Panel access revoked and active sessions terminated.';
            }
        }

        AuditService::record('Manager', $manager->id, "{$manager->user_code} ({$manager->name})", 'updated', $old, [
            'name' => $manager->name,
            'phone' => $manager->phone,
            'email' => $manager->email,
            'panel_access' => $manager->panel_access,
            // 'permissions' => $manager->permissions,
        ]);

        return redirect()->route('managers.index')->with('success', $flash);
    }

    public function toggleBlock(Request $request, User $manager): RedirectResponse
    {
        abort_unless($manager->isManager(), 404);

        $newStatus = $manager->isBlocked() ? User::STATUS_ACTIVE : User::STATUS_BLOCKED;
        $oldStatus = $manager->status;

        $manager->update(['status' => $newStatus]);

        if ($newStatus === User::STATUS_BLOCKED) {
            DB::table('sessions')->where('user_id', $manager->id)->delete();

            $reassignToId = $request->input('reassign_manager_id');
            if ($reassignToId && (int) $reassignToId !== $manager->id) {
                User::agents()->where('manager_id', $manager->id)->update(['manager_id' => $reassignToId]);
                Lead::where('manager_id', $manager->id)->update(['manager_id' => $reassignToId]);
            }
        }

        AuditService::record(
            'Manager',
            $manager->id,
            "{$manager->user_code} ({$manager->name})",
            $newStatus === User::STATUS_BLOCKED ? 'blocked' : 'unblocked',
            ['status' => $oldStatus],
            ['status' => $newStatus]
        );

        return back()->with('success', "Manager {$manager->name} has been " . ($newStatus === User::STATUS_BLOCKED ? 'blocked' : 'unblocked') . '.');
    }
}
