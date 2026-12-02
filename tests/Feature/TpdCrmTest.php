<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\CapiEventLog;
use App\Models\CrmSetting;
use App\Models\Lead;
use App\Models\LeadLog;
use App\Models\LeadStatus;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

        $this->actingAs($admin)->get('/')->assertOk()->assertSee('Rainbow Properties');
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

    public function test_meta_oauth_login_auto_discovers_assets_subscribes_webhook_and_syncs_leads(): void
    {
        $admin = User::where('email', 'admin@tpdcrm.com')->firstOrFail();

        // 1. Save Meta App ID & Secret
        $this->actingAs($admin)->post('/settings/meta/app-credentials', [
            'meta_app_id' => '999888777666',
            'meta_app_secret' => 'secret_test_key',
        ])->assertRedirect();

        // 2. Redirect to Meta OAuth dialog (popup mode)
        $redirectRes = $this->actingAs($admin)->get('/settings/meta/oauth/redirect?popup=1');
        $redirectRes->assertRedirect();
        $targetUrl = $redirectRes->headers->get('Location');
        $this->assertStringContainsString('facebook.com/v21.0/dialog/oauth', $targetUrl);
        $this->assertStringContainsString('client_id=999888777666', $targetUrl);
        $this->assertStringContainsString('display=popup', $targetUrl);

        parse_str((string) parse_url($targetUrl, PHP_URL_QUERY), $queryParams);
        $state = $queryParams['state'] ?? '';
        $this->assertNotEmpty($state);

        // 3. Fake Graph API responses for token exchange, /me, /me/accounts, /me/adaccounts, /adspixels, /subscribed_apps, /leadgen_forms, /leads
        Http::fake([
            'https://graph.facebook.com/v21.0/oauth/access_token*' => Http::sequence()
                ->push(['access_token' => 'short_user_tok', 'expires_in' => 3600])
                ->push(['access_token' => 'long_user_tok_60d', 'expires_in' => 5184000]),
            'https://graph.facebook.com/v21.0/me?*' => Http::response(['id' => '10001', 'name' => 'TPD Marketing Admin']),
            'https://graph.facebook.com/v21.0/me/accounts*' => Http::response([
                'data' => [
                    ['id' => 'PAGE_555', 'name' => 'TPD Properties Dubai', 'category' => 'Real Estate', 'access_token' => 'page_perm_token_555'],
                ],
            ]),
            'https://graph.facebook.com/v21.0/me/adaccounts*' => Http::response([
                'data' => [
                    ['id' => 'act_777', 'account_id' => '777', 'name' => 'TPD Main Ad Account', 'account_status' => 1],
                ],
            ]),
            'https://graph.facebook.com/v21.0/act_777/adspixels*' => Http::response([
                'data' => [
                    ['id' => 'PIXEL_888', 'name' => 'TPD Website & CRM Pixel'],
                ],
            ]),
            'https://graph.facebook.com/v21.0/PAGE_555/subscribed_apps*' => Http::response(['success' => true]),
            'https://graph.facebook.com/v21.0/PAGE_555/leadgen_forms*' => Http::response([
                'data' => [
                    [
                        'id' => 'FORM_111',
                        'name' => 'TPD Marina Instant Form',
                        'status' => 'ACTIVE',
                        'leads_count' => 1,
                        'questions' => [
                            ['key' => 'full_name', 'label' => 'Full Name'],
                            ['key' => 'phone_number', 'label' => 'Phone'],
                            ['key' => 'villa_budget_aed', 'label' => 'Budget in AED'],
                        ],
                    ],
                ],
            ]),
            'https://graph.facebook.com/v21.0/FORM_111/leads*' => Http::response([
                'data' => [
                    [
                        'id' => 'meta_synced_lead_901',
                        'campaign_name' => 'TPD Marina OAuth Sync',
                        'field_data' => [
                            ['name' => 'full_name', 'values' => ['Amina Al-Nuaimi']],
                            ['name' => 'phone_number', 'values' => ['+971551239876']],
                            ['name' => 'email', 'values' => ['amina@example.com']],
                            ['name' => 'villa_budget_aed', 'values' => ['2800000']],
                        ],
                    ],
                ],
            ]),
            'https://graph.facebook.com/v21.0/PIXEL_888/events*' => Http::response(['events_received' => 1]),
        ]);

        // 4. Hit OAuth callback in popup mode -> renders postMessage bridge & closes popup
        $this->actingAs($admin)
            ->get("/settings/meta/oauth/callback?code=FAKE_AUTH_CODE&state={$state}")
            ->assertOk()
            ->assertSee('META_OAUTH_COMPLETE')
            ->assertSee('TPD Properties Dubai')
            ->assertSee('PIXEL_888');

        $this->assertEquals('TPD Marketing Admin', CrmSetting::getValue('meta_oauth_user_name'));
        $this->assertEquals('PAGE_555', CrmSetting::getValue('meta_page_id'));
        $this->assertEquals('act_777', CrmSetting::getValue('meta_ad_account_id'));
        $this->assertEquals('PIXEL_888', CrmSetting::getValue('meta_pixel_id'));
        $this->assertTrue(CrmSetting::getBool('meta_webhook_subscribed'));

        // 5. Configure Per-Form Routing (Project + Manager + Custom Field Mapping)
        $metaForm = \App\Models\MetaForm::where('meta_form_id', 'FORM_111')->firstOrFail();
        $project = \App\Models\Project::firstOrFail();
        $manager2 = User::where('email', 'sarah.manager@tpdcrm.com')->firstOrFail();

        $this->actingAs($admin)->post("/settings/meta/forms/{$metaForm->id}", [
            'is_sync_enabled' => 1,
            'project_id' => $project->id,
            'manager_id' => $manager2->id,
            'field_mapping' => [
                'budget_text' => 'villa_budget_aed',
            ],
        ])->assertRedirect();

        // 6. Sync Missed Leads from configured Lead Form -> auto-routes to Project & Manager's team + maps custom field!
        $this->actingAs($admin)->post('/settings/meta/sync-leads')->assertRedirect();
        $syncedLead = Lead::where('meta_lead_id', 'meta_synced_lead_901')->firstOrFail();
        $this->assertEquals('Amina Al-Nuaimi', $syncedLead->client_name);
        $this->assertEquals($project->id, $syncedLead->project_id);
        $this->assertEquals($manager2->id, $syncedLead->manager_id);
        $this->assertEquals(2800000.0, (float) $syncedLead->budget);

        // 7. Turning Sync OFF ignores incoming leads for that form
        $metaForm->update(['is_sync_enabled' => false]);
        $webhookPayload = [
            'entry' => [[
                'changes' => [[
                    'field' => 'leadgen',
                    'value' => [
                        'leadgen_id' => 'meta_ignored_999',
                        'form_id' => 'FORM_111',
                        'field_data' => [
                            ['name' => 'full_name', 'values' => ['Ignored Lead']],
                            ['name' => 'phone_number', 'values' => ['+971500009999']],
                        ],
                    ],
                ]],
            ]],
        ];
        $sig = 'sha256=' . hash_hmac('sha256', json_encode($webhookPayload), 'secret_test_key');

        $this->withHeaders(['X-Hub-Signature-256' => $sig])
            ->postJson('/webhooks/meta-leads', $webhookPayload)
            ->assertOk()
            ->assertJson(['ingested' => 0]);
        $this->assertDatabaseMissing('leads', ['meta_lead_id' => 'meta_ignored_999']);

        // 8. Disconnect clears OAuth tokens
        $this->actingAs($admin)->post('/settings/meta/oauth/disconnect')->assertRedirect();
        $this->assertEquals('', CrmSetting::getValue('meta_oauth_user_token'));
    }
}
