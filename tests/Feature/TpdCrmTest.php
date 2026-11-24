<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\CapiEventLog;
use App\Models\Lead;
use App\Models\LeadLog;
use App\Models\LeadStatus;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TpdCrmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_super_admin_can_sign_in_and_access_all_modules(): void
    {
        $admin = User::where('email', 'admin@tpdcrm.com')->firstOrFail();

        $this->post('/login', [
            'email' => 'admin@tpdcrm.com',
            'password' => 'Admin@123',
        ])->assertRedirect('/');

        $this->actingAs($admin)->get('/')->assertOk()->assertSee('TPD CRM');
        $this->actingAs($admin)->get('/leads')->assertOk();
        $this->actingAs($admin)->get('/leads?view=board')->assertOk();
        $this->actingAs($admin)->get('/leads/create')->assertOk();
        $this->actingAs($admin)->get('/leads/import')->assertOk();
        $this->actingAs($admin)->get('/managers')->assertOk();
        $this->actingAs($admin)->get('/agents')->assertOk();
        $this->actingAs($admin)->get('/follow-ups')->assertOk();
        $this->actingAs($admin)->get('/site-visits')->assertOk();
        $this->actingAs($admin)->get('/clients')->assertOk();
        $this->actingAs($admin)->get('/reports')->assertOk();
        $this->actingAs($admin)->get('/audit-trail')->assertOk();
        $this->actingAs($admin)->get('/settings')->assertOk();
        $this->actingAs($admin)->get('/settings/meta')->assertOk();
        $this->actingAs($admin)->get('/settings/statuses')->assertOk();
    }

    public function test_rbac_blocks_agent_from_admin_settings_and_scopes_leads(): void
    {
        $agent = User::where('email', 'khalid.agent@tpdcrm.com')->firstOrFail();

        $this->actingAs($agent)->get('/')->assertOk();
        $this->actingAs($agent)->get('/leads')->assertOk();
        $this->actingAs($agent)->get('/settings/meta')->assertForbidden();
        $this->actingAs($agent)->get('/settings/statuses')->assertForbidden();
        $this->actingAs($agent)->get('/managers')->assertForbidden();

        // Agent cannot view another agent's lead
        $otherLead = Lead::where('agent_id', '!=', $agent->id)->whereNotNull('agent_id')->firstOrFail();
        $this->actingAs($agent)->get("/leads/{$otherLead->id}")->assertForbidden();
    }

    public function test_blocked_user_cannot_sign_in(): void
    {
        $manager = User::where('email', 'omar.manager@tpdcrm.com')->firstOrFail();
        $manager->update(['status' => User::STATUS_BLOCKED]);

        $this->post('/login', [
            'email' => 'omar.manager@tpdcrm.com',
            'password' => 'Manager@123',
        ])->assertSessionHasErrors('email');
    }

    public function test_meta_webhook_verification_and_automatic_lead_ingestion_with_capi(): void
    {
        // GET verification challenge
        $this->get('/webhooks/meta-leads?hub_mode=subscribe&hub_verify_token=tpd_meta_verify_2026&hub_challenge=CHALLENGE_OK')
            ->assertOk()
            ->assertSee('CHALLENGE_OK');

        // POST incoming Meta Lead Ad payload
        $payload = [
            'entry' => [[
                'changes' => [[
                    'field' => 'leadgen',
                    'value' => [
                        'leadgen_id' => 'meta_live_test_777',
                        'campaign_name' => 'TPD Waterfront Launch',
                        'adset_name' => 'Dubai Investors',
                        'ad_name' => 'Video Ad 1',
                        'form_name' => 'Instant Lead Form',
                        'field_data' => [
                            ['name' => 'full_name', 'values' => ['Hassan Al-Maktoum']],
                            ['name' => 'phone_number', 'values' => ['+971509876543']],
                            ['name' => 'email', 'values' => ['hassan@example.com']],
                            ['name' => 'budget', 'values' => ['4200000']],
                            ['name' => 'preferred_location', 'values' => ['Palm Jumeirah']],
                            ['name' => 'property_type', 'values' => ['Villa']],
                        ],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/webhooks/meta-leads', $payload)
            ->assertOk()
            ->assertJson(['status' => 'ok', 'ingested' => 1]);

        $lead = Lead::where('meta_lead_id', 'meta_live_test_777')->firstOrFail();
        $this->assertEquals('Hassan Al-Maktoum', $lead->client_name);
        $this->assertEquals('+971509876543', $lead->phone);
        $this->assertNotNull($lead->agent_id, 'Round-robin should auto-assign Meta lead');

        // Initial Meta CAPI Lead event should be logged with SHA-256 hashed contact details
        $capi = CapiEventLog::where('lead_id', $lead->id)->where('event_name', 'Lead')->firstOrFail();
        $userData = $capi->payload['data'][0]['user_data'];
        $this->assertEquals('meta_live_test_777', $userData['lead_id']);
        $this->assertEquals([hash('sha256', '971509876543')], $userData['ph']);
        $this->assertEquals([hash('sha256', 'hassan@example.com')], $userData['em']);

        // Now Super Admin changes status to QUALIFIED -> triggers Qualified Lead CAPI + immutable LeadLog
        $admin = User::where('email', 'admin@tpdcrm.com')->firstOrFail();
        $qualified = LeadStatus::byCode('QUALIFIED');

        $this->actingAs($admin)->post("/leads/{$lead->id}/status", [
            'lead_status_id' => $qualified->id,
            'note' => 'Verified AED 4.2M cash budget',
        ])->assertRedirect();

        $this->assertDatabaseHas('lead_logs', [
            'lead_id' => $lead->id,
            'action_type' => 'status_changed',
            'old_value' => 'NEW',
            'new_value' => 'QUALIFIED',
            'performed_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('capi_event_logs', [
            'lead_id' => $lead->id,
            'event_name' => 'Qualified Lead',
        ]);
    }

    public function test_lead_logs_and_audit_entries_are_strictly_immutable(): void
    {
        $log = LeadLog::firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['note' => 'Tampered']);
    }

    public function test_audit_entries_cannot_be_deleted(): void
    {
        $audit = AuditEntry::firstOrFail();

        $this->expectException(LogicException::class);
        $audit->delete();
    }

    public function test_excel_report_and_import_template_download(): void
    {
        $admin = User::where('email', 'admin@tpdcrm.com')->firstOrFail();

        $this->actingAs($admin)->get('/reports/export')->assertOk();
        $this->actingAs($admin)->get('/leads/import/template')->assertOk();
    }
}
