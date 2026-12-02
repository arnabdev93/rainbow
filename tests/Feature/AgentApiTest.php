<?php

namespace Tests\Feature;

use App\Models\CapiEventLog;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function loginAsAgent(string $email = 'khalid.agent@tpdcrm.com', string $password = 'Agent@123'): string
    {
        $response = $this->postJson('/api/v1/agent/auth/login', [
            'email' => $email,
            'password' => $password,
            'device_name' => 'Pixel 9 Pro',
            'device_platform' => 'android',
            'device_push_token' => 'fcm_test_token_123',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer');

        return (string) $response->json('data.access_token');
    }

    public function test_agent_login_profile_password_change_device_token_and_logout(): void
    {
        // Reject invalid credentials with generic message
        $this->postJson('/api/v1/agent/auth/login', [
            'email' => 'khalid.agent@tpdcrm.com',
            'password' => 'WrongPass',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');

        // Reject Super Admin from Agent Mobile App API
        $this->postJson('/api/v1/agent/auth/login', [
            'email' => 'admin@tpdcrm.com',
            'password' => 'Admin@123',
        ])->assertForbidden();

        // Successful Agent login
        $token = $this->loginAsAgent();

        // Profile includes manager details
        $this->withToken($token)
            ->getJson('/api/v1/agent/profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'khalid.agent@tpdcrm.com')
            ->assertJsonPath('data.has_push_token', true)
            ->assertJsonPath('data.manager.email', 'omar.manager@tpdcrm.com');

        // Update & clear FCM push token
        $this->withToken($token)
            ->putJson('/api/v1/agent/profile/device-token', ['device_push_token' => 'fcm_updated_999'])
            ->assertOk()
            ->assertJsonPath('data.device_push_token', 'fcm_updated_999');

        $this->withToken($token)
            ->deleteJson('/api/v1/agent/profile/device-token')
            ->assertOk();

        // Change password
        $this->withToken($token)
            ->putJson('/api/v1/agent/profile/password', [
                'current_password' => 'Agent@123',
                'password' => 'NewAgent@2026',
                'password_confirmation' => 'NewAgent@2026',
            ])
            ->assertOk()
            ->assertJsonPath('data.must_change_password', false);

        // Logout invalidates the Sanctum token
        $this->withToken($token)
            ->postJson('/api/v1/agent/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/agent/profile')
            ->assertUnauthorized();
    }

    public function test_blocked_agent_is_signed_out_on_next_request_and_cannot_login(): void
    {
        $token = $this->loginAsAgent();
        $agent = User::where('email', 'khalid.agent@tpdcrm.com')->firstOrFail();

        // Block agent
        $agent->update(['status' => User::STATUS_BLOCKED]);

        // Next API request immediately signs out and revokes tokens + push token
        $this->withToken($token)
            ->getJson('/api/v1/agent/leads')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_BLOCKED');

        $this->assertEquals(0, $agent->tokens()->count());
        $this->assertNull($agent->fresh()->device_push_token);

        // Cannot log in again
        $this->postJson('/api/v1/agent/auth/login', [
            'email' => 'khalid.agent@tpdcrm.com',
            'password' => 'Agent@123',
        ])->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_BLOCKED');
    }

    public function test_agent_leads_scoping_details_status_and_notes(): void
    {
        $token = $this->loginAsAgent();
        $agent = User::where('email', 'khalid.agent@tpdcrm.com')->firstOrFail();

        // Dynamic CRM reference metadata
        $this->withToken($token)
            ->getJson('/api/v1/agent/meta')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => ['lead_statuses', 'lead_sources', 'projects', 'call_outcomes', 'site_visit_statuses', 'property_types'],
            ]);

        // My Leads list only returns this agent's leads
        $listRes = $this->withToken($token)
            ->getJson('/api/v1/agent/leads')
            ->assertOk();

        $returnedIds = collect($listRes->json('data'))->pluck('id')->all();
        $expectedIds = Lead::where('agent_id', $agent->id)->pluck('id')->all();
        $this->assertEqualsCanonicalizing($expectedIds, $returnedIds);

        // Agent cannot view another agent's lead
        $otherLead = Lead::where('agent_id', '!=', $agent->id)->whereNotNull('agent_id')->firstOrFail();
        $this->withToken($token)
            ->getJson("/api/v1/agent/leads/{$otherLead->id}")
            ->assertForbidden();

        // Agent can view own lead details & timeline
        $ownLead = Lead::where('agent_id', $agent->id)->firstOrFail();
        $this->withToken($token)
            ->getJson("/api/v1/agent/leads/{$ownLead->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ownLead->id)
            ->assertJsonStructure(['data' => ['notes', 'call_logs', 'follow_ups', 'site_visits', 'timeline']]);

        // Add note
        $this->withToken($token)
            ->postJson("/api/v1/agent/leads/{$ownLead->id}/notes", [
                'body' => 'Buyer asked for Marina 2BR floorplan PDF.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.author_name', $agent->name);

        // Update status
        $interested = LeadStatus::byCode('INTERESTED');
        $this->withToken($token)
            ->patchJson("/api/v1/agent/leads/{$ownLead->id}/status", [
                'lead_status_id' => $interested->id,
                'note' => 'Keen to schedule viewing',
            ])
            ->assertOk()
            ->assertJsonPath('data.status.code', 'INTERESTED');
    }

    public function test_tap_to_call_pending_updates_and_atomic_post_call_workflow(): void
    {
        $token = $this->loginAsAgent();
        $agent = User::where('email', 'khalid.agent@tpdcrm.com')->firstOrFail();
        $lead = Lead::where('agent_id', $agent->id)->whereNull('first_response_at')->first()
            ?? Lead::where('agent_id', $agent->id)->firstOrFail();

        // 1. Tap-to-call marks lead as pending post-call update
        $this->withToken($token)
            ->postJson("/api/v1/agent/leads/{$lead->id}/tap-to-call")
            ->assertOk()
            ->assertJsonPath('data.pending_call_update', true);

        // 2. Appears in Pending Updates
        $this->withToken($token)
            ->getJson('/api/v1/agent/pending-updates')
            ->assertOk()
            ->assertJsonPath('meta.pending_count', 1)
            ->assertJsonPath('data.0.id', $lead->id);

        // 3. Atomic Post-Call Save Update (call + note + follow-up + site visit + status)
        $project = Project::firstOrFail();
        $qualified = LeadStatus::byCode('QUALIFIED');

        $this->withToken($token)
            ->postJson("/api/v1/agent/leads/{$lead->id}/post-call", [
                'outcome' => 'connected',
                'duration_seconds' => 195,
                'call_note' => 'Spoke with client, budget confirmed.',
                'lead_status_id' => $qualified->id,
                'note' => 'Client ready for viewing next week.',
                'follow_up' => [
                    'due_at' => now()->addDay()->toIso8601String(),
                    'note' => 'Send viewing confirmation SMS',
                ],
                'site_visit' => [
                    'scheduled_at' => now()->addDays(2)->toIso8601String(),
                    'project_id' => $project->id,
                    'notes' => 'Tour show apartment',
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.pending_call_update', false)
            ->assertJsonPath('data.status.code', 'QUALIFIED')
            ->assertJsonPath('data.call_log.outcome', 'connected');

        // Pending updates now empty
        $this->withToken($token)
            ->getJson('/api/v1/agent/pending-updates')
            ->assertOk()
            ->assertJsonPath('meta.pending_count', 0);

        // Call history per lead & overall calls endpoint
        $this->withToken($token)
            ->getJson("/api/v1/agent/leads/{$lead->id}/calls")
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/agent/calls')
            ->assertOk();
    }

    public function test_follow_ups_site_visits_and_my_performance(): void
    {
        $token = $this->loginAsAgent();
        $agent = User::where('email', 'khalid.agent@tpdcrm.com')->firstOrFail();
        $lead = Lead::where('agent_id', $agent->id)->whereNotNull('meta_lead_id')->firstOrFail();
        $project = Project::firstOrFail();

        // Schedule & complete follow-up
        $fuRes = $this->withToken($token)
            ->postJson("/api/v1/agent/leads/{$lead->id}/follow-ups", [
                'due_at' => now()->addHours(3)->toIso8601String(),
                'note' => 'Call back with payment schedule',
            ])
            ->assertCreated();

        $followUpId = $fuRes->json('data.id');

        $this->withToken($token)
            ->getJson('/api/v1/agent/follow-ups?filter=open')
            ->assertOk()
            ->assertJsonStructure(['data', 'counts' => ['today', 'overdue', 'open']]);

        $this->withToken($token)
            ->patchJson("/api/v1/agent/follow-ups/{$followUpId}", [
                'action' => 'done',
                'note' => 'Shared payment plan',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', FollowUp::STATUS_DONE);

        // Schedule & complete site visit (triggers SITE_VISIT_DONE + Meta CAPI Site Visit)
        $svRes = $this->withToken($token)
            ->postJson("/api/v1/agent/leads/{$lead->id}/site-visits", [
                'project_id' => $project->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
                'notes' => 'Show 2BR unit',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', SiteVisit::STATUS_SCHEDULED);

        $visitId = $svRes->json('data.id');

        $this->withToken($token)
            ->patchJson("/api/v1/agent/site-visits/{$visitId}", [
                'status' => SiteVisit::STATUS_DONE,
                'notes' => 'Client loved the layout',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', SiteVisit::STATUS_DONE);

        $this->assertEquals('SITE_VISIT_DONE', $lead->fresh()->status->code);
        $this->assertTrue(
            CapiEventLog::where('lead_id', $lead->id)->where('event_name', 'Site Visit')->exists()
        );

        // List site visits
        $this->withToken($token)
            ->getJson('/api/v1/agent/site-visits')
            ->assertOk();

        // My Performance metrics
        $this->withToken($token)
            ->getJson('/api/v1/agent/performance?period=today')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => [
                    'period',
                    'calls_logged',
                    'connected_calls',
                    'not_connected_calls',
                    'call_outcomes',
                    'follow_ups_done',
                    'follow_ups_overdue',
                    'leads_assigned',
                    'leads_contacted',
                    'conversions_booked',
                    'pending_call_updates',
                    'status_breakdown',
                ],
            ]);
    }

    public function test_swagger_ui_and_openapi_spec_endpoints_work(): void
    {
        $this->get('/api/docs')
            ->assertOk()
            ->assertSee('SwaggerUIBundle')
            ->assertSee('Rainbow Properties CRM');

        $this->get('/api-docs')->assertRedirect('/api/docs');

        $this->getJson('/api/docs/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.0.3')
            ->assertJsonStructure([
                'info' => ['title', 'version'],
                'servers',
                'paths' => [
                    '/api/v1/agent/auth/login',
                    '/api/v1/agent/leads',
                    '/api/v1/agent/leads/{lead}/post-call',
                    '/api/v1/agent/pending-updates',
                    '/api/v1/agent/follow-ups',
                    '/api/v1/agent/site-visits',
                    '/api/v1/agent/performance',
                ],
            ]);
    }
}
