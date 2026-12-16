<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class AgentAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'device_platform' => ['nullable', 'in:android,ios,web'],
            'device_push_token' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::with(['manager','teamAgents:id,user_code,name,manager_id'])
            ->where('email', strtolower(trim($validated['email'])))
            ->first();

        // AUTH-FR-6: Generic error without revealing whether email or password was wrong
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if (! $user->isAgent() && ! $user->isManager()) {
            return response()->json([
                'success' => false,
                'message' => 'Only Agent or Manager accounts can sign in to the mobile app.',
            ], 403);
        }

        if (! $user->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account has been blocked. Please contact your Superior.',
                'code' => 'ACCOUNT_BLOCKED',
            ], 403);
        }

        if (! empty($validated['device_push_token'])) {
            $user->update(['device_push_token' => $validated['device_push_token']]);
        }

        $tokenName = trim(($validated['device_name'] ?? 'mobile-app') . (! empty($validated['device_platform']) ? ' (' . $validated['device_platform'] . ')' : ''));
        $expiresAt = now()->addDays(90);
        $newToken = $user->createToken($tokenName, ['agent'], $expiresAt);

        AuditService::record(
            entityType: $user->isAgent() ? 'Agent' : 'Manager',
            entityId: $user->id,
            entityLabel: "{$user->user_code} ({$user->name})",
            action: 'mobile_login',
            newValues: ['device_platform' => $validated['device_platform'] ?? 'unknown'],
            actor: $user
        );

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $newToken->plainTextToken,
                'expires_at' => $expiresAt->toIso8601String(),
                'agent' => $this->formatProfile($user),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();

        $agent->currentAccessToken()?->delete();

        if ($request->boolean('clear_push_token', true)) {
            $agent->update(['device_push_token' => null]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Signed out successfully.',
        ]);
    }

    public function profile(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user()->load(['manager', 'teamAgents:id,user_code,name,manager_id']);

        return response()->json([
            'success' => true,
            'data' => $this->formatProfile($agent),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($validated['current_password'], $agent->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Current password is incorrect.',
                'errors' => [
                    'current_password' => ['The provided current password is incorrect.'],
                ],
            ], 422);
        }

        $agent->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);

        AuditService::record(
            entityType: 'Agent',
            entityId: $agent->id,
            entityLabel: "{$agent->user_code} ({$agent->name})",
            action: 'password_changed',
            actor: $agent
        );

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.',
            'data' => [
                'must_change_password' => false,
            ],
        ]);
    }

    public function updateDeviceToken(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();

        $validated = $request->validate([
            'device_push_token' => ['required', 'string', 'max:255'],
        ]);

        $agent->update([
            'device_push_token' => $validated['device_push_token'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Device push token registered.',
            'data' => [
                'device_push_token' => $agent->device_push_token,
            ],
        ]);
    }

    public function clearDeviceToken(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $agent->update(['device_push_token' => null]);

        return response()->json([
            'success' => true,
            'message' => 'Device push token cleared.',
        ]);
    }

    public function meta(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'brand' => [
                    'company_name' => 'Rainbow Properties',
                    'logo_url' => asset('images/rainbow-logo.png'),
                    'primary_color' => '#B78E2D',
                    'primary_dark_color' => '#9A7420',
                    'primary_light_color' => '#FBF6EA',
                    'dark_surface_color' => '#161411',
                ],
                'lead_statuses' => LeadStatus::active()->ordered()->get()->map(fn (LeadStatus $s) => [
                    'id' => $s->id,
                    'code' => $s->code,
                    'name' => $s->name,
                    'type' => $s->type,
                    'color' => $s->color,
                    'dashboard_card' => $s->dashboard_card,
                    'sort_order' => $s->sort_order,
                    'description' => $s->description,
                    'is_default' => $s->is_default,
                ])->values(),
                'lead_sources' => LeadSource::active()->ordered()->get(['id', 'name', 'sort_order'])->values(),
                'projects' => Project::active()->orderBy('name')->get(['id', 'name', 'location'])->values(),
                'call_outcomes' => collect(CallLog::OUTCOMES)->map(fn ($label, $key) => [
                    'key' => $key,
                    'label' => $label,
                ])->values(),
                'site_visit_statuses' => collect(SiteVisit::STATUSES)->map(fn ($label, $key) => [
                    'key' => $key,
                    'label' => $label,
                ])->values(),
                'property_types' => Lead::PROPERTY_TYPES,
            ],
        ]);
    }

    protected function formatProfile(User $agent): array
    {
        return [
            'id' => $agent->id,
            'user_code' => $agent->user_code,
            'name' => $agent->name,
            'phone' => $agent->phone,
            'email' => $agent->email,
            'role' => $agent->role,
            'status' => $agent->status,
            'avatar_url' => $agent->avatar ? Storage::disk('public')->url($agent->avatar) : null,
            'must_change_password' => (bool) $agent->must_change_password,
            'has_push_token' => ! empty($agent->device_push_token),
            'manager' => $agent->isAgent() ? ($agent->manager ? [
                            'id' => $agent->manager->id,
                            'user_code' => $agent->manager->user_code,
                            'name' => $agent->manager->name,
                            'phone' => $agent->manager->phone,
                            'email' => $agent->manager->email,
                        ] : null) : null,
            'agents' => $agent->isManager() ? $agent->teamAgents : [],
            'created_at' => $agent->created_at?->toIso8601String(),
            'updated_at' => $agent->updated_at?->toIso8601String(),
        ];
    }
}
